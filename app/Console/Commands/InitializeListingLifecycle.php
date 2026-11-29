<?php

namespace App\Console\Commands;

use App\Models\Listing;
use App\Services\ListingLifecycleService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class InitializeListingLifecycle extends Command
{
    protected $signature = 'listings:initialize-lifecycle {--dry-run}';

    protected $description = 'Mevcut yayındaki ilanlara devreye alma tarihinden 30 gün süre tanır (bir kez).';

    public function handle(ListingLifecycleService $service): int
    {
        if ($service->isInitialized()) {
            $this->info('Sistem zaten başlatılmış. Mevcut tarihler değiştirilmedi.');

            return self::SUCCESS;
        }
        if ($this->option('dry-run')) {
            $service->eligible(Listing::where('publication_status', 'approved')->where('is_active', true))
                ->eachById(fn (Listing $listing) => $this->line("INITIALIZE #{$listing->id} owner={$listing->user_id} expires=".now()->addDays(config('listings.publication_days'))->toIso8601String()));
            $this->info('Deneme modu: hiçbir değişiklik yapılmadı.');

            return self::SUCCESS;
        }
        DB::transaction(function () use ($service): void {
            $state = DB::table('listing_lifecycle_state')->where('id', 1)->lockForUpdate()->first();
            if ($state->activated_at !== null) {
                return;
            }
            $activatedAt = now();
            $service->eligible(Listing::where('publication_status', 'approved')->where('is_active', true))
                ->whereNull('expires_at')->update([
                    'expires_at' => $activatedAt->copy()->addDays(config('listings.publication_days')),
                    'updated_at' => DB::raw('updated_at'),
                ]);
            DB::table('listing_lifecycle_state')->where('id', 1)->update(['activated_at' => $activatedAt]);
        });
        $this->info('İlan süreleri başlatıldı. Hiçbir ilan yayından kaldırılmadı veya silinmedi.');

        return self::SUCCESS;
    }
}
