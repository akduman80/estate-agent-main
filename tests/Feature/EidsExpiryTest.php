<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Filament\Pages\EidsExpiryDates;
use App\Mail\EidsExpiryMail;
use App\Models\Listing;
use App\Models\User;
use App\Models\WhatsappOutbox;
use App\Models\WhatsappSetting;
use App\Services\EidsExpiryService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class EidsExpiryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $owner;

    private mixed $answer;

    protected function setUp(): void
    {
        parent::setUp();
        // 28 Aralık 2026 12:00 Türkiye
        $this->travelTo(Carbon::parse('2026-12-28 12:00', 'Europe/Istanbul')->utc());
        config()->set('services.eids', array_merge((array) config('services.eids'), [
            'company_code' => '11111111-1111-1111-1111-111111111111', 'username' => 'u', 'password' => 'p',
            'user_code' => '22222222-2222-2222-2222-222222222222', 'tax_no' => '0230192423',
            'base_url' => 'https://ws.gtb.gov.tr:8443', 'verify_path' => '/EidsTasinmazAPI']));
        config()->set('mail.default', 'log');
        Http::preventStrayRequests();
        Http::fake(fn () => value($this->answer));
        Mail::fake();
        WhatsappSetting::query()->updateOrCreate(['id' => 1], ['enabled' => true, 'number' => '905303607769']);
        $this->admin = $this->user(UserRole::SUPERVISOR, ['is_admin' => true]);
        $this->owner = $this->user(UserRole::INDIVIDUAL);
        $this->answer = $this->valid('2027-01-01T00:00:00');
    }

    private function user(UserRole $role, array $extra = []): User
    {
        $user = User::factory()->create(['role' => $role, 'account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
        $user->forceFill(['eids_user_code' => '22222222-2222-2222-2222-222222222222', ...$extra])->saveQuietly();

        return $user->refresh();
    }

    private function valid(string $date): \Closure
    {
        return fn () => Http::response(['data' => ['il' => 'Osmaniye', 'ilanSuresi' => $date], 'statusCode' => 200, 'errors' => null]);
    }

    private function rejected(): \Closure
    {
        return fn () => Http::response(['statusCode' => 400, 'errors' => ['Yetkilendirme bilgisi bulunamadı.', 'ERR-004']], 400);
    }

    private function listing(string $endsAtTr, array $attributes = [], ?User $owner = null): Listing
    {
        $listing = Listing::withoutEvents(function () use ($attributes, $owner): Listing {
            $listing = new Listing;
            $listing->forceFill(array_merge(['user_id' => ($owner ?? $this->owner)->id, 'title' => 'EİDS süre ilanı', 'slug' => 'eids-'.bin2hex(random_bytes(6)),
                'price' => 1000000, 'type' => 'Satılık', 'category' => 'Arsa', 'source_type' => 'owner', 'city_id' => '80', 'district_id' => 'Merkez',
                'eids_document_no' => '94536593', 'eids_status' => 'verified', 'eids_exempt' => false, 'publication_status' => 'approved',
                'is_active' => true, 'published_at' => now()->subMonth()], $attributes))->save();

            return $listing;
        });
        $listing->eidsVerification()->create(['user_id' => $listing->user_id, 'verified_at' => now()->subMonth(),
            'response' => ['data' => ['ilanSuresi' => $endsAtTr]], 'expires_at' => Carbon::parse($endsAtTr, 'Europe/Istanbul')->utc()]);

        return $listing->refresh();
    }

    private function run_(): array
    {
        return app(EidsExpiryService::class)->run();
    }

    public function test_expired_listing_is_closed_but_not_deleted_even_when_no_warning_was_sent(): void
    {
        $this->answer = $this->rejected();
        $listing = $this->listing('2026-12-28T00:00:00');

        $this->assertSame([$listing->id], $this->run_()['closed']);

        $listing->refresh();
        $this->assertSame('eids_expired', $listing->publication_status);
        $this->assertFalse($listing->is_active);
        $this->assertNull($listing->expired_at);
        $this->assertSame('verified', $listing->eids_status);
        $this->assertFalse(Listing::published()->whereKey($listing->id)->exists());

        DB::table('listing_lifecycle_state')->updateOrInsert(['id' => 1], ['activated_at' => now()->subYear()]);
        $this->travel(60)->days();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        $this->assertDatabaseHas('listings', ['id' => $listing->id, 'publication_status' => 'eids_expired']);
    }

    public function test_extended_authorization_keeps_the_listing_online(): void
    {
        $this->answer = $this->valid('2027-03-15T00:00:00');
        $listing = $this->listing('2026-12-28T00:00:00');

        $this->assertSame([$listing->id], $this->run_()['extended']);

        $listing->refresh();
        $this->assertSame('approved', $listing->publication_status);
        $this->assertTrue($listing->is_active);
        $this->assertSame('15.03.2027 00:00', EidsExpiryService::format($listing->eidsVerification->expires_at));
        $this->assertDatabaseCount('eids_expiry_notices', 0);
    }

    public function test_unreachable_eids_uses_the_stored_date_and_tells_the_admin(): void
    {
        $this->answer = fn () => Http::failedConnection();
        $due = $this->listing('2026-12-28T00:00:00');
        $later = $this->listing('2027-01-01T00:00:00');

        $this->run_();

        $this->assertSame('eids_expired', $due->refresh()->publication_status);
        $this->assertSame('approved', $later->refresh()->publication_status);
        $this->assertSame('verified', $later->eids_status);
        $this->assertTrue($later->is_active);
        $this->assertStringContainsString('EİDS cevap vermedi', WhatsappOutbox::sole()->payload['text']);
        $this->assertStringContainsString('EİDS cevap vermedi', $this->admin->notifications()->get()->pluck('data')->toJson(JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('EİDS cevap vermedi', $this->owner->notifications()->get()->pluck('data')->toJson(JSON_UNESCAPED_UNICODE));
    }

    public function test_server_errors_are_not_treated_as_a_rejection(): void
    {
        $this->answer = fn () => Http::response('bakım', 503);
        $listing = $this->listing('2027-01-01T00:00:00');

        $this->assertSame('unavailable', app(EidsExpiryService::class)->refresh($listing)['state']);
        $this->assertTrue($listing->refresh()->is_active);
    }

    public function test_warnings_go_once_at_seven_three_and_one_days(): void
    {
        $listing = $this->listing('2027-01-04T00:00:00');
        $this->answer = $this->valid('2027-01-04T00:00:00');
        $kinds = fn () => DB::table('eids_expiry_notices')->where('channel', 'panel')->where('recipient', 'user:'.$this->owner->id)->orderBy('id')->pluck('kind')->all();

        $this->run_();
        $this->run_();
        $this->assertSame(['d7'], $kinds());
        $this->travelTo(Carbon::parse('2027-01-01 12:00', 'Europe/Istanbul')->utc());
        $this->run_();
        $this->run_();
        $this->assertSame(['d7', 'd3'], $kinds());
        $this->travelTo(Carbon::parse('2027-01-03 12:00', 'Europe/Istanbul')->utc());
        $this->run_();
        $this->assertSame(['d7', 'd3', 'd1'], $kinds());
        $this->travelTo(Carbon::parse('2027-01-04 00:01', 'Europe/Istanbul')->utc());
        $this->run_();
        $this->run_();
        $this->assertSame(['d7', 'd3', 'd1', 'expired'], $kinds());
        $this->assertSame(4, WhatsappOutbox::count());
        $this->assertSame(4, $this->owner->notifications()->count());
        $this->assertSame(4, $this->admin->notifications()->count());
        $this->assertSame('eids_expired', $listing->refresh()->publication_status);
    }

    public function test_no_warning_at_night(): void
    {
        $this->listing('2027-01-01T00:00:00');
        $this->travelTo(Carbon::parse('2026-12-28 23:00', 'Europe/Istanbul')->utc());
        $this->run_();
        $this->assertDatabaseCount('eids_expiry_notices', 0);
    }

    public function test_whatsapp_goes_only_to_the_admin_in_one_message_inside_the_window(): void
    {
        $this->answer = $this->rejected();
        $this->owner->forceFill(['phone' => '05321112233'])->saveQuietly();
        $this->travelTo(Carbon::parse('2026-12-28 00:05', 'Europe/Istanbul')->utc());
        $a = $this->listing('2026-12-28T00:00:00');
        $b = $this->listing('2026-12-28T00:00:00');

        $this->run_();

        $row = WhatsappOutbox::sole();
        $this->assertSame('905303607769', $row->recipient);
        $this->assertStringContainsString("#{$a->id}", $row->payload['text']);
        $this->assertStringContainsString("#{$b->id}", $row->payload['text']);
        $this->assertSame('09:30', $row->available_at->timezone('Europe/Istanbul')->format('H:i'));
    }

    public function test_worker_sends_eids_messages_only_in_the_window_and_spaced(): void
    {
        config()->set('whatsapp.url', 'http://127.0.0.1:8086');
        config()->set('whatsapp.key', 'k');
        $this->answer = fn () => Http::response(['instance' => ['state' => 'open'], 'key' => ['id' => 'x']]);
        foreach (['eids_expiry', 'eids_expiry', 'listing'] as $i => $type) {
            WhatsappOutbox::create(['event_type' => $type, 'event_id' => "e$i", 'recipient' => '905303607769', 'payload' => ['text' => 'x'], 'available_at' => now()->subDay()]);
        }
        $status = fn (string $type) => WhatsappOutbox::where('event_type', $type)->orderBy('id')->pluck('status')->all();

        $this->travelTo(Carbon::parse('2026-12-28 21:00', 'Europe/Istanbul')->utc());
        $this->artisan('whatsapp:work');
        $this->assertSame(['pending', 'pending'], $status('eids_expiry'));
        $this->assertSame(['accepted'], $status('listing'));

        $this->travelTo(Carbon::parse('2026-12-29 10:00', 'Europe/Istanbul')->utc());
        $this->artisan('whatsapp:work');
        $this->assertSame(['accepted', 'pending'], $status('eids_expiry'));
        $this->travel(3)->minutes();
        $this->artisan('whatsapp:work');
        $this->assertSame(['accepted', 'accepted'], $status('eids_expiry'));
    }

    public function test_mail_is_skipped_while_disabled_and_sent_once_when_enabled(): void
    {
        $this->listing('2027-01-01T00:00:00');
        $this->run_();
        Mail::assertNothingOutgoing();
        config()->set('mail.default', 'smtp');
        $this->run_();
        $this->run_();
        Mail::assertQueued(EidsExpiryMail::class, 2);
        $this->assertSame(1, WhatsappOutbox::count());
    }

    public function test_admin_owned_listing_notifies_the_admin_only_once(): void
    {
        $this->listing('2027-01-01T00:00:00', [], $this->admin);
        $this->run_();
        $this->assertSame(1, $this->admin->notifications()->count());
    }

    public function test_early_rejection_warns_the_admin_but_keeps_the_listing(): void
    {
        $this->answer = $this->rejected();
        $listing = $this->listing('2027-01-01T00:00:00');
        $this->run_();
        $this->assertSame('approved', $listing->refresh()->publication_status);
        $this->assertDatabaseHas('eids_expiry_notices', ['listing_id' => $listing->id, 'kind' => 'revoked', 'recipient' => 'user:'.$this->admin->id]);
        $this->assertDatabaseMissing('eids_expiry_notices', ['kind' => 'revoked', 'recipient' => 'user:'.$this->owner->id]);
    }

    public function test_exempt_and_unpublished_listings_are_left_alone(): void
    {
        $exempt = $this->listing('2026-12-20T00:00:00', ['eids_exempt' => true]);
        $draft = $this->listing('2026-12-20T00:00:00', ['publication_status' => 'draft', 'is_active' => false]);
        $this->run_();
        $this->assertSame('approved', $exempt->refresh()->publication_status);
        $this->assertSame('draft', $draft->refresh()->publication_status);
        Http::assertNothingSent();
    }

    public function test_republish_needs_a_renewed_authorization_and_keeps_the_site_term(): void
    {
        DB::table('listing_lifecycle_state')->updateOrInsert(['id' => 1], ['activated_at' => now()->subYear()]);
        $siteEnd = now()->addDays(5)->startOfSecond();
        $listing = $this->listing('2026-12-25T00:00:00', ['publication_status' => 'eids_expired', 'is_active' => false, 'expires_at' => $siteEnd]);
        $service = app(EidsExpiryService::class);

        foreach ([$this->rejected(), $this->valid('2026-12-25T00:00:00'), fn () => Http::failedConnection()] as $answer) {
            $this->answer = $answer;
            try {
                $service->republish($listing, $this->owner);
                $this->fail('Yetkisiz ilan yayınlandı');
            } catch (ValidationException) {
                $this->assertSame('eids_expired', $listing->refresh()->publication_status);
            }
        }

        $this->assertFalse($service->canRepublish($listing, $this->user(UserRole::INDIVIDUAL)));
        $this->answer = $this->valid('2027-03-01T00:00:00');
        $service->republish($listing, $this->owner);
        $this->assertSame('approved', $listing->refresh()->publication_status);
        $this->assertTrue(Listing::published()->whereKey($listing->id)->exists());
        $this->assertTrue($listing->expires_at->equalTo($siteEnd));
    }

    public function test_backfill_reads_the_stored_answer_and_moves_old_status(): void
    {
        $active = $this->listing('2027-01-16T00:00:00');
        $old = $this->listing('2026-12-25T00:00:00', ['publication_status' => 'expired', 'is_active' => false]);
        $site = $this->listing('2026-12-25T00:00:00', ['publication_status' => 'expired', 'is_active' => false, 'expired_at' => now()]);
        DB::table('listing_eids_verifications')->update(['expires_at' => null]);

        $this->artisan('eids:expiry --backfill')->assertSuccessful();

        $this->assertSame('16.01.2027 00:00', EidsExpiryService::format($active->refresh()->eidsVerification->expires_at));
        $this->assertTrue($active->is_active);
        $this->assertSame('eids_expired', $old->refresh()->publication_status);
        $this->assertSame('expired', $site->refresh()->publication_status);
        Http::assertNothingSent();
    }

    public function test_dry_run_changes_nothing(): void
    {
        $listing = $this->listing('2026-12-25T00:00:00');
        $this->artisan('eids:expiry --dry-run')->expectsOutputToContain("#{$listing->id}")->assertSuccessful();
        $this->assertTrue($listing->refresh()->is_active);
        Http::assertNothingSent();
    }

    public function test_verify_flow_stores_the_real_field_name(): void
    {
        $listing = $this->listing('2026-12-25T00:00:00');
        $this->assertTrue(app(\App\Services\EidsService::class)->verifyListing($listing));
        $this->assertSame('01.01.2027 00:00', EidsExpiryService::format($listing->refresh()->eidsVerification->expires_at));
    }

    public function test_admin_page_lists_by_end_date_and_is_supervisor_only(): void
    {
        $soon = $this->listing('2027-01-05T00:00:00');
        $past = $this->listing('2026-12-25T00:00:00', ['publication_status' => 'eids_expired', 'is_active' => false]);
        $far = $this->listing('2027-06-01T00:00:00');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->actingAs($this->admin);
        Livewire::test(EidsExpiryDates::class)
            ->assertCanSeeTableRecords([$past, $soon], inOrder: true)->assertCanNotSeeTableRecords([$far])
            ->filterTable('sure', 'dolan')->assertCanSeeTableRecords([$past])->assertCanNotSeeTableRecords([$soon, $far])
            ->filterTable('sure', 'yaklasan')->assertCanSeeTableRecords([$soon])->assertCanNotSeeTableRecords([$past, $far])
            ->filterTable('sure', null)->assertCanSeeTableRecords([$past, $soon, $far], inOrder: true);
        $this->actingAs($this->owner);
        $this->assertFalse(EidsExpiryDates::canAccess());
    }

    public function test_draft_with_an_old_authorization_is_asked_again_on_submit(): void
    {
        $this->owner->forceFill(['eids_identity_verified_at' => now()])->saveQuietly();
        $draft = $this->listing('2026-12-25T00:00:00', ['publication_status' => 'draft', 'is_active' => false, 'published_at' => null]);
        $service = app(\App\Services\ListingPublicationService::class);

        $this->answer = $this->rejected();
        try {
            $service->submit($draft->fresh(), $this->owner->fresh(), true);
            $this->fail('Yetkisiz taslak onaya gitti');
        } catch (ValidationException) {
            $this->assertSame('draft', $draft->refresh()->publication_status);
        }
        $this->answer = $this->valid('2027-03-01T00:00:00');
        $service->submit($draft->fresh(), $this->owner->fresh(), true);
        $this->assertSame('pending_approval', $draft->refresh()->publication_status);
    }

    public function test_the_old_hourly_job_is_replaced(): void
    {
        $events = collect(Schedule::events())->filter(fn ($e) => $e->description === 'expire-eids-listings');
        $this->assertCount(1, $events);
        $this->assertStringContainsString('eids:expiry', $events->first()->command);
    }
}
