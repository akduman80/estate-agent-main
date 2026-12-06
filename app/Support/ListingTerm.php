<?php

namespace App\Support;

use App\Models\Listing;
use App\Services\ListingLifecycleService;
use Illuminate\Support\Carbon;

/** Ekranlarda gösterilecek ilan süresi; kuralların kaynağı ListingLifecycleService'tir. */
final class ListingTerm
{
    public const WARNING_DAYS = 5;

    /**
     * @return array{state: string, unlimited: bool, published_at: ?Carbon, expires_at: ?Carbon, deletes_at: ?Carbon, days_left: ?int, label: string, tone: string}
     */
    public static function for(Listing $listing): array
    {
        $service = app(ListingLifecycleService::class);
        $base = ['unlimited' => false, 'published_at' => $listing->published_at, 'expires_at' => $listing->expires_at, 'deletes_at' => null, 'days_left' => null];

        if ($service->isExempt($listing)) {
            return [...$base, 'state' => 'unlimited', 'unlimited' => true, 'expires_at' => null, 'label' => 'Süresiz', 'tone' => 'neutral'];
        }

        // Süre sistemi tarafından kapatılan ilan (EİDS görevinin kapattıklarında expired_at boştur).
        if ($listing->publication_status === 'expired' && $listing->expired_at) {
            return [...$base, 'state' => 'expired', 'days_left' => 0,
                'deletes_at' => $listing->expired_at->copy()->addDays((int) config('listings.renewal_grace_days')),
                'label' => 'Süresi doldu – yenileme bekliyor', 'tone' => 'danger'];
        }

        if (! $listing->expires_at || $listing->publication_status !== 'approved') {
            return [...$base, 'state' => 'none', 'label' => '—', 'tone' => 'neutral'];
        }

        $days = $service->remainingDays($listing);
        if ($days <= 0) {
            return [...$base, 'state' => 'expired', 'days_left' => 0, 'label' => 'Süresi doldu – yenileme bekliyor', 'tone' => 'danger'];
        }

        return [...$base, 'state' => 'active', 'days_left' => $days, 'label' => "Kalan süre: {$days} gün",
            'tone' => $days <= self::WARNING_DAYS ? 'warning' : 'normal'];
    }

    public static function date(?Carbon $date): string
    {
        return $date ? $date->copy()->timezone('Europe/Istanbul')->format('d.m.Y') : '-';
    }

    /** Filament rozet rengi. */
    public static function color(string $tone): string
    {
        return match ($tone) {
            'danger' => 'danger',
            'warning' => 'warning',
            'normal' => 'success',
            default => 'gray',
        };
    }
}
