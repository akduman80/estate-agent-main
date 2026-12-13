<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\WhatsappStatusShare;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class WhatsappStatusQueue
{
    public const TIMEZONE = 'Europe/Istanbul';

    public function availableListings(): Builder
    {
        return Listing::query()->published()
            ->whereNotIn('listings.id', WhatsappStatusShare::query()->select('listing_id'));
    }

    public function prepare(): void
    {
        $localTime = CarbonImmutable::now(self::TIMEZONE);
        if ($localTime->hour < 9) {
            return;
        }

        $slot = $localTime->setTime($localTime->hour < 19 ? 9 : 19, 0)->utc();

        Cache::lock('whatsapp-status:prepare', 60)->get(function () use ($slot): void {
            DB::transaction(function () use ($slot): void {
                WhatsappStatusShare::query()
                    ->whereNull('shared_at')
                    ->whereNotNull('scheduled_at')
                    ->whereDoesntHave('listing', fn (Builder $query) => $query->published())
                    ->delete();

                $positions = WhatsappStatusShare::query()->where('scheduled_at', $slot)->pluck('position');
                foreach (collect([1, 2])->diff($positions) as $position) {
                    $listing = $this->availableListings()
                        ->orderByRaw('COALESCE(listings.published_at, listings.created_at)')
                        ->orderBy('id')
                        ->first(['id']);

                    if ($listing === null) {
                        break;
                    }

                    WhatsappStatusShare::create([
                        'listing_id' => $listing->id,
                        'scheduled_at' => $slot,
                        'position' => $position,
                    ]);
                }
            });
        });
    }
}
