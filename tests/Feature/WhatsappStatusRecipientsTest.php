<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\WhatsappStatusSharing;
use App\Models\Listing;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappStatusShare;
use App\Services\WhatsappStatusPoster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsappStatusRecipientsTest extends TestCase
{
    use RefreshDatabase;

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

        $this->assertTrue(app(WhatsappStatusPoster::class)->post($this->listing(), null, true));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/message/sendStatus/test')
            && $request['allContacts'] === false
            && $request['statusJidList'] === ['103@s.whatsapp.net', '102@s.whatsapp.net', '105@s.whatsapp.net']);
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

        foreach ([2, 1, 0] as $index => $offset) {
            $this->assertTrue(app(WhatsappStatusPoster::class)->post(
                $this->listing('durum-rotasyon-'.$index),
                '09:00',
                false,
            ));
            $this->assertSame($offset, Setting::get('wa_status_recipient_offset'));
        }

        $requests = Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/message/sendStatus/test'));
        $this->assertSame([
            ['101@s.whatsapp.net', '103@s.whatsapp.net'],
            ['105@s.whatsapp.net', '101@s.whatsapp.net'],
            ['103@s.whatsapp.net', '105@s.whatsapp.net'],
        ], $requests->map(fn (array $pair) => $pair[0]['statusJidList'])->values()->all());
    }

    public function test_status_is_never_sent_without_eligible_recipients(): void
    {
        config(['whatsapp.url' => 'http://127.0.0.1', 'whatsapp.instance' => 'test', 'whatsapp.key' => 'fake']);
        Http::preventStrayRequests();
        Http::fake([
            '*/instance/fetchInstances*' => Http::response([['name' => 'test', 'ownerJid' => '100@s.whatsapp.net']]),
            '*/chat/findChats/test' => Http::response([]),
            '*/chat/findContacts/test' => Http::response([['remoteJid' => '100@s.whatsapp.net']]),
        ]);

        $this->assertFalse(app(WhatsappStatusPoster::class)->post($this->listing(), null, true));
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/message/sendStatus/'));
        $this->assertSame('no_status_recipients', WhatsappStatusShare::sole()->error_code);
    }

    public function test_supervisor_can_save_the_recipient_limit_with_automation_disabled(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]));
        WhatsappStatusShare::create([
            'listing_id' => $this->listing()->id,
            'status' => 'accepted',
            'is_test' => true,
            'created_at' => '2026-12-13 18:15:00',
        ]);

        Livewire::test(WhatsappStatusSharing::class)
            ->assertSee('Durumu görecek en fazla kişi')
            ->assertSee('13.12.2026 21:15')
            ->assertSet('data.max_recipients', 300)
            ->set('data.max_recipients', 20)
            ->call('save')
            ->assertHasNoErrors();

        $settings = WhatsappStatusPoster::settings();
        $this->assertSame(20, $settings['max_recipients']);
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
