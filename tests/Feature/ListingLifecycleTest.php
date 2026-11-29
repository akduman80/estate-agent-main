<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Listing;
use App\Models\Project;
use App\Notifications\ListingLifecycleNotification;
use App\Services\ListingLifecycleService;
use App\Services\ListingPublicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithListingLifecycle;
use Tests\TestCase;

class ListingLifecycleTest extends TestCase
{
    use InteractsWithListingLifecycle;
    use RefreshDatabase;

    public function test_initialization_grants_old_listings_thirty_days_and_does_not_repeat(): void
    {
        $listing = $this->listing();
        $originalTimestamp = $listing->updated_at->toIso8601String();
        $this->artisan('listings:initialize-lifecycle --dry-run')->assertSuccessful();
        $this->assertNull($listing->fresh()->expires_at);
        $this->artisan('listings:initialize-lifecycle')->assertSuccessful();
        $expiry = now()->addDays(30);
        $this->assertTrue($listing->fresh()->expires_at->equalTo($expiry));
        $this->assertTrue($listing->fresh()->is_active);
        $this->assertSame($originalTimestamp, $listing->fresh()->updated_at->toIso8601String());
        $this->travel(3)->days();
        $this->artisan('listings:initialize-lifecycle')->assertSuccessful();
        $this->assertTrue($listing->fresh()->expires_at->equalTo($expiry));
        $this->assertDatabaseCount('listing_lifecycle_deletions', 0);
    }

    public function test_exempt_owner_and_office_never_expire_or_delete(): void
    {
        $owner = $this->owner();
        config()->set('listings.exempt_owner_ids', [$owner->id]);
        $listing = $this->listing($owner);
        $this->artisan('listings:initialize-lifecycle')->assertSuccessful();
        $this->assertNull($listing->fresh()->expires_at);
        $this->travel(100)->days();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        $this->assertTrue(Listing::published()->whereKey($listing->id)->exists());
        $this->assertDatabaseCount('listing_lifecycle_deletions', 0);
        Notification::assertNothingSent();
        // Misconfigured old dates must never cause an exempt owner to be deleted.
        $listing->forceFill(['expires_at' => now()->subDays(40), 'expired_at' => now()->subDays(20), 'publication_status' => 'expired'])->saveQuietly();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        $this->assertModelExists($listing);
        $this->assertTrue(app(ListingLifecycleService::class)->isExempt($listing));
        config()->set('listings.exempt_owner_ids', []);
        config()->set('listings.exempt_office_ids', [123]);
        $listing->business_profile_id = 123;
        $this->assertTrue(app(ListingLifecycleService::class)->isExempt($listing));
    }

    public function test_listing_disappears_at_expiry_even_before_the_daily_command(): void
    {
        $listing = $this->listing();
        $this->artisan('listings:initialize-lifecycle')->assertSuccessful();
        $this->assertTrue(Listing::published()->whereKey($listing->id)->exists());
        $this->travel(30)->days();
        $this->assertFalse(Listing::published()->whereKey($listing->id)->exists());
        $this->get(route('listings.show', $listing))->assertNotFound();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        $listing->refresh();
        $this->assertSame('expired', $listing->publication_status);
        $this->assertFalse($listing->is_active);
        $this->assertNotNull($listing->expired_at);
        $this->assertModelExists($listing);
    }

    public function test_approval_starts_a_period_without_changing_publication_service(): void
    {
        $this->artisan('listings:initialize-lifecycle')->assertSuccessful();
        $listing = $this->listing(null, ['publication_status' => 'pending_approval', 'is_active' => false, 'published_at' => null]);
        $admin = $this->owner();
        $admin->role = UserRole::SUPERVISOR;
        app(ListingPublicationService::class)->approve($listing, $admin);
        $this->assertTrue($listing->fresh()->expires_at->equalTo(now()->addDays(30)));
    }

    public function test_notifications_send_once_per_cycle_at_three_thresholds(): void
    {
        $listing = $this->listing();
        $this->artisan('listings:initialize-lifecycle')->assertSuccessful();
        $this->travel(27)->days();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        Notification::assertSentToTimes($listing->user, ListingLifecycleNotification::class, 1);
        $this->travel(3)->days();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        Notification::assertSentToTimes($listing->user, ListingLifecycleNotification::class, 2);
        $this->travel(9)->days();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        Notification::assertSentToTimes($listing->user, ListingLifecycleNotification::class, 3);
    }

    public function test_unrenewed_listing_files_and_children_are_deleted_with_audit(): void
    {
        Storage::fake('public');
        $listing = $this->listing();
        Storage::disk('public')->put('listings/images/test.jpg', 'image');
        Storage::disk('public')->put('listings/videos/test.mp4', 'video');
        $listing->images()->create(['image_path' => 'listings/images/test.jpg']);
        $listing->forceFill(['video_path' => 'listings/videos/test.mp4'])->saveQuietly();
        $this->artisan('listings:initialize-lifecycle')->assertSuccessful();
        $this->travel(30)->days();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        $this->travel(9)->days();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        $this->assertModelExists($listing);
        $this->travel(1)->days();
        $this->artisan('listings:lifecycle --dry-run')->expectsOutputToContain('DELETE #'.$listing->id)->assertSuccessful();
        $this->assertModelExists($listing);
        Storage::disk('public')->assertExists('listings/images/test.jpg');
        $this->artisan('listings:lifecycle')->assertSuccessful();
        $this->assertModelMissing($listing);
        $this->assertDatabaseMissing('listing_images', ['listing_id' => $listing->id]);
        Storage::disk('public')->assertMissing('listings/images/test.jpg');
        Storage::disk('public')->assertMissing('listings/videos/test.mp4');
        $this->assertDatabaseHas('listing_lifecycle_deletions', ['listing_id' => $listing->id, 'owner_id' => $listing->user_id, 'title' => $listing->title]);
        $this->assertNotNull(DB::table('listing_lifecycle_deletions')->first()->files_cleaned_at);
        $this->artisan('listings:lifecycle')->assertSuccessful();
        $this->assertDatabaseCount('listing_lifecycle_deletions', 1);
    }

    public function test_dry_run_does_not_change_expired_listing_or_send_notifications(): void
    {
        $listing = $this->listing();
        $this->artisan('listings:initialize-lifecycle')->assertSuccessful();
        $this->travel(31)->days();
        $before = $listing->fresh()->getAttributes();
        $this->artisan('listings:lifecycle --dry-run')->expectsOutputToContain('EXPIRE #'.$listing->id)->assertSuccessful();
        $this->assertSame($before, $listing->fresh()->getAttributes());
        $this->assertDatabaseCount('listing_lifecycle_notices', 0);
        Notification::assertNothingSent();
    }

    public function test_projects_shared_files_and_eids_expired_listings_are_not_deleted(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('listings/images/shared.jpg', 'shared');
        $listing = $this->listing();
        $listing->images()->create(['image_path' => 'listings/images/shared.jpg']);
        $project = Project::create(['title' => 'Proje', 'developer_name' => 'Test', 'slug' => 'proje-sure-test', 'is_published' => true, 'cover_image' => 'listings/images/shared.jpg']);
        $snapshot = $project->fresh()->getAttributes();
        $eidsExpired = $this->listing(null, ['publication_status' => 'expired', 'is_active' => false]);
        $this->artisan('listings:initialize-lifecycle')->assertSuccessful();
        $this->travel(30)->days();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        $this->travel(10)->days();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        $this->assertModelMissing($listing);
        $this->assertModelExists($eidsExpired);
        $this->assertSame($snapshot, $project->fresh()->getAttributes());
        Storage::disk('public')->assertExists('listings/images/shared.jpg');
    }

    public function test_file_cleanup_retries_after_a_storage_failure_and_continues_other_listings(): void
    {
        Storage::fake('public');
        $listing = $this->listing();
        $other = $this->listing();
        $listing->images()->create(['image_path' => 'listings/images/retry.jpg']);
        Storage::disk('public')->put('listings/images/retry.jpg', 'image');
        $this->artisan('listings:initialize-lifecycle')->assertSuccessful();
        $this->travel(30)->days();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        $this->travel(10)->days();
        $disk = Storage::disk('public');
        $brokenDisk = \Mockery::mock($disk)->makePartial();
        $brokenDisk->shouldReceive('exists')->with('listings/images/retry.jpg')->once()->andThrow(new \RuntimeException('test storage failure'));
        Storage::set('public', $brokenDisk);
        $this->artisan('listings:lifecycle')->assertSuccessful();
        $this->assertModelMissing($listing);
        $this->assertModelMissing($other);
        $this->assertNull(DB::table('listing_lifecycle_deletions')->where('listing_id', $listing->id)->value('files_cleaned_at'));
        Storage::set('public', $disk);
        $this->artisan('listings:lifecycle')->assertSuccessful();
        $disk->assertMissing('listings/images/retry.jpg');
        $this->assertNotNull(DB::table('listing_lifecycle_deletions')->where('listing_id', $listing->id)->value('files_cleaned_at'));
    }
}
