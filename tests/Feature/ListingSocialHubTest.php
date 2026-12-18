<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Listing;
use App\Models\User;
use App\Services\SosyalMedyaHub;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ListingSocialHubTest extends TestCase
{
    use RefreshDatabase;

    private function listing(): Listing
    {
        $this->withoutVite();
        Storage::fake('public');
        config(['app.url' => 'https://www.zydemlak.com']);
        $listing = Listing::withoutEvents(fn () => Listing::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Merkezde satılık daire', 'slug' => 'merkezde-satilik-daire',
            'description' => '<p>Asansörlü</p>', 'price' => 2500000, 'type' => 'Satılık', 'category' => 'Daire',
            'city_id' => '80', 'district_id' => 'Merkez',
            'publication_status' => 'approved', 'is_active' => true, 'eids_status' => 'verified',
        ]));
        Storage::disk('public')->put('listings/kapak.png', UploadedFile::fake()->image('kapak.png', 800, 600)->get());
        $listing->images()->create(['image_path' => 'listings/kapak.png', 'is_main' => true]);

        return $listing;
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::SUPERVISOR]);
    }

    public function test_button_is_only_visible_to_admin(): void
    {
        $listing = $this->listing();
        $this->get(route('listings.show', $listing->slug))->assertOk()->assertDontSee('data-listing-hub', false);
        $this->actingAs(User::factory()->create(['role' => UserRole::AGENT]))
            ->get(route('listings.show', $listing->slug))->assertOk()->assertDontSee('data-listing-hub', false);
        $this->actingAs($this->admin())
            ->get(route('listings.show', $listing->slug))->assertOk()->assertSee('data-listing-hub', false)->assertSee('Tüm platformlarda paylaş');
    }

    public function test_only_admin_can_share(): void
    {
        $listing = $this->listing();
        $this->postJson(route('listings.social-hub.share', $listing->slug))->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => UserRole::AGENT]))
            ->postJson(route('listings.social-hub.share', $listing->slug))->assertForbidden();
    }

    public function test_unconfigured_hub_reports_clear_error(): void
    {
        $listing = $this->listing();
        $this->actingAs($this->admin())->postJson(route('listings.social-hub.share', $listing->slug), ['whatsapp' => false])
            ->assertOk()->assertJsonPath('hub', null)->assertJsonFragment(['hub_error' => 'Sosyal Medya uygulaması bağlı değil. Yönetim > Sosyal Medya Bağlantısı sayfasından adres ve anahtarı girin.']);
    }

    public function test_listing_is_sent_to_hub_with_caption_and_social_image(): void
    {
        $listing = $this->listing();
        SosyalMedyaHub::saveSettings('https://sosyal.example.test/', 'sm_testanahtar1234567890');
        Http::fake([
            'sosyal.example.test/dis.php?a=paylas' => Http::response(['id' => 7, 'hesaplar' => [['platform' => 'instagram', 'platform_ad' => 'Instagram', 'ad' => '@zydemlak']], 'atlanan' => []], 202),
            'sosyal.example.test/dis.php?a=durum&id=7' => Http::response(['id' => 7, 'bitti' => true, 'sonuclar' => []]),
        ]);

        $this->actingAs($admin = $this->admin())->postJson(route('listings.social-hub.share', $listing->slug), ['whatsapp' => false])
            ->assertOk()->assertJsonPath('hub.id', 7)->assertJsonPath('hub_error', null);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://sosyal.example.test/dis.php?a=paylas'
                && $request->hasHeader('X-Api-Anahtar', 'sm_testanahtar1234567890')
                && str_contains($request['metin'], 'Merkezde satılık daire')
                && str_contains($request['metin'], '/ilan/merkezde-satilik-daire')
                && str_contains($request['medya_url'], '/ilan/merkezde-satilik-daire/paylasim-gorseli/');
        });

        $this->actingAs($admin)->getJson(route('listings.social-hub.status', 7))->assertOk()->assertJsonPath('bitti', true);
    }

    public function test_second_share_asks_before_repeating(): void
    {
        $listing = $this->listing();
        SosyalMedyaHub::saveSettings('https://sosyal.example.test/', 'sm_testanahtar1234567890');
        Http::fake(['sosyal.example.test/dis.php?a=paylas' => Http::response(['id' => 8, 'hesaplar' => [], 'atlanan' => []], 202)]);
        $url = route('listings.social-hub.share', $listing->slug);

        $this->actingAs($admin = $this->admin())->postJson($url, ['whatsapp' => false])->assertOk();
        $this->actingAs($admin)->postJson($url, ['whatsapp' => false])->assertStatus(409)->assertJsonPath('tekrar_sor', true);
        $this->actingAs($admin)->postJson($url.'?tekrar=1', ['whatsapp' => false])->assertOk()->assertJsonPath('hub.id', 8);
        Http::assertSentCount(2);
    }
}
