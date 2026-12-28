<?php

namespace Tests\Feature;

use App\Enums\OtpPurpose;
use App\Enums\UserRole;
use App\Filament\Pages\MailStatus;
use App\Mail\AccountDecisionMail;
use App\Mail\ApprovalRequestedMail;
use App\Mail\EidsExpiryMail;
use App\Mail\OtpCodeMail;
use App\Mail\SecurityNoticeMail;
use App\Models\Listing;
use App\Models\User;
use App\Notifications\ConsultantMembershipMail;
use App\Notifications\ListingLifecycleNotification;
use App\Services\ListingLifecycleService;
use App\Services\MailEvents;
use Filament\Facades\Filament;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\Concerns\InteractsWithListingLifecycle;
use Tests\TestCase;

class SiteMailAndTermProtectionTest extends TestCase
{
    use InteractsWithListingLifecycle;
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = $this->owner();
        $admin->forceFill(['role' => UserRole::SUPERVISOR, 'is_admin' => true])->saveQuietly();

        return $admin;
    }

    /** Gerçek bildirim kanalı, sahte posta sunucusu. */
    private function mailServer(bool $works): void
    {
        Notification::swap(new ChannelManager($this->app));
        Mail::extend('deneme', fn () => new class($works) extends AbstractTransport
        {
            public function __construct(private bool $works)
            {
                parent::__construct();
            }

            protected function doSend(\Symfony\Component\Mailer\SentMessage $message): void
            {
                if (! $this->works) {
                    throw new TransportException('421 Service unavailable');
                }
            }

            public function __toString(): string
            {
                return 'deneme';
            }
        });
        config(['mail.mailers.smtp' => ['transport' => 'deneme']]);
        Mail::purge('smtp');
    }

    private function started(array $attributes = []): Listing
    {
        $listing = $this->listing(null, $attributes);
        $this->artisan('listings:initialize-lifecycle')->assertSuccessful();

        return $listing->fresh();
    }

    public function test_approval_address_and_background_mails_but_otp_stays_direct(): void
    {
        $this->assertSame('info@zydemlak.com', (require base_path('config/security.php'))['approval_email']);
        foreach ([ApprovalRequestedMail::class, AccountDecisionMail::class, SecurityNoticeMail::class, ConsultantMembershipMail::class] as $class) {
            $this->assertTrue(is_subclass_of($class, ShouldQueue::class), $class);
            $this->assertSame(5, (new \ReflectionClass($class))->getDefaultProperties()['tries']);
        }
        $this->assertFalse(is_subclass_of(OtpCodeMail::class, ShouldQueue::class));
    }

    public function test_mail_server_error_is_not_shown_to_the_user_but_recorded_and_reported(): void
    {
        $admin = $this->admin();
        $this->mailServer(false);
        Mail::to('info@zydemlak.com')->send(new ApprovalRequestedMail('ilan', $this->owner(), 7));

        $event = MailEvents::recent()->first();
        $this->assertSame(['failed', 'Onay talebi', 'info@zydemlak.com'], [$event['status'], $event['kind'], $event['to']]);
        $this->assertStringContainsString('421 Service unavailable', $event['error']);
        $this->assertSame(1, $admin->notifications()->count());
        // Aynı arıza bildirimi tekrarlanmaz, kayıt sürer.
        Mail::to('info@zydemlak.com')->send(new ApprovalRequestedMail('ilan', $this->owner(), 8));
        $this->assertSame(1, $admin->notifications()->count());
        $this->assertGreaterThanOrEqual(2, MailEvents::recent()->where('status', 'failed')->count());
    }

    public function test_unreachable_queue_does_not_break_the_user_action(): void
    {
        $this->admin();
        Queue::shouldReceive('connection')->andThrow(new \RuntimeException('Redis kapalı'));
        Mail::to('info@zydemlak.com')->send(new ApprovalRequestedMail('ilan', $this->owner(), 7));
        $this->assertStringContainsString('Kuyruğa alınamadı', MailEvents::recent()->first()['error']);
    }

    public function test_retry_plan_and_delivered_mail_record(): void
    {
        $this->mailServer(true);
        Mail::to('info@zydemlak.com')->send(new ApprovalRequestedMail('ilan', $this->owner(), 7));
        $this->assertSame('sent', MailEvents::recent()->first()['status']);

        Mail::to('a@example.com')->send(new OtpCodeMail($this->owner(), OtpPurpose::LOGIN, '123456'));
        $this->assertCount(1, MailEvents::recent());

        Queue::fake();
        Mail::purge('smtp');
        Mail::to('info@zydemlak.com')->send(new ApprovalRequestedMail('ilan', $this->owner(), 7));
        Queue::assertPushed(\Illuminate\Mail\SendQueuedMailable::class, fn ($job) => $job->tries === 5 && $job->backoff() === [60, 300, 900, 3600] && $job->mailable->queuedAt === now()->timestamp);
    }

    public function test_stale_mails_and_mails_queued_while_closed_never_go_out_later(): void
    {
        $this->mailServer(true);
        $mail = (new ApprovalRequestedMail('ilan', $this->owner(), 7))->to('info@zydemlak.com');
        $mail->queuedAt = now()->subHours(25)->timestamp;
        $this->assertNull($mail->send(app('mail.manager')));
        $this->assertStringContainsString('eski olduğu için', MailEvents::recent()->first()['error']);

        $notice = new ConsultantMembershipMail('x', 'Danışmanlık', ['satır']);
        $this->assertTrue($notice->shouldSend($this->owner(), 'mail'));
        $this->travel(25)->hours();
        $this->assertFalse($notice->shouldSend($this->owner(), 'mail'));

        // Ayar kapalıyken kuyruğa giren mail, ayar açılsa bile posta sunucusuna gitmez.
        Queue::fake();
        config(['mail.default' => 'log', 'mail.mailers.log' => ['transport' => 'array']]);
        Mail::to('info@zydemlak.com')->send(new ApprovalRequestedMail('ilan', $this->owner(), 7));
        $job = Queue::pushed(\Illuminate\Mail\SendQueuedMailable::class)->first();
        config(['mail.default' => 'smtp']);
        $job->handle(app('mail.manager'));
        $this->assertSame(['not_sent', 'Site mail ayarı kapalı'], [MailEvents::recent()->first()['status'], MailEvents::recent()->first()['error']]);
    }

    public function test_listing_stays_published_while_mail_is_closed_and_owner_gets_three_days_after_real_warning(): void
    {
        $admin = $this->admin();
        config(['mail.default' => 'log']);
        $listing = $this->started();
        $this->travel(27)->days();
        for ($i = 0; $i < 60; $i++) {
            $this->artisan('listings:lifecycle')->assertSuccessful();
            $this->assertTrue(Listing::published()->whereKey($listing->id)->exists());
            $this->travel(1)->days();
            $this->assertTrue(Listing::published()->whereKey($listing->id)->exists(), "gün {$i}");
        }
        $this->assertDatabaseCount('listing_lifecycle_notices', 0);
        Notification::assertNotSentTo($listing->user, ListingLifecycleNotification::class);
        Notification::assertSentTo($admin, \Filament\Notifications\DatabaseNotification::class);

        config(['mail.default' => 'smtp']);
        $this->artisan('listings:lifecycle')->assertSuccessful();
        Notification::assertSentToTimes($listing->user, ListingLifecycleNotification::class, 1);
        $this->assertTrue($listing->fresh()->expires_at->equalTo(now()->addDays(3)));
        $this->runLifecycleAfter(2);
        $this->assertSame('approved', $listing->fresh()->publication_status);
        $this->runLifecycleAfter(1);
        $this->assertSame('expired', $listing->fresh()->publication_status);
    }

    public function test_failed_warning_keeps_listing_and_shows_reason_in_panel(): void
    {
        $admin = $this->admin();
        $listing = $this->started();
        $this->mailServer(false);
        $this->travel(29)->days();
        $this->artisan('listings:lifecycle')->assertFailed();
        $this->travel(2)->days();
        $this->assertTrue(Listing::published()->whereKey($listing->id)->exists());
        $this->assertDatabaseCount('listing_lifecycle_notices', 0);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);
        Livewire::test(MailStatus::class)->assertSee('#'.$listing->id)->assertSee('421 Service unavailable')->assertSee('Yayında tutuluyor')->assertSee('info@zydemlak.com');
        $this->actingAs($listing->user);
        $this->assertFalse(MailStatus::canAccess());
    }

    public function test_owner_without_email_is_protected_with_reason(): void
    {
        $listing = $this->started();
        DB::table('users')->where('id', $listing->user_id)->update(['email' => '']);
        $this->runLifecycleAfter(31);
        $this->assertTrue(Listing::published()->whereKey($listing->id)->exists());
        $this->assertSame('İlan sahibinin e-posta adresi yok', MailEvents::recent()->first()['error']);
    }

    public function test_listing_is_not_deleted_until_both_later_warnings_really_went_out(): void
    {
        $listing = $this->started();
        $this->runLifecycleAfter(27);
        config(['mail.default' => 'log']);
        $this->runLifecycleAfter(3, 20, 20);
        $this->assertModelExists($listing);
        $this->assertSame('expired', $listing->fresh()->publication_status);
        $service = app(ListingLifecycleService::class);
        $this->assertTrue($service->canRenew($listing->fresh(), $listing->user));
        $this->assertSame(10, $service->graceDays($listing->fresh()));

        config(['mail.default' => 'smtp']);
        $this->runLifecycleAfter(1);
        config(['mail.default' => 'log']);
        $this->runLifecycleAfter(8, 5);
        $this->assertModelExists($listing);
        config(['mail.default' => 'smtp']);
        $this->runLifecycleAfter(1, 1);
        $this->assertModelExists($listing);
        $this->runLifecycleAfter(1);
        $this->assertModelMissing($listing);
    }

    public function test_warning_of_an_older_period_does_not_count_for_a_new_period(): void
    {
        $listing = $this->started();
        $this->runLifecycleAfter(27, 3);
        $this->travel(1)->days();
        $current = $listing->fresh();
        $current->forceFill(['publication_status' => 'approved', 'is_active' => true])->save();
        $this->assertSame(0, $current->fresh()->renew_count);
        config(['mail.default' => 'log']);
        $this->runLifecycleAfter(28, 5);
        $this->assertTrue(Listing::published()->whereKey($listing->id)->exists());
    }

    public function test_eids_end_still_removes_listing_even_when_no_warning_can_be_sent(): void
    {
        config(['mail.default' => 'log']);
        $listing = $this->started(['eids_exempt' => false, 'eids_status' => 'verified']);
        $listing->eidsVerification()->create(['user_id' => $listing->user_id, 'verified_at' => now(), 'expires_at' => now()->addDays(35)]);
        $this->runLifecycleAfter(29, 2);
        $this->assertTrue(Listing::published()->whereKey($listing->id)->exists());
        $this->travel(4)->days();
        $this->assertFalse(Listing::published()->whereKey($listing->id)->exists());
        $ended = $listing->fresh()->expires_at;
        $this->artisan('listings:lifecycle')->assertSuccessful();
        $this->assertTrue($listing->fresh()->expires_at->equalTo($ended));
        $this->travel(1)->minutes();
        $this->artisan('eids:expiry')->assertSuccessful();
        $this->assertSame('eids_expired', $listing->fresh()->publication_status);
        $this->runLifecycleAfter(60);
        $this->assertModelExists($listing);
    }

    public function test_eids_warning_mail_failure_is_recorded_without_changing_its_flow(): void
    {
        $this->admin();
        $this->mailServer(false);
        try {
            Mail::to('sahip@example.com')->queue(new EidsExpiryMail('Başlık', 'Metin', 'https://zydemlak.com'));
        } catch (\Throwable) {
        }
        $this->assertSame('EİDS süre uyarısı', MailEvents::recent()->first()['kind']);
    }
}
