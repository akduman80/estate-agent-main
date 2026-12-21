<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\WhatsappStatusSharing;
use App\Models\Listing;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappStatusShare;
use App\Services\ListingSocialPreview;
use App\Services\WhatsappStatusPoster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsappStatusRecipientsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_status_uses_recent_individual_chats_before_saved_contacts(): void
    {
        config(['whatsapp.url' => 'http://127.0.0.1', 'whatsapp.instance' => 'test', 'whatsapp.key' => 'fake']);
        WhatsappStatusPoster::saveSettings(['mode' => 'text', 'max_recipients' => 3]);
        Setting::create(['key' => 'wa_status_recipient_offset', 'value' => 2]);
        Http::preventStrayRequests();
        Http::fake([
            '*/instance/fetchInstances*' => Http::response([['name' => 'test', 'ownerJid' => '100:2@s.whatsapp.net']]),
            '*/chat/findChats/test' => Http::response([
                ['remoteJid' => '102@s.whatsapp.net', 'lastMessage' => ['messageTimestamp' => 100]],
                ['remoteJid' => '101@g.us', 'lastMessage' => ['messageTimestamp' => 700]],
                ['remoteJid' => 'status@broadcast', 'lastMessage' => ['messageTimestamp' => 600]],
                ['remoteJid' => '100@s.whatsapp.net', 'lastMessage' => ['messageTimestamp' => 500]],
                ['remoteJid' => '103@s.whatsapp.net', 'lastMessage' => ['messageTimestamp' => 200]],
            ]),
            '*/chat/findContacts/test' => Http::response([
                ['remoteJid' => '100@s.whatsapp.net'],
                ['remoteJid' => '103@s.whatsapp.net'],
                ['remoteJid' => '104@s.whatsapp.net', 'isSaved' => false],
                ['remoteJid' => '105@s.whatsapp.net', 'isSaved' => true],
                ['remoteJid' => '106@s.whatsapp.net'],
            ]),
            '*/message/sendStatus/test' => Http::response(['key' => ['remoteJid' => 'status@broadcast', 'id' => 'test-id']], 201),
        ]);

        $this->assertSame(['103@s.whatsapp.net', '102@s.whatsapp.net', '105@s.whatsapp.net'],
            app(WhatsappStatusPoster::class)->statusAudience()['statusJidList']);
        $this->assertSame(2, Setting::get('wa_status_recipient_offset'));
    }

    public function test_status_rotates_saved_individual_contacts_when_recent_chats_are_empty(): void
    {
        config(['whatsapp.url' => 'http://127.0.0.1', 'whatsapp.instance' => 'test', 'whatsapp.key' => 'fake']);
        WhatsappStatusPoster::saveSettings(['enabled' => true, 'mode' => 'text', 'max_recipients' => 2]);
        Http::preventStrayRequests();
        Http::fake([
            '*/instance/fetchInstances*' => Http::response([['name' => 'test', 'ownerJid' => '100:2@s.whatsapp.net']]),
            '*/chat/findChats/test' => Http::response([]),
            '*/chat/findContacts/test' => Http::response([
                ['remoteJid' => '105@s.whatsapp.net'],
                ['remoteJid' => '101@g.us'],
                ['remoteJid' => '103@s.whatsapp.net', 'isSaved' => true],
                ['remoteJid' => '100@s.whatsapp.net'],
                ['remoteJid' => 'status@broadcast'],
                ['remoteJid' => '101@s.whatsapp.net'],
                ['remoteJid' => '104@s.whatsapp.net', 'isSaved' => false],
                ['remoteJid' => '103@s.whatsapp.net'],
            ]),
            '*/message/sendStatus/test' => Http::response(['key' => ['remoteJid' => 'status@broadcast', 'id' => 'test-id']], 201),
        ]);

        $batches = [];
        foreach ([2, 1, 0] as $offset) {
            $batches[] = app(WhatsappStatusPoster::class)->statusAudience()['statusJidList'];
            $this->assertSame($offset, Setting::get('wa_status_recipient_offset'));
        }

        $this->assertSame([
            ['101@s.whatsapp.net', '103@s.whatsapp.net'],
            ['105@s.whatsapp.net', '101@s.whatsapp.net'],
            ['103@s.whatsapp.net', '105@s.whatsapp.net'],
        ], $batches);
    }

    public function test_status_is_never_sent_without_eligible_recipients(): void
    {
        config(['whatsapp.url' => 'http://127.0.0.1', 'whatsapp.instance' => 'test', 'whatsapp.key' => 'fake']);
        $this->mock(ListingSocialPreview::class)->shouldReceive('image')->once()->andReturn(['url' => 'https://zydemlak.com/share.jpg']);
        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1/' => Http::response(['version' => '2.3.7']),
            '*/instance/fetchInstances*' => Http::response([['name' => 'test', 'ownerJid' => '100@s.whatsapp.net']]),
            '*/chat/fetchPrivacySettings/test' => Http::response(['status' => 'all']),
            '*/chat/findContacts/test' => Http::response([['remoteJid' => '100@s.whatsapp.net', 'isSaved' => true]]),
        ]);

        $this->assertFalse(app(WhatsappStatusPoster::class)->post($this->listing(), null, true));
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/message/sendStatus/'));
        $this->assertSame('no_status_recipients', WhatsappStatusShare::sole()->error_code);
    }

    public function test_listing_status_targets_the_fresh_saved_contact_list_and_logs_acceptance_without_views(): void
    {
        config(['whatsapp.url' => 'http://127.0.0.1', 'whatsapp.instance' => 'test', 'whatsapp.key' => 'fake']);
        WhatsappStatusPoster::saveSettings(['enabled' => true, 'max_recipients' => 1]);
        $this->mock(ListingSocialPreview::class)->shouldReceive('image')->twice()->andReturn(['url' => 'https://zydemlak.com/share.jpg']);
        $contacts = [
            ['remoteJid' => '100@s.whatsapp.net', 'isSaved' => true],
            ['remoteJid' => '101@s.whatsapp.net', 'isSaved' => true, 'pushName' => null],
            ['remoteJid' => '101:2@s.whatsapp.net', 'isSaved' => true],
            ['remoteJid' => '102@lid', 'isSaved' => true],
            ['remoteJid' => '103@s.whatsapp.net', 'isSaved' => false],
            ['remoteJid' => '104@g.us', 'isSaved' => true],
            ['remoteJid' => '105@newsletter', 'isSaved' => true],
        ];
        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1/' => Http::response(['version' => '2.3.7']),
            '*/instance/fetchInstances*' => Http::response([['name' => 'test', 'ownerJid' => '100:2@s.whatsapp.net']]),
            '*/chat/fetchPrivacySettings/test' => Http::response(['status' => 'all']),
            '*/chat/findContacts/test' => Http::sequence()->push($contacts)->push([
                ...$contacts, ['remoteJid' => '106@s.whatsapp.net', 'isSaved' => true],
            ]),
            '*/message/sendStatus/test' => Http::response(['key' => ['remoteJid' => 'status@broadcast', 'id' => 'test-id']], 201),
        ]);
        Log::spy();
        $poster = app(WhatsappStatusPoster::class);
        $first = $this->listing();
        $this->assertTrue($poster->post($first, '09:00', false));
        $this->assertTrue($poster->post($this->listing('yeni-ilan'), '09:00', false));
        $this->travel(1)->days();
        $this->assertFalse($poster->post($first, null, true));

        $requests = Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/message/sendStatus/test'));
        $this->assertSame([
            ['100@s.whatsapp.net', '101@s.whatsapp.net', '102@lid'],
            ['100@s.whatsapp.net', '101@s.whatsapp.net', '102@lid', '106@s.whatsapp.net'],
        ], $requests->map(fn (array $pair) => $pair[0]['statusJidList'])->values()->all());
        $firstRequest = $requests->first()[0];
        $this->assertFalse($firstRequest['allContacts']);
        $this->assertSame('image', $firstRequest['type']);
        $this->assertSame('https://zydemlak.com/share.jpg', $firstRequest['content']);
        $this->assertStringContainsString('https://www.zydemlak.com/ilan/durum-denemesi', $firstRequest['caption']);
        $metrics = WhatsappStatusShare::where('listing_id', $first->id)->firstOrFail()->metrics();
        $this->assertSame(7, $metrics['contact_count']);
        $this->assertSame(3, $metrics['valid_count']);
        $this->assertSame(2, $metrics['target_count']);
        $this->assertNull($metrics['delivery_count']);
        $this->assertNull($metrics['view_count']);
        $this->assertNull(WhatsappStatusShare::where('listing_id', $first->id)->firstOrFail()->shared_at);
        $this->assertStringNotContainsString('101@s.whatsapp.net', json_encode($metrics));
        Log::shouldHaveReceived('info')->with('WhatsApp listing status result', \Mockery::on(
            fn (array $entry) => $entry['target_count'] === 3 && $entry['status'] === 'accepted' && $entry['view_count'] === null
        ))->once();
    }

    public function test_full_audience_is_sent_as_one_status_and_provider_errors_stay_uncertain(): void
    {
        config(['whatsapp.url' => 'http://127.0.0.1', 'whatsapp.instance' => 'test', 'whatsapp.key' => 'fake']);
        $this->mock(ListingSocialPreview::class)->shouldReceive('image')->twice()->andReturn(['url' => 'https://zydemlak.com/share.jpg']);
        $jids = array_map(fn (int $number) => $number.'@s.whatsapp.net', range(1000, 3599));
        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1/' => Http::response(['version' => '2.3.7']),
            '*/instance/fetchInstances*' => Http::response([['name' => 'test', 'ownerJid' => '100@s.whatsapp.net']]),
            '*/chat/fetchPrivacySettings/test' => Http::response(['status' => 'all']),
            '*/chat/findContacts/test' => Http::response(array_map(fn (string $jid) => ['remoteJid' => $jid, 'isSaved' => true], $jids)),
            '*/message/sendStatus/test' => Http::sequence()->push([
                'key' => ['remoteJid' => 'status@broadcast', 'id' => 'first-id'], 'status' => 'PENDING',
            ], 201)->push([
                'key' => ['remoteJid' => 'status@broadcast', 'id' => 'second-id'], 'status' => 'ERROR',
            ], 201),
        ]);

        $poster = app(WhatsappStatusPoster::class);
        $first = $this->listing();
        $this->assertTrue($poster->post($first, null, true));
        $this->assertFalse($poster->post($this->listing('ikinci-ilan'), null, true));
        $this->travel(1)->days();
        $this->assertFalse($poster->post($first, null, true));

        $requests = Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/message/sendStatus/test'));
        $withOwner = ['100@s.whatsapp.net', ...$jids];
        $this->assertSame([$withOwner, $withOwner], $requests->map(fn (array $pair) => $pair[0]['statusJidList'])->values()->all());
        $shares = WhatsappStatusShare::orderBy('id')->get();
        $this->assertSame(['accepted', 'uncertain'], $shares->pluck('status')->all());
        $this->assertSame([null, 'provider_message_error'], $shares->pluck('error_code')->all());
        foreach ($shares as $share) {
            $this->assertNull($share->shared_at);
            $this->assertNull($share->metrics()['delivery_count']);
            $this->assertSame(1, $share->metrics()['target_group_count']);
            $this->assertSame(1, $share->metrics()['target_groups'][$share->targetDigest('3599@s.whatsapp.net')]);
        }

        $this->artisan('whatsapp:status', ['--audit-share' => $shares->first()->id])
            ->expectsQuestion('WhatsApp adresini girin (ülke kodlu numara, telefon JID veya LID)', '+3599')
            ->expectsOutput('{"share_id":'.$shares->first()->id.',"targeted":true,"group":1}')
            ->assertSuccessful();
    }

    public function test_listing_is_shared_again_after_every_listing_was_shared(): void
    {
        config(['whatsapp.url' => 'http://127.0.0.1', 'whatsapp.instance' => 'test', 'whatsapp.key' => 'fake']);
        WhatsappStatusPoster::saveSettings(['enabled' => true]);
        $this->mock(ListingSocialPreview::class)->shouldReceive('image')->once()->andReturn(['url' => 'https://zydemlak.com/share.jpg']);
        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1/' => Http::response(['version' => '2.3.7']),
            '*/instance/fetchInstances*' => Http::response([['name' => 'test', 'ownerJid' => '100@s.whatsapp.net']]),
            '*/chat/fetchPrivacySettings/test' => Http::response(['status' => 'all']),
            '*/chat/findContacts/test' => Http::response([['remoteJid' => '101@s.whatsapp.net', 'isSaved' => true]]),
            '*/message/sendStatus/test' => Http::response(['key' => ['remoteJid' => 'status@broadcast', 'id' => 'again-id']], 201),
        ]);
        $listing = $this->listing();
        WhatsappStatusShare::create([
            'listing_id' => $listing->id, 'shared_on' => now('Europe/Istanbul')->subDays(5)->toDateString(),
            'status' => 'accepted', 'shared_at' => now()->subDays(5),
        ]);
        $poster = app(WhatsappStatusPoster::class);

        $this->assertTrue($poster->post($listing, '19:00', false));
        $share = WhatsappStatusShare::sole();
        $this->assertSame('accepted', $share->status);
        $this->assertSame(now('Europe/Istanbul')->toDateString(), $share->shared_on->toDateString());
        $this->assertNull($share->shared_at);
        $this->assertFalse($poster->post($listing, '19:00', false));
    }

    public function test_uncertain_transport_failure_keeps_the_audience_and_prevents_a_duplicate_status(): void
    {
        config(['whatsapp.url' => 'http://127.0.0.1', 'whatsapp.instance' => 'test', 'whatsapp.key' => 'fake']);
        $this->mock(ListingSocialPreview::class)->shouldReceive('image')->once()->andReturn(['url' => 'https://zydemlak.com/share.jpg']);
        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1/' => Http::response(['version' => '2.3.7']),
            '*/instance/fetchInstances*' => Http::response([['name' => 'test', 'ownerJid' => '100@s.whatsapp.net']]),
            '*/chat/fetchPrivacySettings/test' => Http::response(['status' => 'all']),
            '*/chat/findContacts/test' => Http::response([['remoteJid' => '101@s.whatsapp.net', 'isSaved' => true]]),
            '*/message/sendStatus/test' => Http::failedConnection(),
        ]);

        $listing = $this->listing();
        $poster = app(WhatsappStatusPoster::class);
        $this->assertFalse($poster->post($listing, null, true));
        $this->travel(1)->days();
        $this->assertFalse($poster->post($listing, null, true));

        $share = WhatsappStatusShare::sole();
        $this->assertSame('uncertain', $share->status);
        $this->assertSame('send_connection_error', $share->error_code);
        $this->assertNull($share->shared_at);
        $this->assertSame(1, $share->metrics()['target_count']);
        $this->assertNull($share->metrics()['delivery_count']);
    }

    public function test_audience_audit_counts_more_than_2538_candidates_without_sending(): void
    {
        config(['whatsapp.url' => 'http://127.0.0.1', 'whatsapp.instance' => 'test', 'whatsapp.key' => 'fake']);
        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1/' => Http::response(['version' => '2.3.7']),
            '*/instance/fetchInstances*' => Http::response([['name' => 'test', 'ownerJid' => '100@s.whatsapp.net']]),
            '*/chat/fetchPrivacySettings/test' => Http::response(['status' => 'all']),
            '*/chat/findContacts/test' => Http::response(array_map(
                fn (int $n) => ['remoteJid' => $n.'@s.whatsapp.net', 'isSaved' => true],
                range(1000, 3599),
            )),
        ]);

        $this->artisan('whatsapp:status', ['--audit' => true])
            ->expectsOutput('{"contact_count":2600,"valid_count":2600,"unconfirmed_contact_count":0,"privacy_verified":true,"candidate_count":2600}')
            ->assertSuccessful();
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/message/sendStatus/'));
    }

    public function test_restricted_status_privacy_prevents_listing_send(): void
    {
        config(['whatsapp.url' => 'http://127.0.0.1', 'whatsapp.instance' => 'test', 'whatsapp.key' => 'fake']);
        $this->mock(ListingSocialPreview::class)->shouldReceive('image')->once()->andReturn(['url' => 'https://zydemlak.com/share.jpg']);
        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1/' => Http::response(['version' => '2.3.7']),
            '*/instance/fetchInstances*' => Http::response([['name' => 'test', 'ownerJid' => '100@s.whatsapp.net']]),
            '*/chat/findContacts/test' => Http::response([['remoteJid' => '101@s.whatsapp.net', 'isSaved' => true]]),
            '*/chat/fetchPrivacySettings/test' => Http::response(['status' => 'contact_blacklist']),
        ]);

        $this->assertFalse(app(WhatsappStatusPoster::class)->post($this->listing(), null, true));
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/message/sendStatus/'));
        $this->assertSame('status_privacy_not_verified', WhatsappStatusShare::sole()->error_code);
    }

    public function test_supervisor_can_save_listing_schedule(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]));
        WhatsappStatusShare::create([
            'listing_id' => $this->listing()->id,
            'status' => 'accepted',
            'is_test' => true,
            'created_at' => '2026-12-13 18:15:00',
        ]);

        Livewire::test(WhatsappStatusSharing::class)
            ->assertDontSee('Durumu görecek en fazla kişi')
            ->assertSee('13.12.2026 21:15')
            ->set('data.slots', '10:00,20:00')
            ->call('save')
            ->assertHasNoErrors();

        $settings = WhatsappStatusPoster::settings();
        $this->assertSame(['10:00', '20:00'], $settings['slots']);
        $this->assertFalse($settings['enabled']);
    }

    private function listing(string $slug = 'durum-denemesi'): Listing
    {
        return Listing::withoutEvents(fn () => Listing::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Durum denemesi',
            'slug' => $slug,
            'price' => 1000000,
            'type' => 'Satılık',
            'category' => 'Arsa',
            'square_meters' => 500,
            'city_id' => '80',
            'district_id' => 'Sumbas',
        ]));
    }
}
