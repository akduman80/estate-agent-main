<?php

namespace App\Observers;

use App\Models\Listing;
use App\Services\ListingLifecycleService;

class ListingLifecycleObserver
{
    public function saving(Listing $listing): void
    {
        $service = app(ListingLifecycleService::class);
        if ($service->isExempt($listing)) {
            $listing->expires_at = null;
            $listing->expired_at = null;

            return;
        }
        // Attach a new period only when the existing publication flow approves.
        // Never modify published_at or any EIDS field.
        if ($listing->publication_status === 'approved' && $listing->is_active
            && (! $listing->exists || $listing->isDirty('publication_status') || $listing->isDirty('is_active'))
            && $service->isInitialized()) {
            $listing->expires_at = now()->addDays(config('listings.publication_days'));
            $listing->expired_at = null;
        }
    }
}
