<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Models\Listing;
use App\Models\User;
use App\Support\Seo\RobotsTxt;
use App\Support\Seo\SeoAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoCenterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        // Site haritası ve llms.txt dosya önbelleğinde tutulur; testler birbirini etkilemesin.
        \Illuminate\Support\Facades\Cache::store('file')->forget('seo.sitemap.xml.v5');
        \Illuminate\Support\Facades\Cache::store('file')->forget('seo.llms.txt.v2');
    }

    public function test_robots_parser_respects_specific_groups_and_longest_match(): void
    {
        $robots = new RobotsTxt("User-agent: *\nDisallow: /admin\n\nUser-agent: GPTBot\nDisallow: /\n\nSitemap: https://zydemlak.com/sitemap.xml\n");

        $this->assertTrue($robots->allows('OAI-SearchBot', '/ilanlar'));
        $this->assertFalse($robots->allows('OAI-SearchBot', '/admin/users'));
        $this->assertFalse($robots->allows('GPTBot', '/ilanlar'));
        $this->assertSame(['https://zydemlak.com/sitemap.xml'], $robots->sitemaps());
    }

    public function test_live_robots_keeps_private_areas_closed_and_search_bots_open(): void
    {
        $robots = RobotsTxt::fromPublic();

        foreach (array_keys(config('seo.search_bots')) as $bot) {
            $this->assertTrue($robots->allows($bot, '/ilanlar'), $bot);
            $this->assertTrue($robots->allows($bot, '/emlak/osmaniye-kiralik'), $bot);
            foreach (['/admin', '/portal', '/eids/callback', '/api/x', '/hesabim'] as $path) {
                $this->assertFalse($robots->allows($bot, $path), $bot.' '.$path);
            }
        }
    }

    public function test_audit_score_is_transparent_and_skips_unmeasured_checks(): void
    {
        $this->createPublishedListing();

        $audit = app(SeoAudit::class)->run();

        $this->assertSame(100, array_sum(array_column($audit['categories'], 'weight')));
        $this->assertLessThan(100, $audit['measurable']);
        $this->assertLessThanOrEqual($audit['measurable'], $audit['score']);
        foreach ($audit['categories'] as $category) {
            foreach ($category['checks'] as $check) {
                if ($check['status'] === SeoAudit::STATUS_NO_DATA) {
                    $this->assertEquals(0, $check['points']);
                    $this->assertStringStartsWith('Veri yok', $check['detail']);
                }
            }
        }
    }

    public function test_seo_center_is_only_for_supervisors_and_can_be_switched_off(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::AGENT, 'account_status' => AccountStatus::ACTIVE]));
        $this->get('/admin/seo-merkezi')->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR, 'account_status' => AccountStatus::ACTIVE]));
        $this->get('/admin/seo-merkezi')->assertOk()->assertSee('Dahili SEO ve AI Hazırlık Puanı')->assertSee('Veri yok');

        config(['seo.enabled' => false]);
        $this->get('/admin/seo-merkezi')->assertForbidden();
        $this->get('/llms.txt')->assertNotFound();
    }

    public function test_llms_txt_lists_public_brand_info_only(): void
    {
        $this->createPublishedListing(['type' => 'Kiralık']);

        $response = $this->get('/llms.txt')->assertOk();

        $this->assertStringStartsWith('text/plain', $response->headers->get('Content-Type'));
        $response->assertSee('ZİYADE EMLAK')->assertSee('0530 360 77 69')->assertSee('info@zydemlak.com')
            ->assertSee('/emlak/osmaniye-kiralik')
            ->assertDontSee('eids_document_no');
    }

    public function test_sitemap_lists_listing_photos_and_landing_has_item_list(): void
    {
        $listing = $this->createPublishedListing(['type' => 'Kiralık']);
        $listing->images()->create(['image_path' => 'listings/test.jpg', 'sort_order' => 0]);

        $this->get('/sitemap.xml')->assertOk()
            ->assertSee('xmlns:image', false)
            ->assertSee('<image:loc>', false);

        $this->get('/emlak/osmaniye-kiralik')->assertOk()
            ->assertSee('"@type":"ItemList"', false)
            ->assertSee('"@type":"BreadcrumbList"', false);

        $this->get('/emlak/osmaniye-kiralik?page=2')->assertOk()
            ->assertSee('emlak/osmaniye-kiralik?page=2">', false);
    }

    private function createPublishedListing(array $attributes = []): Listing
    {
        $user = User::factory()->create();

        return Listing::withoutEvents(fn () => Listing::create(array_merge([
            'user_id' => $user->getKey(),
            'title' => 'Kiralık daire',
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
