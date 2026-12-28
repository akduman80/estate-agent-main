<?php

namespace Tests\Concerns;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Models\Listing;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Notification;

trait InteractsWithListingLifecycle
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('listings.exempt_owner_ids', []);
        config()->set('listings.exempt_office_ids', []);
        Notification::fake();
        // Site maili açık sayılır; gerçek bağlantı kurulmaz.
        config()->set('mail.default', 'smtp');
        config()->set('mail.mailers.smtp', ['transport' => 'array']);
        config()->set('logging.channels.mail_events.path', storage_path('framework/testing/mail-'.getmypid().'-'.bin2hex(random_bytes(4)).'.log'));
        $this->travelTo(now()->startOfSecond());
        Setting::updateOrCreate(['key' => 'eids_exempt_listing_types'], ['value' => ['Tapusuz']]);
    }

    /** Verilen gün kadar ilerler ve her durakta gece görevini çalıştırır. */
    protected function runLifecycleAfter(int ...$days): void
    {
        foreach ($days as $day) {
            $this->travel($day)->days();
            $this->artisan('listings:lifecycle')->assertSuccessful();
        }
    }

    protected function owner(): User
    {
        return User::factory()->create(['role' => UserRole::INDIVIDUAL, 'account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now()]);
    }

    protected function listing(?User $owner = null, array $attributes = []): Listing
    {
        $owner ??= $this->owner();

        return Listing::withoutEvents(function () use ($owner, $attributes): Listing {
            $listing = new Listing;
            $listing->forceFill(array_merge([
                'user_id' => $owner->id, 'title' => 'Süre test ilanı', 'slug' => 'sure-'.bin2hex(random_bytes(6)),
                'price' => 1000000, 'type' => 'Tapusuz', 'category' => 'Arsa', 'source_type' => 'owner',
                'city_id' => '80', 'district_id' => 'Merkez', 'eids_exempt' => true,
                'publication_status' => 'approved', 'is_active' => true, 'published_at' => now()->subYear(),
            ], $attributes))->save();

            return $listing;
        });
    }
}
