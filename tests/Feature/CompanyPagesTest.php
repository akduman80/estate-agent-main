<?php

namespace Tests\Feature;

use App\Support\Seo\FaqContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class CompanyPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Cache::store('file')->forget('seo.sitemap.xml.v5');
        Cache::store('file')->forget('seo.llms.txt.v2');
    }

    private function jsonLd(string $html, string $type): array
    {
        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $html, $matches);
        foreach ($matches[1] as $json) {
            $data = json_decode($json, true);
            foreach ($data['@graph'] ?? [$data] as $node) {
                if (($node['@type'] ?? null) === $type) {
                    return $node;
                }
            }
        }

        $this->fail("JSON-LD {$type} bulunamadı");
    }

    public function test_about_page_shows_verified_company_details_and_schema(): void
    {
        $response = $this->get('/hakkimizda')->assertOk();
        $html = $response->getContent();

        $response->assertSee('Hakkımızda', false)
            ->assertSee('8000022')
            ->assertSee('08:00 - 17:00')
            ->assertSee('https://www.instagram.com/zydemlak/', false)
            ->assertSee('https://www.facebook.com/zydemlak', false)
            ->assertSee('Toprakkale')
            ->assertDontSee('en güvenilir')
            ->assertDontSee('en iyi');

        $agent = $this->jsonLd($html, 'RealEstateAgent');
        $this->assertSame('Ziyade Emlak', $agent['name']);
        $this->assertContains('https://www.youtube.com/channel/UCpvN-IHD43qyHgh6ADiJjUA', $agent['sameAs']);
        $this->assertContains('https://x.com/zydemlak', $agent['sameAs']);
        $this->assertCount(7, $agent['areaServed']);
        $this->assertArrayNotHasKey('aggregateRating', $agent);
        $this->assertSame('AboutPage', $this->jsonLd($html, 'AboutPage')['@type']);
    }

    public function test_faq_page_lists_every_question_with_matching_faqpage_schema(): void
    {
        $faqs = FaqContent::items('0530 360 77 69', 'info@zydemlak.com');
        $this->assertCount(17, $faqs);

        $response = $this->get('/sss')->assertOk();
        $faqPage = $this->jsonLd($response->getContent(), 'FAQPage');

        $this->assertCount(count($faqs), $faqPage['mainEntity']);
        foreach ($faqs as $index => $faq) {
            $response->assertSee($faq['question']);
            $this->assertSame($faq['question'], $faqPage['mainEntity'][$index]['name']);
            $this->assertNotEmpty($faqPage['mainEntity'][$index]['acceptedAnswer']['text']);
        }

        $response->assertSee('ticaret.gov.tr', false)
            ->assertSee('yatırım tavsiyesi değildir')
            ->assertSee("satış bedelinin %2'si + KDV", false)
            ->assertSee('bir aylık kira bedeli + KDV')
            ->assertDontSee("KDV'siz", false);
    }

    public function test_faq_membership_and_listing_rules_follow_site_settings(): void
    {
        config(['listings.publication_days' => 30, 'listings.renewal_grace_days' => 10]);

        $response = $this->get('/sss')->assertOk()
            ->assertSee('aynı anda en fazla 10, emlak işletmeleri en fazla 50 aktif ilan')
            ->assertSee('30 gün yayında kalır')
            ->assertSee('10 gün içinde yenilemezseniz')
            ->assertSee('en fazla '.config('listings.photos.max_files').' fotoğraf')
            ->assertSee(route('tools.parcel'), false)
            ->assertSee(route('tools.rent'), false)
            ->assertSee(route('tools.map'), false)
            ->assertSee(route('register'), false);

        config(['listings.publication_days' => 45]);
        $this->get('/sss')->assertSee('45 gün yayında kalır');
    }

    public function test_company_pages_are_in_footer_sitemap_and_llms_txt(): void
    {
        $this->get('/')->assertOk()->assertSee(route('seo.about'), false)->assertSee(route('seo.faq'), false);

        $this->get('/sitemap.xml')->assertOk()
            ->assertSee('<loc>'.route('seo.about').'</loc>', false)
            ->assertSee('<loc>'.route('seo.faq').'</loc>', false);

        $this->get('/llms.txt')->assertOk()->assertSee(route('seo.faq'), false)->assertSee('8000022');
    }
}
