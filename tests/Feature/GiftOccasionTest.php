<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Filament\Pages\ManageGiftOccasions;
use App\Models\Setting;
use App\Models\User;
use App\Services\DiyanetGiftCalendar;
use App\Services\GiftOccasionCalendar;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

class GiftOccasionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array', 'session.driver' => 'array']);
        Schema::create('settings', function (Blueprint $t): void { $t->id(); $t->string('key')->unique(); $t->json('value')->nullable(); $t->timestamps(); });
        $this->travelTo(\Carbon\Carbon::parse('2026-11-20 12:00:00', 'Europe/Istanbul'));
        Http::preventStrayRequests();
    }

    private function calendar(): GiftOccasionCalendar { return app(GiftOccasionCalendar::class); }

    private function manager(UserRole $role = UserRole::SUPERVISOR): void
    {
        $this->actingAs((new User)->forceFill(['id' => 1, 'name' => 'QA', 'email' => 'qa@example.test', 'role' => $role, 'account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_store_preserves_products_prices_contact_and_adds_only_requested_module(): void
    {
        $this->get('/hediyelik')->assertOk()->assertSee('365 Gün Özel Günler ve Hediyeler')->assertSee('250 TL')->assertSee('200 TL')->assertSee('905303607769')->assertSee('Kupa Bardak');
        $data = $this->calendar()->defaults(); $data['enabled'] = false;
        Setting::create(['key' => config('gift_occasions.setting_key'), 'value' => $data]);
        Setting::clearCache(config('gift_occasions.setting_key'));
        $this->get('/hediyelik')->assertOk()->assertDontSee('data-gift-occasions')->assertSee('250 TL');
    }

    public function test_fifteen_day_boundary_expiry_and_year_rollover(): void
    {
        $c = $this->calendar(); $b = $c->bundle($c->defaults(), 2026);
        $ids = fn ($date) => array_column($c->active($b, $date), 'title');
        $this->assertNotContains('Öğretmenler Günü', $ids('2026-11-08'));
        $this->assertContains('Öğretmenler Günü', $ids('2026-11-09'));
        $this->assertContains('Öğretmenler Günü', $ids('2026-11-24'));
        $this->assertNotContains('Öğretmenler Günü', $ids('2026-11-25'));
        $this->assertContains('Yeni Yıl', $ids('2026-12-31'));
        $this->assertContains('Yeni Yıl', $ids('2027-01-01'));
        $this->assertNotContains('Yeni Yıl', $ids('2027-01-02'));
    }

    public function test_movable_dates_religious_periods_and_two_occurrences_same_year(): void
    {
        $c = $this->calendar(); $b = $c->bundle($c->defaults(), 2026);
        $find = fn ($title, $year) => array_values(array_filter($b['events'], fn ($e) => $e['title'] === $title && str_starts_with($e['date'], (string) $year)));
        $this->assertSame('2026-05-10', $find('Anneler Günü', 2026)[0]['date']);
        $this->assertSame('2027-05-09', $find('Anneler Günü', 2027)[0]['date']);
        $this->assertSame('2026-06-21', $find('Babalar Günü', 2026)[0]['date']);
        $this->assertSame('2027-06-20', $find('Babalar Günü', 2027)[0]['date']);
        $this->assertSame('2026-03-19', $find('Ramazan Ayı', 2026)[0]['last_date']);
        $this->assertSame('2027-03-11', $find('Ramazan Bayramı', 2027)[0]['last_date']);
        $this->assertCount(2, $find('Miraç Kandili', 2027));
        $this->assertCount(2, $find('Berat Kandili', 2028));
    }

    public function test_memorial_and_mourning_suppress_all_commercial_slides(): void
    {
        $c = $this->calendar(); $s = $c->defaults();
        foreach ($s['events'] as &$event) if ($event['id'] === 'fixed-11-10') $event['respect'] = false;
        $b = $c->bundle($s, 2026);
        foreach ($c->active($b, '2026-11-10') as $event) { $this->assertTrue($event['respect']); $this->assertSame('respect', $event['theme']); }
        $b['mourning_start'] = '2026-11-23'; $b['mourning_end'] = '2026-11-25';
        $active = $c->active($b, '2026-11-24');
        $this->assertCount(1, $active); $this->assertSame([], $active[0]['products']);
    }

    public function test_awareness_days_do_not_hide_upcoming_gift_advertisements(): void
    {
        $c = $this->calendar(); $bundle = $c->bundle($c->defaults(), 2026);
        $active = $c->active($bundle, '2026-11-20');
        $this->assertSame('Diş Hekimleri Günü', $active[0]['title']);
        $this->assertContains('Öğretmenler Günü', array_column($active, 'title'));
        $this->assertContains('Dünya Çocuk Hakları Günü', array_column($active, 'title'));
        foreach ($c->active($bundle, '2026-11-10') as $event) $this->assertTrue($event['memorial']);
    }

    public function test_general_advertisement_fills_an_empty_calendar_and_all_default_art_is_local(): void
    {
        $c = $this->calendar(); $settings = $c->defaults(); $settings['events'] = [];
        $active = $c->active($c->bundle($settings, 2026), '2026-08-01');
        $this->assertSame('Her güne özel bir hediye', $active[0]['title']);
        $this->assertNotEmpty($active[0]['products']);
        $bundle = $c->bundle($c->defaults(), 2026);
        foreach (array_merge($bundle['events'], $bundle['perennials']) as $event) {
            $this->assertStringStartsWith('/images/gift-occasions/showcase/', $event['art_url']);
            $this->assertFileExists(public_path(ltrim($event['art_url'], '/')));
        }
    }

    public function test_missing_religious_year_is_never_guessed_and_leap_day_is_validated(): void
    {
        $c = $this->calendar(); $s = $c->defaults();
        $s['events'] = [['id' => 'leap', 'title' => 'Artık yıl', 'rule' => 'annual', 'date' => '2028-02-29', 'respect' => false, 'theme' => 'family', 'active' => true, 'products' => []]];
        $b = $c->bundle($s, 2027); $this->assertSame(['2028-02-29'], array_column($b['events'], 'date'));
        $b = $c->bundle($c->defaults(), 2040);
        $this->assertSame([], array_filter($b['events'], fn ($e) => $e['rule'] === 'religious'));
    }

    public function test_real_diyanet_tables_match_offline_calendar(): void
    {
        $bundled = json_decode(file_get_contents(resource_path('data/gift-religious-days.json')), true);
        foreach ([2026, 2027, 2028] as $year) {
            $events = app(DiyanetGiftCalendar::class)->parse(file_get_contents(base_path('tests/Fixtures/diyanet-'.$year.'.html')), $year);
            foreach ($bundled[$year]['events'] as $event) $this->assertContains($event, $events, (string) $year);
        }
    }

    public function test_updater_follows_only_official_year_links_and_retains_data_on_failure(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('gift-occasions/religious.json', json_encode(['2030' => ['source' => 'verified', 'events' => []]]));
        Http::fake([
            '*dinigunler.php?yil=2026' => Http::response('<a href="icerik.php?icerik=2026">2026 Yılı Dini Günler</a>'),
            '*icerik.php?icerik=2026' => Http::response(file_get_contents(base_path('tests/Fixtures/diyanet-2026.html'))),
            '*' => Http::response('Unavailable', 503),
        ]);
        $this->artisan('gifts:refresh-religious-calendar', ['--year' => '2026'])->assertExitCode(1);
        $saved = json_decode(Storage::disk('local')->get('gift-occasions/religious.json'), true);
        $this->assertArrayHasKey(2026, $saved); $this->assertArrayHasKey(2030, $saved); $this->assertArrayNotHasKey(2027, $saved);
        Http::assertSent(fn ($request) => str_contains($request->header('User-Agent')[0] ?? '', 'ZiyadeEmlakCalendar/1.0'));
    }

    public function test_admin_can_save_preview_and_add_an_occasion_without_changing_other_settings(): void
    {
        $this->manager();
        Setting::create(['key' => 'unrelated', 'value' => ['keep' => true]]);
        $s = $this->calendar()->defaults();
        $s['interval'] = 7; $s['events'] = [array_merge($s['events'][0], ['id' => 'custom-qa', 'title' => 'Özel teşekkür günü', 'date' => '2026-12-15', 'start' => null, 'end' => null])];
        $editor = Livewire::test(ManageGiftOccasions::class)->fillForm($s)->call('preview')->assertHasNoFormErrors()->assertSet('previewHtml', fn ($html) => str_contains($html, 'Özel teşekkür günü'));
        $editor->callFormComponentAction('events', 'previewOccasion', arguments: ['item' => array_key_first($editor->get('data.events'))])->assertHasNoFormErrors()->assertSet('previewHtml', fn ($html) => str_contains($html, 'preview_event'));
        $editor->call('save')->assertHasNoFormErrors();
        $this->assertSame(7, Setting::where('key', config('gift_occasions.setting_key'))->first()->value['interval']);
        $this->assertSame(['keep' => true], Setting::where('key', 'unrelated')->first()->value);
    }

    public function test_unauthorized_users_cannot_manage_ads_and_concurrent_edits_are_rejected(): void
    {
        $this->manager(UserRole::EDITOR);
        Livewire::test(ManageGiftOccasions::class)->assertForbidden();
        $this->manager();
        $editor = Livewire::test(ManageGiftOccasions::class);
        Setting::create(['key' => config('gift_occasions.setting_key'), 'value' => $this->calendar()->defaults()]);
        $editor->call('save')->assertHasFormErrors(['enabled']);
    }

    public function test_admin_image_upload_is_optimized_to_local_webp(): void
    {
        Storage::fake('gift_occasions'); $this->manager();
        $s = $this->calendar()->defaults(); $s['events'] = [$s['events'][0]];
        $s['events'][0]['media_credit'] = 'İşletmenin kendi çekimi; ticari kullanım işletmeye aittir.';
        $s['events'][0]['media'] = ['test-file' => UploadedFile::fake()->image('original.png', 2000, 1500)];
        Livewire::test(ManageGiftOccasions::class)->fillForm($s)->call('save')->assertHasNoFormErrors();
        $path = Setting::where('key', config('gift_occasions.setting_key'))->first()->value['events'][0]['media'];
        $this->assertStringEndsWith('.webp', $path); Storage::disk('gift_occasions')->assertExists($path);
        [$width, $height] = getimagesize(Storage::disk('gift_occasions')->path($path));
        $this->assertLessThanOrEqual(1600, $width); $this->assertLessThanOrEqual(1200, $height);
    }

    public function test_admin_video_upload_retains_local_mp4_and_license_credit(): void
    {
        Storage::fake('gift_occasions'); $this->manager();
        $s = $this->calendar()->defaults(); $s['events'] = [$s['events'][0]];
        $bytes = file_get_contents(base_path('tests/Fixtures/gift-original-video.mp4'));
        $s['events'][0]['media_credit'] = 'Özgün tuval animasyonu; bu proje için üretilmiştir.';
        $s['events'][0]['media'] = ['test-video' => UploadedFile::fake()->createWithContent('original.mp4', $bytes)->mimeType('video/mp4')];
        Livewire::test(ManageGiftOccasions::class)->fillForm($s)->call('save')->assertHasNoFormErrors();
        $saved = Setting::where('key', config('gift_occasions.setting_key'))->first()->value;
        $path = $saved['events'][0]['media'];
        $this->assertStringEndsWith('.mp4', $path); Storage::disk('gift_occasions')->assertExists($path);
        $this->assertSame($bytes, Storage::disk('gift_occasions')->get($path));
        $this->assertSame($s['events'][0]['media_credit'], $saved['events'][0]['media_credit']);
        $this->assertSame('video', $this->calendar()->bundle($saved, 2026)['events'][0]['media_type']);
    }
}
