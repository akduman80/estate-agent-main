<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Filament\Portal\Pages\ConsultantMembership;
use App\Filament\Portal\Resources\ConsultantRequestResource;
use App\Filament\Portal\Resources\ConsultantResource;
use App\Filament\Portal\Resources\ListingResource;
use App\Filament\Portal\Resources\ListingResource\Pages\CreateListing;
use App\Filament\Portal\Resources\ListingResource\Pages\ListListings;
use App\Filament\Resources\AgentConsultantResource;
use App\Filament\Resources\ConsultantMembershipLogResource;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\AgentConsultant;
use App\Models\BusinessProfile;
use App\Models\ConsultantMembershipLog;
use App\Models\ConsultantRequest;
use App\Models\Listing;
use App\Models\User;
use App\Notifications\ConsultantMembershipMail;
use App\Services\AgentConsultantService;
use App\Services\ConsultantMembershipService;
use App\Services\ListingLifecycleService;
use App\Support\ConsultantIdentity;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithListingLifecycle;
use Tests\TestCase;

class ConsultantMembershipTest extends TestCase
{
    use InteractsWithListingLifecycle {
        setUp as lifecycleSetUp;
    }
    use RefreshDatabase;

    private User $admin;

    private User $supervisor;

    private User $agentA;

    private User $agentB;

    private ConsultantMembershipService $service;

    protected function setUp(): void
    {
        $this->lifecycleSetUp();
        $this->admin = $this->account(UserRole::SUPERVISOR, ['email' => 'admin@example.test']);
        $this->admin->forceFill(['is_admin' => true])->save();
        $this->supervisor = $this->account(UserRole::SUPERVISOR, ['email' => 'supervisor@example.test']);
        $this->agentA = $this->business('A Emlak');
        $this->agentB = $this->business('B Emlak');
        $this->service = app(ConsultantMembershipService::class);
    }

    public function test_identity_normalization(): void
    {
        foreach (['0530 123 45 67', '+90 530 123 45 67', '905301234567', '5301234567', '(0530) 123-4567', '00905301234567'] as $phone) {
            $this->assertSame('5301234567', ConsultantIdentity::phone($phone), $phone);
        }
        $this->assertSame(ConsultantIdentity::name('ŞAHİN  Çelik'), ConsultantIdentity::name('sahin celik'));
        $this->assertSame(ConsultantIdentity::name('IŞIK'), ConsultantIdentity::name('ışık'));
        $this->assertSame(ConsultantIdentity::name('Gül'), ConsultantIdentity::name('GUL'));
    }

    public function test_only_admin_sees_the_unified_list_including_ziyade(): void
    {
        $ziyadeConsultant = $this->directAssign($this->member('Zeynep', 'Ziyade', '5301110001'), $this->admin);
        $aConsultant = $this->directAssign($this->member('Ali', 'Aemlak', '5301110002'), $this->agentA);
        $bConsultant = $this->directAssign($this->member('Berk', 'Bemlak', '5301110003'), $this->agentB);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->admin);
        $this->assertTrue(AgentConsultantResource::canAccess());
        Livewire::test(AgentConsultantResource\Pages\ListAgentConsultants::class)
            ->assertSee($ziyadeConsultant->name)->assertSee($aConsultant->name)->assertSee($bConsultant->name)
            ->assertSee('Ziyade Emlak')->assertSee('A Emlak')->assertSee('5301110002')
            ->filterTable('agent_id', $this->admin->id)
            ->assertSee($ziyadeConsultant->name)->assertDontSee($aConsultant->name);
        $this->assertArrayHasKey($this->admin->id, AgentConsultantResource::businessFilterOptions());
        $this->get(AgentConsultantResource::getUrl('index'))->assertOk();
        $this->get(ConsultantMembershipLogResource::getUrl('index'))->assertOk();

        // Supervisor: menü, liste ve kayıtlar kapalı; adres elle yazılsa da 403.
        $this->actingAs($this->supervisor);
        $this->assertFalse(AgentConsultantResource::canAccess());
        $this->assertFalse(ConsultantMembershipLogResource::canAccess());
        $this->get('/admin/agent-consultants')->assertForbidden();
        $this->get('/admin/consultant-logs')->assertForbidden();
        $this->get('/admin')->assertOk()->assertDontSee('Agent Danışmanları')->assertDontSee('Ziyade Emlak Danışmanları');

        // Eski "Ziyade Emlak Danışmanları" adresi tek listeye yönlenir.
        $this->actingAs($this->admin);
        $this->get('/admin/consultants')->assertRedirect(AgentConsultantResource::getUrl('index', panel: 'admin'));
        $this->get('/admin')->assertOk()->assertSee('Agent Danışmanları')->assertDontSee('Ziyade Emlak Danışmanları');

        // Editör, danışman, bireysel üye ve işletme admin listesini açamaz.
        foreach ([$this->account(UserRole::EDITOR), $aConsultant, $this->member('X', 'Y', '5301119999'), $this->agentA] as $user) {
            $this->actingAs($user);
            $this->assertFalse(AgentConsultantResource::canAccess());
            $this->get('/admin/agent-consultants')->assertForbidden();
        }
    }

    public function test_business_sees_only_its_own_consultants_and_requests(): void
    {
        $aConsultant = $this->directAssign($this->member('Ali', 'Aemlak', '5301110002'), $this->agentA);
        $bConsultant = $this->directAssign($this->member('Berk', 'Bemlak', '5301110003'), $this->agentB);
        $this->service->sendRequest($this->agentB, ['first_name' => 'Gizli', 'last_name' => 'Kişi', 'phone' => '05307778899']);

        Filament::setCurrentPanel(Filament::getPanel('portal'));
        $this->actingAs($this->agentA);
        $this->assertSame([$aConsultant->id], ConsultantResource::getEloquentQuery()->pluck('id')->all());
        $this->assertSame(0, ConsultantRequestResource::getEloquentQuery()->count());
        Livewire::test(ConsultantResource\Pages\ListConsultants::class)->assertSee($aConsultant->name)->assertDontSee($bConsultant->name)
            ->searchTable('Berk')->assertDontSee($bConsultant->name);
        Livewire::test(ConsultantRequestResource\Pages\ListConsultantRequests::class)->assertDontSee('Gizli');
        $this->get('/portal/consultants')->assertOk()->assertSee($aConsultant->name)->assertDontSee($bConsultant->name);
        $this->get('/portal/consultants/'.$bConsultant->id.'/edit')->assertNotFound();
        $this->get('/admin/agent-consultants')->assertForbidden();
        $this->get('/portal/consultant-requests')->assertOk()->assertDontSee('Gizli');

        // B'nin danışmanını A çıkaramaz (sunucu engeller).
        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        $this->service->remove($this->agentA, $bConsultant);
    }

    public function test_supervisor_assigns_from_members_and_role_rules_are_enforced(): void
    {
        Notification::fake();
        $member = $this->member('Deniz', 'Yıldız', '5302223344');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->supervisor);

        $this->assertArrayHasKey('consultant', $this->roleOptions($member));
        Livewire::test(EditUser::class, ['record' => $member->getRouteKey()])
            ->fillForm(['role' => 'consultant'])
            ->assertFormSet(['consultant_business_id' => $this->admin->id]) // varsayılan Ziyade Emlak
            ->fillForm(['consultant_business_id' => $this->agentA->id])
            ->call('save')->assertHasNoFormErrors();

        $member->refresh();
        $this->assertSame(UserRole::CONSULTANT, $member->role);
        $this->assertTrue($member->isActiveConsultantOf($this->agentA));
        $this->assertNotNull($member->identity_number_hash, 'Kimlik ve konum bilgisi korunur.');
        $this->assertNotNull($member->phone_verified_at);
        Notification::assertSentTo($member, ConsultantMembershipMail::class);
        Notification::assertSentTo($this->agentA, ConsultantMembershipMail::class);
        $this->assertDatabaseHas('consultant_membership_logs', ['action' => 'assigned', 'consultant_id' => $member->id, 'business_id' => $this->agentA->id, 'actor_id' => $this->supervisor->id]);
        Notification::assertSentTo($member, \Filament\Notifications\DatabaseNotification::class); // site içi bildirim

        // Mevcut danışman başka işletmeye geçirilebilir; tek işletme kuralı korunur.
        Livewire::test(EditUser::class, ['record' => $member->getRouteKey()])
            ->assertFormSet(['consultant_business_id' => $this->agentA->id])
            ->fillForm(['consultant_business_id' => $this->agentB->id])->call('save')->assertHasNoFormErrors();
        $this->assertFalse($member->isActiveConsultantOf($this->agentA));
        $this->assertTrue($member->isActiveConsultantOf($this->agentB));
        $this->assertSame(1, AgentConsultant::where('consultant_id', $member->id)->where('status', 'active')->count());
        $this->assertDatabaseHas('consultant_membership_logs', ['action' => 'transferred', 'consultant_id' => $member->id, 'previous_business_id' => $this->agentA->id]);

        // Admin, supervisor, editör ve emlak işletmesi danışmana çevrilemez.
        foreach ([$this->admin, $this->account(UserRole::SUPERVISOR), $this->account(UserRole::EDITOR), $this->agentA] as $blocked) {
            Livewire::test(EditUser::class, ['record' => $blocked->getRouteKey()])
                ->fillForm(['role' => 'consultant', 'consultant_business_id' => $this->admin->id])
                ->assertSee('danışmana çevrilemez')
                ->call('save')->assertHasErrors();
            $this->assertNotSame(UserRole::CONSULTANT, $blocked->fresh()->role);
        }
        $this->assertTrue($this->admin->fresh()->isAdmin(), 'Admin hesabının rolü ve yetkisi değişmez.');

        // Danışman → Bireysel: işletmeden çıkarma; hesap silinmez.
        Livewire::test(EditUser::class, ['record' => $member->getRouteKey()])->fillForm(['role' => 'individual'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(UserRole::INDIVIDUAL, $member->fresh()->role);
        $this->assertDatabaseHas('consultant_membership_logs', ['action' => 'removed', 'consultant_id' => $member->id]);

        // Yeni üye oluştururken Danışman seçilemez; sunucu da reddeder.
        $this->expectException(ValidationException::class);
        app(\App\Services\SupervisorUserService::class)->create(['role' => 'consultant', 'account_status' => 'active', 'first_name' => 'a', 'last_name' => 'b', 'email' => 'n@example.test', 'password' => 'StrongPassword1']);
    }

    public function test_request_accept_flow_and_other_requests_close(): void
    {
        Notification::fake();
        $member = $this->member('Şahin', 'Işık', '05304445566');

        $message = $this->service->sendRequest($this->agentA, ['first_name' => 'şahin', 'last_name' => 'ISIK', 'phone' => '+90 530 444 55 66']);
        $this->assertSame('Bilgiler kayıtlı ve uygun bir üyeyle eşleşiyorsa talep gönderildi.', $message);
        $this->service->sendRequest($this->agentB, ['first_name' => 'Sahin', 'last_name' => 'Isik', 'phone' => '5304445566']);
        $request = ConsultantRequest::where('business_id', $this->agentA->id)->firstOrFail();
        $other = ConsultantRequest::where('business_id', $this->agentB->id)->firstOrFail();
        $this->assertSame($member->id, $request->target_user_id);
        Notification::assertSentTo($member, ConsultantMembershipMail::class, fn ($n) => str_contains($n->subject, 'A Emlak')
            && $n->action[0] === 'Kabul et' && $n->secondary[0] === 'Reddet');
        Notification::assertSentTo($member, \Filament\Notifications\DatabaseNotification::class,
            fn ($n) => str_contains(json_encode($n->data, JSON_UNESCAPED_UNICODE), 'A Emlak') && str_contains(json_encode($n->data, JSON_UNESCAPED_UNICODE), 'Kabul et'));

        // Talep başkasına görünmez; giriş yapmamış kişi girişe yönlenir.
        $this->get(route('consultant-requests.show', $request))->assertRedirect();
        $this->actingAs($this->member('Başka', 'Üye', '5309990000'));
        $this->get(route('consultant-requests.show', $request))->assertNotFound();
        $this->post(route('consultant-requests.accept', $request))->assertNotFound();
        $this->actingAs($this->agentA);
        $this->get(route('consultant-requests.show', $request))->assertNotFound();

        $this->actingAs($member);
        $this->get(route('consultant-requests.show', $request).'?yanit=kabul')->assertOk()
            ->assertSee('A Emlak')->assertSee('Kabul et')->assertSee('Reddet')->assertSee('width=device-width', false);
        $this->post(route('consultant-requests.accept', $request))->assertRedirect();
        $this->get(route('consultant-requests.show', $request))->assertSee('Talebi kabul ettiniz.');

        $member->refresh();
        $this->assertSame(UserRole::CONSULTANT, $member->role);
        $this->assertTrue($member->isActiveConsultantOf($this->agentA));
        $this->assertSame(ConsultantRequest::ACCEPTED, $request->fresh()->status);
        $this->assertSame(ConsultantRequest::CLOSED, $other->fresh()->status, 'Diğer işletmelerin bekleyen talepleri kapanır.');
        Notification::assertSentTo($this->agentA, ConsultantMembershipMail::class, fn ($n) => str_contains($n->subject, 'kabul edildi'));
        $this->assertDatabaseHas('consultant_membership_logs', ['action' => 'accepted', 'consultant_id' => $member->id, 'business_id' => $this->agentA->id]);

        // Kapanan talep artık kabul edilemez; danışman aynı anda tek işletmeye bağlıdır.
        $this->post(route('consultant-requests.accept', $other))->assertSessionHasErrors('request');
        $other->forceFill(['status' => ConsultantRequest::PENDING])->save();
        $this->post(route('consultant-requests.accept', $other))->assertSessionHasErrors('request');
        $this->assertFalse($member->fresh()->isActiveConsultantOf($this->agentB));
    }

    public function test_matched_and_unmatched_requests_look_identical_and_expire_in_seven_days(): void
    {
        $member = $this->member('Ayla', 'Kaya', '5305556677');
        $unverified = $this->member('Veli', 'Doğrulanmamış', '5305556688', ['phone_verified_at' => null]);
        $agentMember = $this->business('Ayla Kaya Emlak', ['first_name' => 'Ayla', 'last_name' => 'Kaya', 'phone' => '5305556699']);

        $messages = [
            $this->service->sendRequest($this->agentA, ['first_name' => 'Ayla', 'last_name' => 'Kaya', 'phone' => '0530 555 66 77']),
            $this->service->sendRequest($this->agentB, ['first_name' => 'Ayla', 'last_name' => 'Yanlış', 'phone' => '0530 555 66 77']), // yanlış soyad
            $this->service->sendRequest($this->agentA, ['first_name' => 'Veli', 'last_name' => 'Doğrulanmamış', 'phone' => '5305556688']), // telefonu doğrulanmamış
            $this->service->sendRequest($this->agentA, ['first_name' => 'Ayla', 'last_name' => 'Kaya', 'phone' => '5305556699']), // bireysel değil
        ];
        $this->assertCount(1, array_unique($messages));
        $requests = ConsultantRequest::where('business_id', $this->agentA->id)->orderBy('id')->get();
        $this->assertSame([$member->id, null, null], $requests->pluck('target_user_id')->all());
        $this->assertNull(ConsultantRequest::where('business_id', $this->agentB->id)->value('target_user_id'), 'Yanlış bilgi eşleşmez.');
        $this->assertArrayNotHasKey('target_user_id', $requests->first()->toArray(), 'Eşleşen üye bilgisi dışa verilmez.');

        Filament::setCurrentPanel(Filament::getPanel('portal'));
        $this->actingAs($this->agentA);
        $html = Livewire::test(ConsultantRequestResource\Pages\ListConsultantRequests::class)->html();
        $this->assertSame(3, substr_count($html, 'Bekliyor'));
        $this->assertStringNotContainsString($member->email, $html);
        $this->assertStringNotContainsString($agentMember->email, $html);
        $this->assertStringNotContainsString((string) $member->id.'/', $html);

        // 7 gün sonra hepsi dolar; dolan talep kabul edilemez.
        $this->travel(7)->days();
        $this->travel(1)->minutes();
        $this->assertSame('Süresi doldu', $requests->first()->fresh()->statusLabel());
        $this->assertSame(4, $this->service->expireRequests());
        $this->actingAs($member);
        $this->post(route('consultant-requests.accept', $requests->first()))->assertSessionHasErrors('request');
        $this->assertSame(UserRole::INDIVIDUAL, $member->fresh()->role);
        $this->get(route('consultant-requests.show', $requests->first()))->assertSee('Bu talep artık geçerli değil');
    }

    public function test_reject_cancel_duplicate_and_daily_limit(): void
    {
        Notification::fake();
        $member = $this->member('Can', 'Er', '5306667788');
        $this->service->sendRequest($this->agentA, ['first_name' => 'Can', 'last_name' => 'Er', 'phone' => '05306667788']);
        $request = ConsultantRequest::firstOrFail();

        // Aynı işletme aynı telefona ikinci bekleyen talep açamaz (biçim farklı olsa bile).
        try {
            $this->service->sendRequest($this->agentA, ['first_name' => 'Can', 'last_name' => 'Er', 'phone' => '+905306667788']);
            $this->fail('İkinci bekleyen talep açılmamalı.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('bekleyen bir talebiniz', $e->getMessage());
        }

        // Ret: üyelik değişmez, işletmeye bildirilir.
        $this->actingAs($member);
        $this->post(route('consultant-requests.reject', $request))->assertRedirect();
        $this->assertSame(ConsultantRequest::REJECTED, $request->fresh()->status);
        $this->assertSame(UserRole::INDIVIDUAL, $member->fresh()->role);
        Notification::assertSentTo($this->agentA, ConsultantMembershipMail::class, fn ($n) => str_contains($n->subject, 'reddedildi'));

        // İptal: işletme kendi bekleyen talebini iptal eder; iptal edilen kabul edilemez.
        $this->service->sendRequest($this->agentA, ['first_name' => 'Can', 'last_name' => 'Er', 'phone' => '05306667788']);
        $second = ConsultantRequest::latest('id')->firstOrFail();
        Filament::setCurrentPanel(Filament::getPanel('portal'));
        $this->actingAs($this->agentB);
        try {
            $this->service->cancelRequest($this->agentB, $second);
            $this->fail('Başka işletme iptal edememeli.');
        } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
        }
        $this->actingAs($this->agentA);
        Livewire::test(ConsultantRequestResource\Pages\ListConsultantRequests::class)->callTableAction('cancel', $second);
        $this->assertSame(ConsultantRequest::CANCELLED, $second->fresh()->status);
        $this->actingAs($member);
        $this->post(route('consultant-requests.accept', $second))->assertSessionHasErrors('request');
        $this->assertSame(UserRole::INDIVIDUAL, $member->fresh()->role);

        // Günlük sınır 10 talep.
        foreach (range(3, 10) as $i) {
            $this->service->sendRequest($this->agentA, ['first_name' => 'Kişi', 'last_name' => (string) $i, 'phone' => '05310000'.str_pad((string) $i, 3, '0', STR_PAD_LEFT)]);
        }
        $this->assertSame(10, ConsultantRequest::where('business_id', $this->agentA->id)->count());
        $this->expectException(ValidationException::class);
        $this->service->sendRequest($this->agentA, ['first_name' => 'On', 'last_name' => 'Bir', 'phone' => '05319999999']);
    }

    public function test_business_form_sends_request_and_cannot_change_roles(): void
    {
        Notification::fake();
        $this->member('Ece', 'Su', '5307778899');
        Filament::setCurrentPanel(Filament::getPanel('portal'));
        $this->actingAs($this->agentA);

        Livewire::test(ConsultantResource\Pages\ListConsultants::class)
            ->callAction('requestConsultant', ['first_name' => '', 'last_name' => 'Su', 'phone' => '5307778899'])
            ->assertHasActionErrors(['first_name' => 'required']);
        Livewire::test(ConsultantResource\Pages\ListConsultants::class)
            ->callAction('requestConsultant', ['first_name' => 'Ece', 'last_name' => 'Su', 'phone' => '0530 777 88 99'])
            ->assertHasNoActionErrors()->assertNotified('Bilgiler kayıtlı ve uygun bir üyeyle eşleşiyorsa talep gönderildi.');
        $this->assertSame(1, ConsultantRequest::count());

        // İşletme üyelik türü değiştiremez: Üyeler ve admin paneli kapalı.
        $this->assertFalse($this->agentA->canAccessPanel(Filament::getPanel('admin')));
        $this->get('/admin/users')->assertForbidden();
    }

    public function test_consultant_leaves_and_listings_stay_with_business(): void
    {
        $consultant = $this->directAssign($this->member('Mert', 'Ak', '5308889900'), $this->agentA);
        $ownBefore = $this->listing($consultant, ['title' => 'Bireysel ilanım', 'created_by_id' => $consultant->id]);
        $this->actingAs($consultant);
        $data = $this->prepareListing(['owner_agent_id' => $this->agentA->id, 'title' => 'İşletme ilanı']);
        $this->assertSame($this->agentA->id, $data['user_id'], 'İlan sahibi işletmedir.');
        $this->assertSame($consultant->id, $data['assigned_consultant_id'], 'İlgilenen danışman ayrı tutulur.');
        $this->assertSame('real_estate_office', $data['source_type']);

        $listing = $this->listing($this->agentA, ['title' => 'İşletme ilanı', 'created_by_id' => $consultant->id, 'assigned_consultant_id' => $consultant->id,
            'source_type' => 'real_estate_office', 'eids_status' => 'verified', 'eids_document_no' => 'DOC-1', 'expires_at' => now()->addDays(20)]);
        $snapshot = $listing->only(['id', 'user_id', 'publication_status', 'is_active', 'eids_status', 'eids_document_no', 'expires_at', 'published_at']);

        $this->assertEqualsCanonicalizing(['Bireysel ilanım', 'İşletme ilanı'], ListingResource::getEloquentQuery()->pluck('title')->all());
        $this->assertTrue(app(ListingLifecycleService::class)->canManage($listing, $consultant));

        Filament::setCurrentPanel(Filament::getPanel('portal'));
        Livewire::test(ConsultantMembership::class)->assertSee('A Emlak')->callAction('leave');

        $consultant->refresh();
        $this->assertSame(UserRole::INDIVIDUAL, $consultant->role);
        $this->assertNotNull(User::find($consultant->id));
        $this->assertEquals($snapshot, $listing->fresh()->only(array_keys($snapshot)), 'Yayın, numara, EİDS ve süre değişmez.');
        $this->assertDatabaseHas('consultant_membership_logs', ['action' => 'left', 'consultant_id' => $consultant->id, 'actor_id' => $consultant->id]);

        $this->actingAs($consultant);
        $this->assertSame(['Bireysel ilanım'], ListingResource::getEloquentQuery()->pluck('title')->all(), 'Ayrılan kişi işletme ilanını göremez.');
        $this->assertFalse(app(ListingLifecycleService::class)->canManage($listing, $consultant));
        $this->assertSame($consultant->id, $ownBefore->fresh()->user_id, 'Bireysel ilan kendisinde kalır.');
        Filament::setCurrentPanel(Filament::getPanel('portal'));
        $this->get('/portal/listings/'.$listing->id.'/edit')->assertNotFound();

        // İşletme ilanı başka danışmanına atayabilir.
        $next = $this->directAssign($this->member('Nur', 'Ay', '5308889911'), $this->agentA);
        $this->actingAs($this->agentA);
        Livewire::test(ListListings::class)->callTableAction('assignConsultant', $listing, ['assigned_consultant_id' => $next->id]);
        $this->assertSame($next->id, $listing->fresh()->assigned_consultant_id);
        $this->assertSame('verified', $listing->fresh()->eids_status);

        // Başka işletmenin danışmanı atanamaz.
        $other = $this->directAssign($this->member('Oya', 'Bey', '5308889922'), $this->agentB);
        $this->expectException(ValidationException::class);
        $listing->fresh()->forceFill(['assigned_consultant_id' => $other->id])->save();
    }

    public function test_business_removes_consultant_and_transfer_keeps_listings_in_old_business(): void
    {
        $consultant = $this->directAssign($this->member('Selin', 'Er', '5301212121'), $this->agentA);
        $listing = $this->listing($this->agentA, ['created_by_id' => $consultant->id, 'assigned_consultant_id' => $consultant->id, 'source_type' => 'real_estate_office']);

        // Başka işletmeye geçiş: ilan A'da kalır, danışman A ilanını göremez, B göremez.
        $this->directAssign($consultant, $this->agentB);
        $this->assertSame($this->agentA->id, $listing->fresh()->user_id);
        $this->actingAs($consultant->fresh());
        $this->assertSame(0, ListingResource::getEloquentQuery()->count());
        $this->assertFalse(app(ListingLifecycleService::class)->canManage($listing->fresh(), $consultant->fresh()));
        $this->actingAs($this->agentB);
        $this->assertSame(0, ListingResource::getEloquentQuery()->whereKey($listing->id)->count());

        // B kendi danışmanını çıkarır: Bireysel'e döner, listeden kalkar.
        Filament::setCurrentPanel(Filament::getPanel('portal'));
        Livewire::test(ConsultantResource\Pages\ListConsultants::class)->assertSee('Selin Er')->callTableAction('removeConsultant', $consultant);
        $this->assertSame(UserRole::INDIVIDUAL, $consultant->fresh()->role);
        Livewire::test(ConsultantResource\Pages\ListConsultants::class)->assertDontSee('Selin Er');
        $this->assertDatabaseHas('consultant_membership_logs', ['action' => 'removed', 'consultant_id' => $consultant->id, 'actor_id' => $this->agentB->id]);
        $this->assertSame(3, ConsultantMembershipLog::where('consultant_id', $consultant->id)->count());
    }

    public function test_public_listing_shows_business_contact_after_ziyade_consultant_leaves(): void
    {
        $consultant = $this->directAssign($this->member('Ziya', 'Danışman', '5304040404'), $this->admin);
        $listing = $this->listing($this->admin, ['source_type' => 'zydemlak', 'assigned_consultant_id' => $consultant->id, 'published_at' => now(), 'expires_at' => null]);
        $this->get(route('listings.show', $listing->slug))->assertOk()->assertSee('Ziya Danışman')->assertSee('data-listing-consultant', false);

        $this->service->leave($consultant->fresh());
        $this->get(route('listings.show', $listing->slug))->assertOk()->assertSee('Ziyade Emlak')
            ->assertDontSee('Ziya Danışman')->assertDontSee('data-listing-consultant', false);
        $this->assertSame($consultant->id, $listing->fresh()->assigned_consultant_id, 'İlan kaydına dokunulmaz.');
    }

    public function test_supervisor_cannot_bulk_list_consultants_in_members(): void
    {
        $consultant = $this->directAssign($this->member('Filtre', 'Danışman', '5305050505'), $this->agentA);
        $individual = $this->member('Filtre', 'Bireysel', '5305050506');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->actingAs($this->supervisor);
        // Supervisor'da "Danışman" filtresi yok; adresle zorlansa da uygulanmaz.
        Livewire::withQueryParams(['tableFilters' => ['role' => ['value' => 'consultant']]])->test(ListUsers::class)
            ->assertCanSeeTableRecords([$consultant, $individual]);
        Livewire::test(ListUsers::class)->filterTable('role', 'consultant')->assertCanSeeTableRecords([$consultant, $individual]);

        $this->actingAs($this->admin);
        Livewire::test(ListUsers::class)->filterTable('role', 'consultant')
            ->assertCanSeeTableRecords([$consultant])->assertCanNotSeeTableRecords([$individual]);
    }

    public function test_unify_command_moves_old_supervisor_links_and_reports(): void
    {
        $old = app(AgentConsultantService::class)->create($this->supervisor, [
            'first_name' => 'Eski', 'last_name' => 'Danışman', 'email' => 'eski@example.test', 'phone' => '5300000001',
            'password' => 'StrongPassword1', 'title' => 'Danışman', 'photo_path' => 'consultants/eski.jpg',
        ]);
        $listing = $this->listing($this->supervisor, ['source_type' => 'zydemlak', 'assigned_consultant_id' => $old->id]);
        $stranger = $this->member('Yabancı', 'Kişi', '5300000002');
        $ambiguous = $this->listing($this->agentA, ['created_by_id' => $stranger->id, 'title' => 'Belirsiz ilan']);

        $this->artisan('consultants:unify')->expectsOutputToContain('PROVA MODU')->expectsOutputToContain('Eski Danışman')
            ->expectsOutputToContain('Belirsiz ilan')->assertSuccessful();
        $this->assertTrue($old->isActiveConsultantOf($this->supervisor), 'Prova modunda değişiklik olmaz.');

        $listingsBefore = Listing::count();
        $this->artisan('consultants:unify --apply')->expectsOutputToContain('KAYIT MODU')->assertSuccessful();
        $old->refresh();
        $this->assertTrue($old->isActiveConsultantOf($this->admin));
        $this->assertFalse($old->isActiveConsultantOf($this->supervisor));
        $this->assertSame('consultants/eski.jpg', $old->photo_path);
        $this->assertSame($old->id, $listing->fresh()->assigned_consultant_id);
        $this->assertSame($this->supervisor->id, $listing->fresh()->user_id, 'İlan sahibi değişmez.');
        $this->assertSame($this->agentA->id, $ambiguous->fresh()->user_id);
        $this->assertSame($listingsBefore, Listing::count());
        $this->assertDatabaseHas('consultant_membership_logs', ['action' => 'migrated', 'consultant_id' => $old->id]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->admin);
        Livewire::test(AgentConsultantResource\Pages\ListAgentConsultants::class)->assertSee('Eski Danışman')->assertSee('Üyeliği yok')
            ->filterTable('agent_id', $this->admin->id)->assertSee('Eski Danışman');
        $this->get(route('contact'))->assertSee('Eski Danışman');
    }

    // ---- yardımcılar ----

    private function account(UserRole $role, array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'role' => $role, 'account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now(),
            'first_name' => 'Test', 'last_name' => ucfirst($role->value), 'phone' => '5550009999',
        ], $attributes));
    }

    private function business(string $office, array $attributes = []): User
    {
        $user = $this->account(UserRole::AGENT, $attributes + ['name' => $office]);
        BusinessProfile::create(['user_id' => $user->id, 'office_name' => $office, 'license_number' => 'L-'.$user->id,
            'tax_office' => 'Merkez', 'tax_number' => '1234567890', 'tax_number_hash' => hash('sha256', 'vn'.$office), 'city' => 'Osmaniye', 'district' => 'Merkez', 'business_phone' => '03220000000', 'address' => 'Adres', 'approval_status' => 'approved']);

        return $user->refresh();
    }

    private function member(string $first, string $last, string $phone, array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'role' => UserRole::INDIVIDUAL, 'account_status' => AccountStatus::ACTIVE, 'email_verified_at' => now(),
            'phone_verified_at' => now(), 'first_name' => $first, 'last_name' => $last, 'name' => $first.' '.$last, 'phone' => $phone,
            'identity_number' => '10000000146', 'identity_number_hash' => hash('sha256', $first.$last.$phone),
        ] + $this->address(), $attributes));
    }

    /** @return array{city: string, district: string, neighborhood: string} Adres verisinden geçerli bir kayıt. */
    private function address(): array
    {
        $city = array_key_first(\App\Services\TurkeyAddressService::getCities());
        $district = array_key_first(\App\Services\TurkeyAddressService::getDistricts($city));
        $neighborhood = array_key_first(\App\Services\TurkeyAddressService::getNeighborhoods($city, $district));

        return ['city' => $city, 'district' => $district, 'neighborhood' => $neighborhood];
    }

    private function directAssign(User $member, User $business): User
    {
        return $this->service->directAssign($this->admin, $member, $business);
    }

    private function roleOptions(User $record): array
    {
        return Livewire::test(EditUser::class, ['record' => $record->getRouteKey()])
            ->instance()->form->getComponent('data.role')->getOptions();
    }

    private function prepareListing(array $data): array
    {
        $page = new class extends CreateListing
        {
            public function prepare(array $data): array
            {
                return $this->mutateFormDataBeforeCreate($data);
            }
        };

        return $page->prepare($data);
    }
}
