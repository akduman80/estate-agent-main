<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Portal\Resources\ListingResource\Pages\ListListings;
use App\Models\AgentConsultant;
use App\Models\Listing;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithListingLifecycle;
use Tests\TestCase;

class ListingLifecycleRenewalTest extends TestCase
{
    use InteractsWithListingLifecycle;
    use RefreshDatabase;

    public function test_owner_renews_expired_listing_for_thirty_days_and_preserves_original_publication(): void
    {
        $listing = $this->listing();
        $published = $listing->published_at->toIso8601String();
        $this->artisan('listings:initialize-lifecycle')->assertSuccessful();
        $this->travel(30)->days();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        $this->travel(5)->days();
        $this->actingAs($listing->user)->postJson(route('listings.renew', $listing))->assertOk()->assertJsonPath('renew_count', 1);
        $listing->refresh();
        $this->assertTrue($listing->expires_at->equalTo(now()->addDays(30)));
        $this->assertNull($listing->expired_at);
        $this->assertTrue($listing->is_active);
        $this->assertSame($published, $listing->published_at->toIso8601String());
        $this->assertTrue(Listing::published()->whereKey($listing->id)->exists());
        $this->travel(5)->days();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        $this->assertModelExists($listing);
    }

    public function test_early_renewal_starts_from_today_and_cannot_renew_others_or_drafts(): void
    {
        $listing = $this->listing();
        $this->artisan('listings:initialize-lifecycle')->assertSuccessful();
        $this->travel(10)->days();
        $this->actingAs($this->owner())->postJson(route('listings.renew', $listing))->assertForbidden();
        $this->actingAs($listing->user)->postJson(route('listings.renew', $listing))->assertOk();
        $this->assertTrue($listing->fresh()->expires_at->equalTo(now()->addDays(30)));
        $draft = $this->listing($listing->user, ['publication_status' => 'draft', 'is_active' => false, 'published_at' => null]);
        $this->postJson(route('listings.renew', $draft))->assertUnprocessable();
    }

    public function test_expired_eids_authority_is_not_bypassed(): void
    {
        $owner = $this->owner();
        $owner->forceFill(['eids_user_code' => '11111111-1111-4111-8111-111111111111', 'eids_identity_verified_at' => now()])->saveQuietly();
        $listing = $this->listing($owner, ['eids_exempt' => false, 'eids_status' => 'verified']);
        $listing->eidsVerification()->create(['user_id' => $owner->id, 'verified_at' => now(), 'expires_at' => now()->subSecond()]);
        $this->artisan('listings:initialize-lifecycle')->assertSuccessful();
        $this->actingAs($owner)->postJson(route('listings.renew', $listing))->assertUnprocessable();
        $this->assertSame(0, $listing->fresh()->renew_count);
    }

    public function test_only_active_assigned_consultant_can_renew(): void
    {
        $owner = $this->owner();
        $consultant = $this->owner();
        $consultant->forceFill(['role' => UserRole::CONSULTANT])->saveQuietly();
        $listing = $this->listing($owner, ['created_by_id' => $consultant->id]);
        AgentConsultant::create(['agent_id' => $owner->id, 'consultant_id' => $consultant->id, 'status' => 'active']);
        $this->artisan('listings:initialize-lifecycle')->assertSuccessful();
        $this->actingAs($consultant)->postJson(route('listings.renew', $listing))->assertOk();
        DB::table('agent_consultants')->update(['status' => 'inactive']);
        $this->postJson(route('listings.renew', $listing))->assertForbidden();
    }

    public function test_renewal_after_grace_is_rejected_and_unauthenticated_access_is_rejected(): void
    {
        $listing = $this->listing();
        $this->postJson(route('listings.renew', $listing))->assertUnauthorized();
        $this->artisan('listings:initialize-lifecycle')->assertSuccessful();
        $this->travel(30)->days();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        $this->travel(10)->days();
        $this->actingAs($listing->user)->postJson(route('listings.renew', $listing))->assertUnprocessable();
    }

    public function test_session_endpoint_requires_csrf_outside_tests(): void
    {
        $listing = $this->listing();
        $this->artisan('listings:initialize-lifecycle')->assertSuccessful();
        $this->app->instance('env', 'production');
        $this->actingAs($listing->user)->postJson(route('listings.renew', $listing))->assertStatus(419);
        $this->assertSame(0, $listing->fresh()->renew_count);
    }

    public function test_panel_exposes_renewal_remaining_time_and_expired_warning(): void
    {
        $owner = $this->owner();
        $listing = $this->listing($owner);
        $this->artisan('listings:initialize-lifecycle')->assertSuccessful();
        Filament::setCurrentPanel(Filament::getPanel('portal'));
        Livewire::actingAs($owner)->test(ListListings::class)
            ->assertTableActionVisible('renew', $listing)->assertSee('Kalan süre: 30 gün');
        $this->travel(30)->days();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        Livewire::actingAs($owner)->test(ListListings::class)
            ->assertTableActionVisible('renew', $listing)->assertSee('10 gün içinde yenilenmezse silinecek')
            ->callTableAction('renew', $listing);
        $this->assertSame(1, $listing->fresh()->renew_count);
    }
}
