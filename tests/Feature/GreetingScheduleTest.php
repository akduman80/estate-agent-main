<?php

namespace Tests\Feature;

use App\Services\Greetings\GreetingPublisher;
use App\Services\Greetings\GreetingVideoRenderer;
use App\Services\Greetings\SpecialDays;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GreetingScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_friday_greeting_is_scheduled_for_thursday_evening_with_friday_date(): void
    {
        $days = app(SpecialDays::class);

        $thursday = collect($days->on(CarbonImmutable::parse('2026-12-17', 'Europe/Istanbul')))->firstWhere('type', 'cuma');
        $this->assertSame('2026-12-18', $thursday['date']);
        $this->assertSame('18:00', $thursday['time']);
        $this->assertSame('Hayırlı Cumalar', $thursday['title']);
        $this->assertNull(collect($days->on(CarbonImmutable::parse('2026-12-18', 'Europe/Istanbul')))->firstWhere('type', 'cuma'));
    }

    public function test_thursday_run_shares_friday_still_image_once_to_all_saved_contacts(): void
    {
        config(['whatsapp.url' => 'http://127.0.0.1', 'whatsapp.instance' => 'test', 'whatsapp.key' => 'fake']);
        Storage::fake(config('news_video.disk', 'public'));
        GreetingPublisher::saveSettings(['greetings_enabled' => true, 'greetings_whatsapp' => true]);
        $renderer = $this->mock(GreetingVideoRenderer::class);
        $renderer->shouldReceive('render')->once()->andReturnUsing(fn (array $day, string $path) => file_put_contents($path, 'video'));
        $renderer->shouldReceive('still')->once()->andReturnUsing(fn (string $video, string $path) => file_put_contents($path, 'jpeg'));
        $jids = array_map(fn (int $number) => $number.'@s.whatsapp.net', range(1000, 1499));
        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1/' => Http::response(['version' => '2.3.7']),
            '*/instance/connectionState/test' => Http::response(['instance' => ['state' => 'open']]),
            '*/instance/fetchInstances*' => Http::response([['name' => 'test', 'ownerJid' => '100@s.whatsapp.net']]),
            '*/chat/fetchPrivacySettings/test' => Http::response(['status' => 'all']),
            '*/chat/findContacts/test' => Http::response(array_map(fn (string $jid) => ['remoteJid' => $jid, 'isSaved' => true], $jids)),
            '*/message/sendStatus/test' => Http::response(['key' => ['remoteJid' => 'status@broadcast', 'id' => 'video-id']], 201),
        ]);
        $publisher = app(GreetingPublisher::class);

        $this->assertSame([], $publisher->runDue(CarbonImmutable::parse('2026-12-17 17:55', 'Europe/Istanbul')));
        $results = $publisher->runDue(CarbonImmutable::parse('2026-12-17 18:05', 'Europe/Istanbul'));
        $this->assertSame([], $publisher->runDue(CarbonImmutable::parse('2026-12-17 18:10', 'Europe/Istanbul')));

        $result = collect($results)->first();
        $this->assertSame('2026-12-18', $result['date']);
        $this->assertSame('paylaşıldı (500 kişi)', $result['whatsapp']);
        $requests = Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/message/sendStatus/test'));
        $this->assertCount(1, $requests);
        $payload = $requests->first()[0];
        $this->assertSame('image', $payload['type']);
        $this->assertSame($result['image'], $payload['content']);
        $this->assertStringEndsWith('.jpg', $result['image']);
        $this->assertStringEndsWith('.mp4', $result['video']);
        $this->assertFalse($payload['allContacts']);
        $this->assertSame(['100@s.whatsapp.net', ...$jids], $payload['statusJidList']);
    }
}
