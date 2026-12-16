<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\WhatsappStatus;
use App\Models\Listing;
use App\Models\User;
use App\Models\WhatsappStatusShare;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsappStatusQueueTest extends TestCase
{
    use RefreshDatabase;

    public function test_slots_select_unique_public_listings_in_publication_order(): void
    {
        $sample = $this->listing('sample', '2026-12-01');
        $first = $this->listing('first', '2026-12-02');
        $unavailable = $this->listing('unavailable', '2026-12-03', false);
        $second = $this->listing('second', '2026-12-04');
        $third = $this->listing('third', '2026-12-05');
        $fourth = $this->listing('fourth', '2026-12-06');
        $new = $this->listing('new', '2026-12-13');

        $this->travelTo(CarbonImmutable::parse('2026-12-13 08:59', 'Europe/Istanbul'));
        $this->artisan('whatsapp-status:prepare', ['--record-shared' => $sample->slug])->assertSuccessful();
        $this->artisan('whatsapp-status:prepare')->assertSuccessful();
        $this->assertSame(1, WhatsappStatusShare::count());

        $this->travel(1)->minute();
        $this->artisan('whatsapp-status:prepare')->assertSuccessful();
        $this->artisan('whatsapp-status:prepare')->assertSuccessful();
        $this->assertSame([$first->id, $second->id], $this->scheduledListingIds());

        $second->forceFill(['is_active' => false])->saveQuietly();
        $this->travel(5)->minutes();
        $this->artisan('whatsapp-status:prepare')->assertSuccessful();
        $this->assertSame([$first->id, $third->id], $this->scheduledListingIds());

        $this->travelTo(CarbonImmutable::parse('2026-12-13 19:00', 'Europe/Istanbul'));
        $this->artisan('whatsapp-status:prepare')->assertSuccessful();
        $this->assertSame([$first->id, $third->id, $fourth->id, $new->id], $this->scheduledListingIds());
        $this->assertDatabaseMissing('whatsapp_status_shares', ['listing_id' => $unavailable->id]);
    }

    public function test_supervisor_can_confirm_a_prepared_share_only_once(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-13 09:00', 'Europe/Istanbul'));
        $listing = $this->listing('public', '2026-12-12');
        $this->artisan('whatsapp-status:prepare')->assertSuccessful();
        $share = WhatsappStatusShare::where('listing_id', $listing->id)->firstOrFail();

        $this->actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]));
        $component = Livewire::test(WhatsappStatus::class)
            ->assertSee(route('listings.show', $listing->slug))
            ->call('markShared', $share->id)
            ->assertDontSee(route('listings.show', $listing->slug));

        $sharedAt = $share->refresh()->shared_at;
        $this->assertNotNull($sharedAt);
        $this->travel(5)->minutes();
        $component->call('markShared', $share->id);
        $this->assertTrue($share->refresh()->shared_at->equalTo($sharedAt));
    }

    public function test_automatic_status_queue_uses_unshared_manual_reservations(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-16 09:00', 'Europe/Istanbul'));
        $reserved = $this->listing('reserved', '2026-12-10');
        $confirmed = $this->listing('confirmed', '2026-12-11');
        WhatsappStatusShare::create(['listing_id' => $reserved->id, 'scheduled_at' => now()->subDays(2), 'position' => 1]);
        WhatsappStatusShare::create(['listing_id' => $confirmed->id, 'scheduled_at' => now()->subDays(2), 'position' => 2, 'shared_at' => now()->subDays(2)]);

        $this->assertSame([$reserved->id], app(\App\Services\WhatsappStatusPoster::class)->queue(5)->pluck('id')->all());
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
        $poster = app(\App\Services\WhatsappStatusPoster::class);

        $this->assertSame([$manual->id, $older->id, $newer->id], $poster->queue(5)->pluck('id')->all());

        $fresh = $this->listing('fresh', '2026-12-06');
        $this->assertSame([$fresh->id], $poster->queue(1)->pluck('id')->all());
        $this->assertSame([$fresh->id, $manual->id], $poster->queue(2)->pluck('id')->all());

        // Hiç paylaşılmamış ilan varken eski ilan yeniden gönderilmez.
        $this->assertFalse($poster->post($older, null, true));
        $this->assertSame('accepted', WhatsappStatusShare::where('listing_id', $older->id)->value('status'));
    }

    private function scheduledListingIds(): array
    {
        return WhatsappStatusShare::whereNotNull('scheduled_at')
            ->orderBy('scheduled_at')->orderBy('position')->pluck('listing_id')->all();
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
