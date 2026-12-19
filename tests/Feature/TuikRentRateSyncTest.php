<?php

namespace Tests\Feature;

use App\Models\RentPeriodRate;
use App\Models\Setting;
use App\Services\TuikRentRateSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TuikRentRateSyncTest extends TestCase
{
    use RefreshDatabase;

    private function press(string $id, string $period, string $date, string $rate, ?string $lastId = null): array
    {
        return ['isError' => false, 'message' => 'ok', 'data' => [
            'id' => $id, 'title' => 'Tüketici Fiyat Endeksi', 'period' => $period, 'date' => $date,
            'content' => "<span><strong>Tüketici Fiyat Endeksi, {$period}</strong></span><br>TÜFE'deki (2025=100) değişim bir önceki aya göre %1,11 artış, bir önceki yılın aynı ayına göre %30,08 artış ve \r\n on iki aylık ortalamalara göre %{$rate} artış olarak gerçekleşti.",
            'lastPress' => $lastId ? ['title' => 'Tüketici Fiyat Endeksi', 'period' => 'x', 'url' => "/tr/press/{$lastId}"] : null,
        ]];
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_it_follows_latest_bulletin_and_creates_next_month_rate(): void
    {
        Carbon::setTestNow('2027-01-05 11:00:00');
        RentPeriodRate::query()->delete();
        RentPeriodRate::create(['period' => '2026-12-01', 'rate' => '31.13', 'source_url' => 'https://veriportali.tuik.gov.tr/tr/press/58299', 'published_on' => '2026-12-03']);

        Http::fake([
            'veriportali.tuik.gov.tr/api/tr/press/58299' => Http::response($this->press('58299', 'Kasım 2026', '2026-12-03T10:00:00', '31,13', '58300')),
            'veriportali.tuik.gov.tr/api/tr/press/58300' => Http::response($this->press('58300', 'Aralık 2026', '2027-01-05T10:00:00', '30,95')),
        ]);

        $result = app(TuikRentRateSync::class)->sync();

        $this->assertSame('created', $result['status']);
        $rate = RentPeriodRate::whereDate('period', '2027-01-01')->firstOrFail();
        $this->assertSame('30.95', (string) $rate->rate);
        $this->assertSame('2027-01-05', $rate->published_on->toDateString());
        $this->assertSame('https://veriportali.tuik.gov.tr/tr/press/58300', $rate->source_url);
        $this->assertEquals(30.95, Setting::get('rent_increase_rate'));
        $this->assertSame('Ocak 2027', Setting::get('rent_increase_period'));
        Http::assertSent(fn ($request) => $request->hasHeader('X-Requested-With', 'XMLHttpRequest'));

        $this->withoutVite()->get('/')->assertOk()->assertSee('30,95');
    }

    public function test_existing_manual_rate_is_never_overwritten(): void
    {
        Carbon::setTestNow('2026-12-19 11:00:00');
        RentPeriodRate::query()->delete();
        RentPeriodRate::create(['period' => '2026-12-01', 'rate' => '31.00', 'source_url' => 'https://veriportali.tuik.gov.tr/tr/press/58299', 'published_on' => '2026-12-03']);
        Http::fake(['veriportali.tuik.gov.tr/*' => Http::response($this->press('58299', 'Kasım 2026', '2026-12-03T10:00:00', '31,13'))]);

        $result = app(TuikRentRateSync::class)->sync();

        $this->assertSame('conflict', $result['status']);
        $this->assertSame('31.00', (string) RentPeriodRate::whereDate('period', '2026-12-01')->value('rate'));
    }

    public function test_failure_does_not_touch_saved_rates(): void
    {
        Carbon::setTestNow('2027-01-04 11:00:00');
        Http::fake(['veriportali.tuik.gov.tr/*' => Http::response('Sayfa bulunamadı', 404)]);
        $before = RentPeriodRate::count();

        $this->artisan('rent:sync-tuik')->assertFailed();

        $this->assertSame($before, RentPeriodRate::count());
    }

    public function test_command_skips_tuik_when_month_is_already_saved(): void
    {
        Carbon::setTestNow('2026-12-03 10:05:00');
        RentPeriodRate::query()->delete();
        RentPeriodRate::create(['period' => '2026-12-01', 'rate' => '31.13', 'source_url' => 'https://veriportali.tuik.gov.tr/tr/press/58299', 'published_on' => '2026-12-03']);
        Http::fake();

        $this->artisan('rent:sync-tuik')->assertSuccessful();

        Http::assertNothingSent();
    }
}
