<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoLandingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_osmaniye_landing_pages_and_listing_index_are_available(): void
    {
        $this->get('/emlak/osmaniye')->assertOk();
        $this->get('/emlak/osmaniye-kadirli-satilik-daire')->assertOk();
        $this->get('/emlak/osmaniye-yanlis-adres')->assertNotFound();
        $this->get('/ilanlar')->assertOk();
    }

    public function test_rental_landing_recommends_only_matching_rentals_and_hides_empty_block(): void
    {
        $rental = $this->createPublishedListing(['title' => 'Kiralık 1+1 daire', 'type' => 'Kiralık']);
        $this->createPublishedListing(['title' => 'Satılık arsa', 'type' => 'Satılık', 'is_featured' => true]);

        $response = $this->get('/emlak/osmaniye-kiralik');

        $response->assertOk()
            ->assertSee($rental->title)
            ->assertDontSee('Satılık arsa')
            ->assertDontSee('Önerilen İlanlar')
            ->assertDontSee('Tüm ilanlar EİDS ile doğrulanır');
        $this->assertTrue($response->viewData('recommendedListings')->isEmpty());
    }

    public function test_recommendations_skip_listings_already_on_the_page(): void
    {
        $listings = collect(range(1, 14))->map(fn ($i) => $this->createPublishedListing([
            'title' => 'Kiralık daire '.$i,
            'type' => 'Kiralık',
        ]));
        $this->createPublishedListing(['title' => 'Satılık ev', 'type' => 'Satılık']);

        $response = $this->get('/emlak/osmaniye-kiralik')->assertOk();

        $shown = $response->viewData('listings')->pluck('id');
        $recommended = $response->viewData('recommendedListings');

        $this->assertNotEmpty($recommended);
        $this->assertEmpty($recommended->pluck('id')->intersect($shown));
        $this->assertSame(['Kiralık'], $recommended->pluck('type')->unique()->values()->all());
        $this->assertCount(14, $listings);
    }

    private function createPublishedListing(array $attributes = []): Listing
    {
        $user = User::factory()->create();

        return Listing::withoutEvents(fn () => Listing::create(array_merge([
            'user_id' => $user->getKey(),
            'title' => 'Satılık daire',
            'slug' => fake()->unique()->slug(),
            'description' => 'Test ilanı',
            'price' => 15000,
            'currency' => 'TRY',
            'type' => 'Satılık',
            'category' => 'Daire',
            'city_id' => 'Osmaniye',
            'district_id' => 'Merkez',
            'neighborhood_id' => 'Rahime Hatun',
            'eids_status' => 'verified',
            'publication_status' => 'approved',
            'published_at' => now(),
            'is_active' => true,
        ], $attributes)));
    }
}
