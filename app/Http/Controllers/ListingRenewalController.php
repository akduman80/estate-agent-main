<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Services\ListingLifecycleService;
use Illuminate\Http\Request;

class ListingRenewalController extends Controller
{
    public function show(Request $request, Listing $listing, ListingLifecycleService $service)
    {
        abort_unless($service->canManage($listing, $request->user()), 403);

        return response()->json($this->data($listing, $service));
    }

    public function store(Request $request, Listing $listing, ListingLifecycleService $service)
    {
        $renewed = $service->renew($listing, $request->user());

        return response()->json($this->data($renewed, $service));
    }

    private function data(Listing $listing, ListingLifecycleService $service): array
    {
        return [
            'id' => $listing->id, 'publication_status' => $listing->publication_status,
            'expires_at' => $listing->expires_at?->toIso8601String(),
            'expired_at' => $listing->expired_at?->toIso8601String(),
            'renewed_at' => $listing->renewed_at?->toIso8601String(),
            'renew_count' => $listing->renew_count, 'remaining_days' => $service->remainingDays($listing),
            'exempt' => $service->isExempt($listing),
        ];
    }
}
