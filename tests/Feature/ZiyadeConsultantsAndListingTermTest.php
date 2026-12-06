<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Filament\Portal\Resources\ConsultantResource;
use App\Filament\Portal\Resources\ListingResource;
use App\Filament\Portal\Resources\ListingResource\Pages\CreateListing;
use App\Filament\Portal\Resources\ListingResource\Pages\ListListings;
use App\Models\Listing;
use App\Models\User;
use App\Notifications\ListingLifecycleNotification;
use App\Services\AgentConsultantService;
use App\Services\ListingLifecycleService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithListingLifecycle;
use Tests\TestCase;

class ZiyadeConsultantsAndListingTermTest extends TestCase
{
    use InteractsWithListingLifecycle {
        setUp as lifecycleSetUp;
    }
    use RefreshDatabase;

    private User $ziyade;

    private User $secondSupervisor;

    protected function setUp(): void
    {
        $this->lifecycleSetUp();
        $this->artisan('listings:initialize-lifecycle')->assertSuccessful();
        $this->ziyade = $this->user(UserRole::SUPERVISOR, 'ziyade@example.test');
        $this->secondSupervisor = $this->user(UserRole::SUPERVISOR, 'ikinci-admin@example.test');
    }

    public function test_all_supervisor_and_ziyade_consultant_listings_are_unlimited(): void
    {
        $consultant = $this->consultant();
        $member = $this->published($this->owner());
        $ziyade = $this->published($this->ziyade);
        $other = $this->published($this->secondSupervisor);
        $byConsultant = $this->published($this->ziyade, ['created_by_id' => $consultant->id, 'assigned_consultant_id' => $consultant->id]);

        $this->assertTrue($member->expires_at->equalTo(now()->addDays(30)));
        foreach ([$ziyade, $other, $byConsultant] as $listing) {
            $this->assertNull($listing->expires_at);
            $this->assertTrue(app(ListingLifecycleService::class)->isExempt($listing));
        }
    }

    public function test_term_is_visible_on_detail_cards_member_panel_and_admin_list_with_colours(): void
    {
        $owner = $this->owner();
        $warning = $this->published($owner, ['title' => 'Uyarı ilanı']);
        $warning->forceFill(['expires_at' => now()->addDays(4)])->saveQuietly();
        $unlimited = $this->published($this->ziyade, ['title' => 'Ziyade ilanı']);

        $this->get(route('listings.show', $warning->slug))->assertOk()
            ->assertSee('Kalan süre: 4 gün')->assertSee('text-orange-400', false)->assertSee('Yayın:')->assertSee('Bitiş:');
        $this->get(route('listings.show', $unlimited->slug))->assertOk()->assertSee('Süresiz');
        $this->get(route('listings.index'))->assertOk()
            ->assertSee('Kalan süre: 4 gün')->assertSee('text-orange-500', false)->assertSee('Süresiz');

        Filament::setCurrentPanel(Filament::getPanel('portal'));
        $this->actingAs($owner);
        Livewire::test(ListListings::class)->assertSee('Kalan süre: 4 gün')->assertSee('Bitiş:');

        $warning->forceFill(['publication_status' => 'expired', 'is_active' => false, 'expired_at' => now()])->saveQuietly();
        Livewire::test(ListListings::class)->assertSee('10 gün içinde yenilenmezse silinecek')->assertSee('Silinme:');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->ziyade);
        Livewire::test(ListListings::class)->assertSee('Süresiz')->assertSee('10 gün içinde yenilenmezse silinecek');
    }

    public function test_three_notices_go_only_to_owner_with_details_and_deletion_notice_is_two_days_before(): void
    {
        $owner = $this->owner();
        $consultant = $this->consultant();
        $listing = $this->published($owner, ['title' => 'Süreli ilan']);
        $this->published($this->ziyade);
        $this->published($this->secondSupervisor);
        $this->published($this->ziyade, ['created_by_id' => $consultant->id, 'assigned_consultant_id' => $consultant->id]);

        $this->travel(27)->days();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        Notification::assertSentToTimes($owner, ListingLifecycleNotification::class, 1);

        $this->travel(3)->days();
        $this->travel(1)->hours();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        $this->assertSame('expired', $listing->fresh()->publication_status);
        Notification::assertSentToTimes($owner, ListingLifecycleNotification::class, 2);

        $this->travel(7)->days();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        Notification::assertSentToTimes($owner, ListingLifecycleNotification::class, 2);
        $this->travel(1)->days();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        Notification::assertSentTo($owner, ListingLifecycleNotification::class, fn ($n) => $n->kind === 'before_deletion');
        Notification::assertSentToTimes($owner, ListingLifecycleNotification::class, 3);

        foreach ([$this->ziyade, $this->secondSupervisor, $consultant] as $exempt) {
            Notification::assertNotSentTo($exempt, ListingLifecycleNotification::class);
        }

        // Mevcut kural korunur: 10 gün sonunda kalıcı silme.
        $this->travel(2)->days();
        $this->artisan('listings:lifecycle')->assertSuccessful();
        $this->assertNull(Listing::find($listing->id));
        $this->assertSame(3, Listing::count());
    }

    public function test_notice_mail_uses_sender_and_contains_title_number_dates_and_renew_link(): void
    {
        $owner = $this->owner();
        $listing = $this->published($owner, ['title' => 'E-posta ilanı']);
        $listing->forceFill(['publication_status' => 'expired', 'is_active' => false, 'expired_at' => now()])->saveQuietly();

        $mail = (new ListingLifecycleNotification($listing->fresh(), 'before_deletion'))->toMail($owner);
        $this->assertSame(['info@zydemlak.com', 'ZYDEMLAK'], $mail->from);
        $this->assertSame('İlanınız 2 gün sonra kalıcı olarak silinecek', $mail->subject);
        $text = implode("\n", $mail->introLines);
        $this->assertStringContainsString('E-posta ilanı', $text);
        $this->assertStringContainsString(str_pad((string) $listing->id, 8, '0', STR_PAD_LEFT), $text);
        $this->assertStringContainsString('Silinme tarihi: '.now()->addDays(10)->timezone('Europe/Istanbul')->format('d.m.Y'), $text);
        $this->assertSame('İlanı Yenile', $mail->actionText);
        $this->assertStringContainsString('/ilan-yenile/'.$listing->id, $mail->actionUrl);
        $this->assertStringContainsString('signature=', $mail->actionUrl);
    }

    public function test_signed_mail_link_renews_with_existing_rules_and_get_alone_does_not(): void
    {
        $owner = $this->owner();
        $listing = $this->published($owner);
        $listing->forceFill(['publication_status' => 'expired', 'is_active' => false, 'expired_at' => now()])->saveQuietly();
        $url = ListingLifecycleNotification::renewalUrl($listing->fresh());

        $this->get('/ilan-yenile/'.$listing->id)->assertForbidden();
        $this->get($url)->assertOk()->assertSee('İlanı Yenile (30 gün)')->assertSee('requestSubmit', false);
        $this->assertSame('expired', $listing->fresh()->publication_status);
        $this->post($url)->assertOk()->assertSee('İlanınız yenilendi.');
        $fresh = $listing->fresh();
        $this->assertSame('approved', $fresh->publication_status);
        $this->assertTrue($fresh->expires_at->equalTo(now()->addDays(30)));
        $this->assertSame(1, $fresh->renew_count);
    }

    public function test_ziyade_adds_unlimited_consultants_and_assigns_them_on_listing_page(): void
    {
        $consultants = collect(range(1, 4))->map(fn (int $i) => $this->consultant("danisman{$i}@example.test"));
        $first = $consultants->first();
        $this->assertTrue($first->isZiyadeConsultant());

        $this->actingAs($this->ziyade);
        $this->assertTrue(ConsultantResource::canAccess());
        $this->assertCount(4, ConsultantResource::getEloquentQuery()->get());

        $listing = $this->published($this->ziyade, ['assigned_consultant_id' => $first->id]);
        $button = 'href="tel:05303607769" class="flex w-full';
        $this->get(route('listings.show', $listing->slug))->assertOk()
            ->assertSee('Ziyade Emlak')->assertSee($first->name)->assertSee('Gayrimenkul Danışmanı')
            ->assertSee('href="tel:5550001111" class="flex w-full', false)->assertDontSee($button, false);

        $listing->forceFill(['assigned_consultant_id' => $consultants[1]->id])->save();
        $this->get(route('listings.show', $listing->slug))->assertSee($consultants[1]->name)->assertDontSee($first->name);

        $unassigned = $this->published($this->ziyade);
        $this->get(route('listings.show', $unassigned->slug))->assertSee('Ziyade Emlak')->assertSee($button, false)
            ->assertDontSee('data-listing-consultant', false);
        $this->get(route('contact'))->assertOk()->assertSee('Danışmanlarımız')->assertSee($first->name);

        $consultants[1]->forceFill(['account_status' => AccountStatus::SUSPENDED])->save();
        $this->get(route('listings.show', $listing->slug))->assertSee($button, false)->assertDontSee($consultants[1]->name);
    }

    public function test_admin_consultant_forms_create_edit_deactivate_assign_and_delete(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->ziyade);

        Livewire::test(ConsultantResource\Pages\CreateConsultant::class)
            ->fillForm(['first_name' => 'Mehmet', 'last_name' => 'Yılmaz', 'title' => 'Kıdemli Danışman',
                'email' => 'mehmet@example.test', 'phone' => '5551112233', 'password' => 'StrongPassword1'])
            ->call('create')->assertHasNoFormErrors();
        $consultant = User::where('email', 'mehmet@example.test')->firstOrFail();
        $this->assertSame(UserRole::CONSULTANT, $consultant->role);
        $this->assertSame('Kıdemli Danışman', $consultant->title);
        $this->assertTrue(Hash::check('StrongPassword1', $consultant->password));

        Livewire::test(ConsultantResource\Pages\EditConsultant::class, ['record' => $consultant->id])
            ->fillForm(['title' => 'Bölge Müdürü'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Bölge Müdürü', $consultant->refresh()->title);
        $this->assertTrue(Hash::check('StrongPassword1', $consultant->password));

        Livewire::test(ConsultantResource\Pages\ListConsultants::class)->assertSee('Mehmet Yılmaz')
            ->callTableAction('toggleActive', $consultant);
        $this->assertSame(AccountStatus::SUSPENDED, $consultant->refresh()->account_status);
        $consultant->forceFill(['account_status' => AccountStatus::ACTIVE])->save();

        $listing = $this->published($this->ziyade);
        Livewire::test(ListListings::class)->callTableAction('assignConsultant', $listing, ['assigned_consultant_id' => $consultant->id]);
        $this->assertSame($consultant->id, $listing->refresh()->assigned_consultant_id);

        Livewire::test(ConsultantResource\Pages\ListConsultants::class)->callTableAction('delete', $consultant);
        $this->assertNull(User::find($consultant->id));
        $this->assertNull($listing->refresh()->assigned_consultant_id, 'İlan silinmez; danışman bağlantısı boşalır.');
    }

    public function test_existing_member_without_listings_can_be_made_ziyade_consultant(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->ziyade);
        $member = $this->owner();
        $member->forceFill(['name' => 'Murat Çelik', 'phone' => '5554443322'])->save();
        $withListing = $this->owner();
        $this->listing($withListing);

        $this->assertTrue(AgentConsultantService::promotableMembers()->whereKey($member->id)->exists());
        $this->assertFalse(AgentConsultantService::promotableMembers()->whereKey($withListing->id)->exists());

        Livewire::test(ConsultantResource\Pages\ListConsultants::class)
            ->callAction('promoteMember', ['member_id' => $member->id, 'title' => 'Gayrimenkul Danışmanı'])
            ->assertHasNoActionErrors();

        $member->refresh();
        $this->assertSame(UserRole::CONSULTANT, $member->role);
        $this->assertSame('Gayrimenkul Danışmanı', $member->title);
        $this->assertTrue($member->isZiyadeConsultant());
        Livewire::test(ConsultantResource\Pages\ListConsultants::class)->assertSee('Murat Çelik');

        $this->expectException(ValidationException::class);
        app(AgentConsultantService::class)->promoteMemberToZiyade($this->ziyade, $withListing);
    }

    public function test_consultant_cannot_be_assigned_to_non_ziyade_listing(): void
    {
        $listing = $this->published($this->owner());
        $this->expectException(ValidationException::class);
        $listing->forceFill(['assigned_consultant_id' => $this->consultant()->id])->save();
    }

    public function test_consultant_creates_ziyade_listing_assigned_to_self(): void
    {
        $consultant = $this->consultant();
        $this->actingAs($consultant);
        $page = new class extends CreateListing
        {
            public function prepare(array $data): array
            {
                return $this->mutateFormDataBeforeCreate($data);
            }
        };
        $data = $page->prepare(['owner_agent_id' => $this->ziyade->id, 'title' => 'Danışman ilanı', 'assigned_consultant_id' => 999]);

        $this->assertSame($this->ziyade->id, $data['user_id']);
        $this->assertSame($consultant->id, $data['created_by_id']);
        $this->assertSame($consultant->id, $data['assigned_consultant_id']);
        $this->assertSame('zydemlak', $data['source_type']);
    }

    public function test_ziyade_consultant_permissions(): void
    {
        $consultant = $this->consultant('bir@example.test');
        $other = $this->consultant('iki@example.test');
        $mine = $this->published($this->ziyade, ['title' => 'Benim', 'assigned_consultant_id' => $consultant->id]);
        $this->published($this->ziyade, ['title' => 'Diğeri', 'assigned_consultant_id' => $other->id]);
        $this->published($this->ziyade, ['title' => 'Atamasız']);

        $this->actingAs($consultant);
        $this->assertSame(['Benim'], ListingResource::getEloquentQuery()->pluck('title')->all());
        $this->assertTrue(ListingResource::isZiyadeConsultant(), 'Silme düğmesi gizlenir.');
        $this->assertFalse(ConsultantResource::canAccess(), 'Danışman ekleyemez.');
        $this->assertFalse($consultant->canAccessPanel(Filament::getPanel('admin')), 'Admin ayarlarına erişemez.');
        $this->assertTrue(app(ListingLifecycleService::class)->canManage($mine, $consultant));

        $this->actingAs($this->ziyade);
        $this->assertSame(3, ListingResource::getEloquentQuery()->count());
    }

    public function test_agent_consultant_limit_is_unchanged(): void
    {
        $agent = $this->user(UserRole::AGENT, 'agent@example.test');
        $service = app(AgentConsultantService::class);
        foreach (range(1, 3) as $i) {
            $service->create($agent, ['first_name' => 'A', 'last_name' => (string) $i, 'email' => "a{$i}@example.test", 'phone' => '555', 'password' => 'StrongPassword1']);
        }
        $this->assertFalse(User::where('email', 'a1@example.test')->first()->isZiyadeConsultant());
        $this->expectException(ValidationException::class);
        $service->create($agent, ['first_name' => 'A', 'last_name' => '4', 'email' => 'a4@example.test', 'phone' => '555', 'password' => 'StrongPassword1']);
    }

    private function user(UserRole $role, string $email): User
    {
        return User::factory()->create(['role' => $role, 'email' => $email, 'account_status' => AccountStatus::ACTIVE,
            'email_verified_at' => now(), 'phone' => '5550009999', 'first_name' => 'Test', 'last_name' => ucfirst($role->value)]);
    }

    private function consultant(string $email = 'danisman@example.test'): User
    {
        return app(AgentConsultantService::class)->create($this->ziyade, [
            'first_name' => 'Ayşe', 'last_name' => 'Danışman '.strtok($email, '@'), 'email' => $email,
            'phone' => '5550001111', 'password' => 'StrongPassword1', 'title' => 'Gayrimenkul Danışmanı',
        ]);
    }

    /** Mevcut yayın akışındaki onay adımıyla yayınlanmış ilan (süre gözlemcisi çalışır). */
    private function published(User $owner, array $attributes = []): Listing
    {
        $listing = $this->listing($owner, ['publication_status' => 'pending_approval', 'is_active' => false,
            'published_at' => now(), 'created_by_id' => $attributes['created_by_id'] ?? $owner->id,
            'title' => $attributes['title'] ?? 'Test ilanı', 'source_type' => $owner->role === UserRole::SUPERVISOR ? 'zydemlak' : 'owner']);
        $listing->forceFill(['publication_status' => 'approved', 'is_active' => true,
            'assigned_consultant_id' => $attributes['assigned_consultant_id'] ?? null])->save();

        return $listing->refresh();
    }
}
