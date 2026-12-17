<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\User;
use App\Models\WhatsappStatusShare;
use App\Services\WhatsappStatusPoster;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WhatsappStatusQueueTest extends TestCase
{
    use RefreshDatabase;

    public function test_queue_lists_never_shared_public_listings_newest_first(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-16 09:00', 'Europe/Istanbul'));
        $old = $this->listing('old', '2026-12-01');
        $new = $this->listing('new', '2026-12-10');
        $this->listing('inactive', '2026-12-12', false);
        $shared = $this->listing('shared', '2026-12-11');
        WhatsappStatusShare::create(['listing_id' => $shared->id, 'shared_on' => '2026-12-15', 'status' => 'accepted']);

        $this->assertSame([$new->id, $old->id], app(WhatsappStatusPoster::class)->queue(5)->pluck('id')->all());
    }

    public function test_automatic_status_queue_uses_unshared_manual_reservations(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-16 09:00', 'Europe/Istanbul'));
        $reserved = $this->listing('reserved', '2026-12-10');
        $confirmed = $this->listing('confirmed', '2026-12-11');
        WhatsappStatusShare::create(['listing_id' => $reserved->id, 'scheduled_at' => now()->subDays(2), 'position' => 1]);
        WhatsappStatusShare::create(['listing_id' => $confirmed->id, 'scheduled_at' => now()->subDays(2), 'position' => 2, 'shared_at' => now()->subDays(2)]);

        $this->assertSame([$reserved->id], app(WhatsappStatusPoster::class)->queue(5)->pluck('id')->all());
    }

    public function test_shared_listings_rotate_oldest_first_only_after_fresh_listings_run_out(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-20 18:00', 'Europe/Istanbul'));
        $older = $this->listing('older', '2026-12-01');
        $newer = $this->listing('newer', '2026-12-02');
        $recent = $this->listing('recent', '2026-12-03');
        $stuck = $this->listing('stuck', '2026-12-04');
        $manual = $this->listing('manual', '2026-12-05');
        WhatsappStatusShare::create(['listing_id' => $newer->id, 'shared_on' => '2026-12-17', 'status' => 'uncertain']);
        WhatsappStatusShare::create(['listing_id' => $older->id, 'shared_on' => '2026-12-14', 'status' => 'accepted', 'shared_at' => '2026-12-14 06:00:00']);
        WhatsappStatusShare::create(['listing_id' => $recent->id, 'shared_on' => '2026-12-18', 'status' => 'accepted']);
        WhatsappStatusShare::create(['listing_id' => $stuck->id, 'shared_on' => '2026-12-10', 'status' => 'sending']);
        WhatsappStatusShare::create(['listing_id' => $manual->id, 'shared_at' => '2026-12-12 10:00:00']);
        $poster = app(WhatsappStatusPoster::class);

        $this->assertSame([$manual->id, $older->id, $newer->id], $poster->queue(5)->pluck('id')->all());

        $fresh = $this->listing('fresh', '2026-12-06');
        $this->assertSame([$fresh->id], $poster->queue(1)->pluck('id')->all());
        $this->assertSame([$fresh->id, $manual->id], $poster->queue(2)->pluck('id')->all());

        // Hiç paylaşılmamış ilan varken eski ilan yeniden gönderilmez.
        $this->assertFalse($poster->post($older, null, true));
        $this->assertSame('accepted', WhatsappStatusShare::where('listing_id', $older->id)->value('status'));
    }

    private function listing(string $slug, string $publishedAt, bool $active = true): Listing
    {
        return Listing::withoutEvents(fn () => Listing::create([
            'user_id' => User::factory()->create()->id,
            'title' => $slug,
            'slug' => $slug,
            'price' => 1000000,
            'type' => 'Satılık',
            'category' => 'Arsa',
            'square_meters' => 500,
            'city_id' => '80',
            'district_id' => 'Sumbas',
            'eids_status' => 'verified',
            'publication_status' => 'approved',
            'published_at' => $publishedAt,
            'is_active' => $active,
        ]));
    }
}
