<?php

namespace App\Console\Commands;

use App\Models\Listing;
use App\Notifications\ListingLifecycleNotification;
use App\Services\ListingLifecycleDeletionService;
use App\Services\ListingLifecycleService;
use App\Services\MailEvents;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ProcessListingLifecycle extends Command
{
    protected $signature = 'listings:lifecycle {--dry-run}';

    protected $description = '30 günlük ilan süresi, uyarılar ve 10 günlük yenileme sonrası kalıcı silme.';

    private bool $failed = false;

    /** @var array<int, array{0: string, 1: string, 2: string}> */
    private array $undelivered = [];

    public function handle(ListingLifecycleService $service, ListingLifecycleDeletionService $deletion): int
    {
        if (! $service->isInitialized()) {
            $this->warn('Önce listings:initialize-lifecycle çalıştırılmalı.');

            return self::SUCCESS;
        }
        // Dry run is completely read-only, including cache, notices and cleanup outbox.
        if ($this->option('dry-run')) {
            $service->nearingExpiry()->eachById(function (Listing $l) use ($service): void {
                $warned = $service->noticeSentAt($l, 'before_expiry') !== null;
                if ($service->eidsEnded($l) || ($warned && $l->expires_at->isFuture())) {
                    return;
                }
                $this->line(($warned ? 'EXPIRE' : 'WARN')." #{$l->id} owner={$l->user_id} {$l->title}");
            });
            $service->expired()->eachById(function (Listing $l) use ($service): void {
                if ($service->mayDelete($l)) {
                    $this->line("DELETE #{$l->id} owner={$l->user_id} {$l->title}");
                }
            });
            $this->info('Deneme modu: hiçbir değişiklik yapılmadı.');

            return self::SUCCESS;
        }
        $lock = Cache::lock('listing-lifecycle-processing', 86400);
        if (! $lock->get()) {
            $this->warn('Başka bir ilan süre görevi çalışıyor.');

            return self::SUCCESS;
        }
        try {
            // Önce uyar: uyarısı gitmeyen ilanın bitişi ileri alınır, yayında kalır.
            $service->nearingExpiry()->eachById(fn (Listing $listing) => $this->attempt($listing->id, fn () => $this->warnBeforeExpiry($service, $listing->id)));
            $service->nearingExpiry()->where('expires_at', '<=', now())->eachById(function (Listing $listing) use ($service): void {
                $this->attempt($listing->id, function () use ($listing, $service): void {
                    DB::transaction(function () use ($listing, $service): void {
                        $current = $service->nearingExpiry()->where('expires_at', '<=', now())->whereKey($listing->id)->lockForUpdate()->first();
                        if (! $current || $service->eidsEnded($current) || ! $service->noticeSentAt($current, 'before_expiry')) {
                            return;
                        }
                        $current->forceFill(['publication_status' => 'expired', 'is_active' => false, 'expired_at' => now()])->save();
                        $this->line("EXPIRED #{$current->id}");
                    });
                });
            });
            $service->expired()->eachById(function (Listing $listing) use ($deletion): void {
                $this->attempt($listing->id, function () use ($listing, $deletion): void {
                    if ($deletion->deleteExpired($listing->id)) {
                        $this->line("DELETED #{$listing->id}");
                    }
                });
            });
            DB::table('listing_lifecycle_deletions')->whereNull('files_cleaned_at')->orderBy('listing_id')
                ->chunkById(100, function ($rows) use ($deletion): void {
                    foreach ($rows as $row) {
                        $this->attempt($row->listing_id, fn () => $deletion->cleanFiles($row->listing_id));
                    }
                }, 'listing_id');
            $service->expired()->eachById(fn (Listing $listing) => $this->attempt($listing->id, function () use ($service, $listing): void {
                // Bu arada yenilenmiş ilana uyarı gitmesin.
                $current = $service->expired()->find($listing->id);
                if ($current && $kind = $service->missingNotice($current)) {
                    $this->deliver($service, $current, $kind);
                }
            }));
            $this->reportUndelivered();
        } finally {
            $lock->release();
        }

        return $this->failed ? self::FAILURE : self::SUCCESS;
    }

    private function warnBeforeExpiry(ListingLifecycleService $service, int $id): void
    {
        $listing = DB::transaction(function () use ($service, $id): ?Listing {
            $current = $service->nearingExpiry()->whereKey($id)->lockForUpdate()->first();
            if (! $current || $service->missingNotice($current) !== 'before_expiry') {
                return null;
            }
            // Uyarı gitse de gitmese de sahibinin en az 3 günü olur; gitmezse her gece yeniden ileri alınır.
            $minimum = now()->addDays(ListingLifecycleService::EXPIRY_WARNING_DAYS);
            if ($current->expires_at->lt($minimum)) {
                Listing::withoutTimestamps(fn () => $current->forceFill(['expires_at' => $minimum])->saveQuietly());
            }

            return $current;
        });
        if ($listing) {
            $this->deliver($service, $listing, 'before_expiry');
        }
    }

    /** Kayıt yalnız mail sunucusu maili kabul ederse yazılır. */
    private function deliver(ListingLifecycleService $service, Listing $listing, string $kind): void
    {
        $listing->loadMissing('user');
        $email = (string) $listing->user?->email;
        $reason = match (true) {
            blank($email) => 'İlan sahibinin e-posta adresi yok',
            ! MailEvents::enabled() => 'Site mail ayarı kapalı',
            default => null,
        };
        $status = 'not_sent';
        if (! $reason) {
            try {
                $listing->user->notify(new ListingLifecycleNotification($listing, $kind));
            } catch (\Throwable $error) {
                $this->failed = true;
                $status = 'failed';
                $reason = 'Mail gönderilemedi: '.$error->getMessage();
            }
        }
        if ($reason) {
            $this->undelivered[$listing->id] = [$listing->title, $kind, $reason];
            MailEvents::record($status, ListingLifecycleNotification::class, $email, ListingLifecycleService::NOTICES[$kind], $reason, $listing->id);
            $this->line("UNDELIVERED #{$listing->id} {$kind}");

            return;
        }
        DB::table('listing_lifecycle_notices')->updateOrInsert(
            ['listing_id' => $listing->id, 'cycle' => $listing->renew_count, 'kind' => $kind], ['sent_at' => now()]);
    }

    private function reportUndelivered(): void
    {
        if (! $this->undelivered) {
            return;
        }
        $lines = [];
        foreach ($this->undelivered as $id => [$title, $kind, $reason]) {
            $lines[] = "#{$id} ".Str::limit($title, 40).' ('.ListingLifecycleService::NOTICES[$kind].'): '.Str::limit($reason, 120);
        }
        MailEvents::notifyAdmins(count($lines).' ilanın süre uyarısı gönderilemedi',
            implode(' • ', array_slice($lines, 0, 5)).(count($lines) > 5 ? ' • …' : '').' Uyarı gidene kadar bu ilanlar sitenin 30 günlük süresi yüzünden kapanmaz ve silinmez.',
            'lifecycle:'.implode('|', $lines), 24 * 7);
    }

    private function attempt(int $id, callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $error) {
            $this->failed = true;
            Log::error('listing_lifecycle_failed', ['listing_id' => $id, 'error' => $error->getMessage()]);
            $this->error("İlan #{$id} işlenemedi; diğer ilanlara devam ediliyor.");
        }
    }
}
