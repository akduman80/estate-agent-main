<?php

namespace App\Console\Commands;

use App\Models\Listing;
use App\Notifications\ListingLifecycleNotification;
use App\Services\ListingLifecycleDeletionService;
use App\Services\ListingLifecycleService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProcessListingLifecycle extends Command
{
    protected $signature = 'listings:lifecycle {--dry-run}';

    protected $description = '30 günlük ilan süresi, uyarılar ve 10 günlük yenileme sonrası kalıcı silme.';

    private bool $failed = false;

    public function handle(ListingLifecycleService $service, ListingLifecycleDeletionService $deletion): int
    {
        if (! $service->isInitialized()) {
            $this->warn('Önce listings:initialize-lifecycle çalıştırılmalı.');

            return self::SUCCESS;
        }
        // Dry run is completely read-only, including cache, notices and cleanup outbox.
        if ($this->option('dry-run')) {
            $this->expiring($service)->eachById(fn (Listing $l) => $this->line("EXPIRE #{$l->id} owner={$l->user_id} {$l->title}"));
            $this->deleting($service)->eachById(fn (Listing $l) => $this->line("DELETE #{$l->id} owner={$l->user_id} {$l->title}"));
            $this->info('Deneme modu: hiçbir değişiklik yapılmadı.');

            return self::SUCCESS;
        }
        $lock = Cache::lock('listing-lifecycle-processing', 86400);
        if (! $lock->get()) {
            $this->warn('Başka bir ilan süre görevi çalışıyor.');

            return self::SUCCESS;
        }
        try {
            $this->expiring($service)->eachById(function (Listing $listing) use ($service): void {
                $this->attempt($listing->id, function () use ($listing, $service): void {
                    DB::transaction(function () use ($listing, $service): void {
                        $current = $this->expiring($service)->whereKey($listing->id)->lockForUpdate()->first();
                        if (! $current) {
                            return;
                        }
                        $current->forceFill(['publication_status' => 'expired', 'is_active' => false, 'expired_at' => now()])->save();
                        $this->line("EXPIRED #{$current->id}");
                    });
                });
            });
            $this->deleting($service)->eachById(function (Listing $listing) use ($deletion): void {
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
            $this->sendNotices($service);
        } finally {
            $lock->release();
        }

        return $this->failed ? self::FAILURE : self::SUCCESS;
    }

    private function expiring(ListingLifecycleService $service)
    {
        return $service->eligible(Listing::where('publication_status', 'approved')->where('is_active', true))
            ->whereNotNull('expires_at')->where('expires_at', '<=', now());
    }

    private function deleting(ListingLifecycleService $service)
    {
        return $service->eligible(Listing::where('publication_status', 'expired'))->whereNotNull('expired_at')
            ->where('expired_at', '<=', now()->subDays(config('listings.renewal_grace_days')));
    }

    private function sendNotices(ListingLifecycleService $service): void
    {
        // Windows use <= to catch a missed day, and unique receipts avoid repeats.
        $candidates = [
            'before_expiry' => $service->eligible(Listing::where('publication_status', 'approved')->where('is_active', true))
                ->where('expires_at', '>', now())->where('expires_at', '<=', now()->addDays(3)),
            'expired' => $service->eligible(Listing::where('publication_status', 'expired'))->whereNotNull('expired_at'),
            'before_deletion' => $service->eligible(Listing::where('publication_status', 'expired'))->whereNotNull('expired_at')
                ->where('expired_at', '<=', now()->subDays(config('listings.renewal_grace_days') - 2)),
        ];
        foreach ($candidates as $kind => $query) {
            $query->eachById(function (Listing $listing) use ($kind): void {
                $this->attempt($listing->id, function () use ($listing, $kind): void {
                    DB::transaction(function () use ($listing, $kind): void {
                        $current = Listing::whereKey($listing->id)->lockForUpdate()->first();
                        if (! $current || $current->renew_count !== $listing->renew_count || $current->publication_status !== $listing->publication_status) {
                            return;
                        }
                        $receipt = ['listing_id' => $current->id, 'cycle' => $current->renew_count, 'kind' => $kind];
                        if (DB::table('listing_lifecycle_notices')->where($receipt)->exists()) {
                            return;
                        }
                        if (! $current->user?->email) {
                            \Illuminate\Support\Facades\Log::warning('listing_lifecycle_notice_skipped', ['listing_id' => $current->id, 'kind' => $kind, 'reason' => 'ilan sahibinin e-posta adresi yok']);

                            return;
                        }
                        $current->user->notify(new ListingLifecycleNotification($current, $kind));
                        DB::table('listing_lifecycle_notices')->insert([...$receipt, 'sent_at' => now()]);
                    });
                });
            });
        }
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
