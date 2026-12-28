<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Models\AgentConsultant;
use App\Models\ConsultantMembershipLog;
use App\Models\ConsultantRequest;
use App\Models\User;
use App\Notifications\ConsultantMembershipMail;
use App\Support\ConsultantIdentity;
use Filament\Notifications\Actions\Action as NotificationAction;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Danışman üyeliğinin tek kuralı: bir danışman aynı anda yalnız bir işletmeye bağlıdır.
 * - Admin / supervisor: bireysel üyeyi doğrudan danışman yapar veya danışmanı başka işletmeye taşır.
 * - Emlak işletmesi: yalnız talep gönderir; üye kabul ederse danışman olur.
 * - İşletme kendi danışmanını çıkarabilir, danışman ayrılabilir; hesap silinmez, üyelik Bireysel'e döner.
 * İlanlara dokunulmaz: ilan sahibi işletmedir, yayın/EİDS/süre alanları değişmez.
 */
class ConsultantMembershipService
{
    public const REQUEST_SENT_MESSAGE = 'Bilgiler kayıtlı ve uygun bir üyeyle eşleşiyorsa talep gönderildi.';

    /** @return array<int, string> Ziyade Emlak ilk sırada, ardından aktif emlak işletmeleri. */
    public static function businessOptions(): array
    {
        $options = [];
        if ($ziyade = User::ziyadeBusinessAccount()) {
            $options[$ziyade->id] = $ziyade->businessDisplayName();
        }

        User::query()->with('businessProfile')
            ->where('role', UserRole::AGENT->value)
            ->where('account_status', AccountStatus::ACTIVE->value)
            ->get()
            ->sortBy(fn (User $user): string => mb_strtolower($user->businessDisplayName()))
            ->each(function (User $user) use (&$options): void {
                $options[$user->id] = $user->businessDisplayName();
            });

        return $options;
    }

    /** Admin veya supervisor bireysel üyeyi danışman yapar ya da mevcut danışmanı başka işletmeye taşır. */
    public function directAssign(User $actor, User $member, User $business): User
    {
        abort_unless($actor->role === UserRole::SUPERVISOR && $actor->isActive(), 403);
        $this->assertBusiness($business);

        $previous = null;
        $result = DB::transaction(function () use ($actor, $member, $business, &$previous): ?User {
            $member = User::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();

            if (! in_array($member->role, [UserRole::INDIVIDUAL, UserRole::CONSULTANT], true)) {
                throw ValidationException::withMessages([
                    'role' => 'Admin, supervisor, editör ve emlak işletmesi hesapları danışmana çevrilemez. Yalnız Bireysel üyeler danışman yapılabilir.',
                ]);
            }

            $activeLinks = AgentConsultant::query()->where('consultant_id', $member->id)->where('status', 'active')->lockForUpdate()->get();
            if ($member->role === UserRole::CONSULTANT && $activeLinks->count() === 1 && (int) $activeLinks->first()->agent_id === $business->id) {
                return null; // Zaten bu işletmenin danışmanı.
            }

            $this->assertCapacity($business);
            $previous = $activeLinks->first()?->agent;
            $this->revokeLinks($activeLinks);
            $member->forceFill(['role' => UserRole::CONSULTANT])->save();
            $this->activateLink($business, $member);
            $this->log($previous ? 'transferred' : 'assigned', $member, $business, $actor, $previous);

            return $member->refresh();
        });

        if (! $result) {
            return $member->refresh();
        }

        $name = $business->businessDisplayName();
        $this->notify($result, 'Danışman olarak atandınız', "{$name} işletmesine danışman olarak bağlandınız.");
        $this->notify($business, 'Yeni danışman bağlandı', "{$result->name} işletmenize danışman olarak bağlandı.");
        if ($previous && $previous->id !== $business->id) {
            $this->notify($previous, 'Danışmanınız ayrıldı', "{$result->name} artık işletmenize bağlı değil.");
        }

        return $result;
    }

    /** İşletme kendi danışmanını, admin/supervisor herhangi bir danışmanı işletmesinden çıkarır. */
    public function remove(User $actor, User $consultant, ?int $businessId = null): void
    {
        if ($actor->role === UserRole::AGENT) {
            $businessId = $actor->id;
        } elseif ($actor->role === UserRole::SUPERVISOR) {
            $businessId ??= $consultant->activeBusiness()?->id;
        } else {
            abort(403);
        }

        abort_unless($actor->isActive() && $businessId && $consultant->isActiveConsultantOf($businessId), 404);
        $business = User::findOrFail($businessId);

        DB::transaction(function () use ($actor, $consultant, $business): void {
            $this->detach($consultant, $business);
            $this->log('removed', $consultant, null, $actor, $business);
        });

        $name = $business->businessDisplayName();
        $this->notify($consultant, 'İşletme bağlantınız kaldırıldı', "{$name} işletmesiyle danışman bağlantınız kaldırıldı. Üyeliğiniz Bireysel olarak devam ediyor.");
        if ($actor->id !== $business->id) {
            $this->notify($business, 'Danışman çıkarıldı', "{$consultant->name} işletmenizden çıkarıldı.");
        }
    }

    /** Danışman kendi isteğiyle işletmesinden ayrılır. */
    public function leave(User $consultant): void
    {
        abort_unless($consultant->role === UserRole::CONSULTANT, 403);
        $business = $consultant->activeBusiness();
        abort_unless($business !== null, 404);

        DB::transaction(function () use ($consultant, $business): void {
            $this->detach($consultant, $business);
            $this->log('left', $consultant, null, $consultant, $business);
        });

        $this->notify($business, 'Danışmanınız ayrıldı', "{$consultant->name} işletmenizden ayrıldı. İlanları işletmenizde kalır.");
    }

    /** Emlak işletmesi talep gönderir. Sonuç ne olursa olsun aynı mesaj döner; üye bilgisi gösterilmez. */
    public function sendRequest(User $business, array $data): string
    {
        abort_unless($business->role === UserRole::AGENT && $business->isActive(), 403);

        $data = Validator::make($data, [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:32'],
        ], [], ['first_name' => 'Ad', 'last_name' => 'Soyad', 'phone' => 'Telefon'])->validate();

        $phone = ConsultantIdentity::phone($data['phone']);
        if (! ConsultantIdentity::isValidMobile($phone)) {
            throw ValidationException::withMessages(['phone' => 'Geçerli bir cep telefonu girin (ör. 0530 123 45 67).']);
        }

        $request = DB::transaction(function () use ($business, $data, $phone): ConsultantRequest {
            User::query()->whereKey($business->id)->lockForUpdate()->first();

            $today = ConsultantRequest::query()->where('business_id', $business->id)->where('created_at', '>=', now()->startOfDay())->count();
            if ($today >= (int) config('consultants.daily_request_limit', 10)) {
                throw ValidationException::withMessages(['phone' => 'Günlük talep sınırına ulaştınız (günde en fazla '.config('consultants.daily_request_limit', 10).' talep).']);
            }

            $duplicate = ConsultantRequest::query()->where('business_id', $business->id)->where('phone_normalized', $phone)
                ->where('status', ConsultantRequest::PENDING)->where('expires_at', '>', now())->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['phone' => 'Bu telefon numarası için bekleyen bir talebiniz zaten var.']);
            }

            $this->assertCapacity($business);

            return ConsultantRequest::create([
                'public_id' => (string) Str::uuid(),
                'business_id' => $business->id,
                'requested_by_id' => $business->id,
                'target_user_id' => $this->matchMember($data['first_name'], $data['last_name'], $phone)?->id,
                'first_name' => trim($data['first_name']),
                'last_name' => trim($data['last_name']),
                'phone' => trim($data['phone']),
                'phone_normalized' => $phone,
                'status' => ConsultantRequest::PENDING,
                'expires_at' => now()->addDays((int) config('consultants.request_days', 7)),
            ]);
        });

        if ($target = $request->targetUser) {
            $name = $business->businessDisplayName();
            $url = route('consultant-requests.show', $request);
            $this->notify(
                $target,
                'Danışmanlık talebi: '.$name,
                "{$name} sizi danışmanı olarak eklemek istiyor. Talep 7 gün geçerlidir.",
                [['accept', 'Kabul et', $url.'?yanit=kabul'], ['reject', 'Reddet', $url.'?yanit=ret']],
            );
        }

        return self::REQUEST_SENT_MESSAGE;
    }

    public function cancelRequest(User $business, ConsultantRequest $request): void
    {
        abort_unless((int) $request->business_id === $business->id, 404);
        DB::transaction(function () use ($request): void {
            $request = ConsultantRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! $request->isOpen()) {
                throw ValidationException::withMessages(['request' => 'Yalnız bekleyen talepler iptal edilebilir.']);
            }
            $request->forceFill(['status' => ConsultantRequest::CANCELLED, 'responded_at' => now()])->save();
        });
    }

    /** Yalnız talebin gönderildiği üye, giriş yapmış hâlde kabul eder. */
    public function accept(User $member, ConsultantRequest $request): void
    {
        $business = DB::transaction(function () use ($member, $request): User {
            $request = ConsultantRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $request->target_user_id === $member->id, 404);
            if (! $request->isOpen()) {
                throw ValidationException::withMessages(['request' => 'Bu talep artık geçerli değil; iptal edilmiş veya süresi dolmuş.']);
            }

            $member = User::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();
            $hasActiveLink = AgentConsultant::query()->where('consultant_id', $member->id)->where('status', 'active')->lockForUpdate()->exists();
            if ($member->role !== UserRole::INDIVIDUAL || $hasActiveLink) {
                throw ValidationException::withMessages(['request' => $member->role === UserRole::CONSULTANT || $hasActiveLink
                    ? 'Zaten bir işletmeye bağlı danışmansınız. Yeni talebi kabul etmek için önce mevcut işletmenizden ayrılın.'
                    : 'Hesabınız danışman olmaya uygun değil. Yalnız Bireysel üyeler danışman olabilir.']);
            }

            $business = User::query()->whereKey($request->business_id)->firstOrFail();
            if ($business->role !== UserRole::AGENT || ! $business->isActive()) {
                throw ValidationException::withMessages(['request' => 'Talebi gönderen işletme artık danışman ekleyemiyor.']);
            }
            $this->assertCapacity($business);

            $member->forceFill(['role' => UserRole::CONSULTANT])->save();
            $this->activateLink($business, $member);
            $request->forceFill(['status' => ConsultantRequest::ACCEPTED, 'responded_at' => now()])->save();
            ConsultantRequest::query()->where('target_user_id', $member->id)->where('status', ConsultantRequest::PENDING)
                ->whereKeyNot($request->id)->update(['status' => ConsultantRequest::CLOSED, 'responded_at' => now(), 'updated_at' => now()]);
            $this->log('accepted', $member, $business, $member, null, $request);

            return $business;
        });

        $this->notify($business, 'Danışmanlık talebiniz kabul edildi', "{$request->first_name} {$request->last_name} talebinizi kabul etti ve işletmenize danışman olarak bağlandı.");
    }

    public function reject(User $member, ConsultantRequest $request): void
    {
        $request = DB::transaction(function () use ($member, $request): ConsultantRequest {
            $request = ConsultantRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $request->target_user_id === $member->id, 404);
            if (! $request->isOpen()) {
                throw ValidationException::withMessages(['request' => 'Bu talep artık geçerli değil; iptal edilmiş veya süresi dolmuş.']);
            }
            $request->forceFill(['status' => ConsultantRequest::REJECTED, 'responded_at' => now()])->save();
            $this->log('rejected', $member, $request->business, $member, null, $request);

            return $request;
        });

        $this->notify($request->business, 'Danışmanlık talebiniz reddedildi', "{$request->first_name} {$request->last_name} için gönderdiğiniz talep reddedildi.");
    }

    /** Süresi dolan bekleyen talepleri işaretler (eşleşen ve eşleşmeyen aynı şekilde). */
    public function expireRequests(): int
    {
        return ConsultantRequest::query()->where('status', ConsultantRequest::PENDING)->where('expires_at', '<=', now())
            ->update(['status' => ConsultantRequest::EXPIRED, 'updated_at' => now()]);
    }

    /** Ad, soyad ve telefonu eşleşen, telefonu doğrulanmış tek aktif Bireysel üye. */
    public function matchMember(string $firstName, string $lastName, string $normalizedPhone): ?User
    {
        $first = ConsultantIdentity::name($firstName);
        $last = ConsultantIdentity::name($lastName);

        $matches = User::query()
            ->where('role', UserRole::INDIVIDUAL->value)
            ->where('account_status', AccountStatus::ACTIVE->value)
            ->whereNotNull('phone_verified_at')
            ->where('phone', 'like', '%'.substr($normalizedPhone, -7).'%')
            ->get()
            ->filter(fn (User $user): bool => ConsultantIdentity::phone($user->phone) === $normalizedPhone
                && ConsultantIdentity::name($user->first_name) === $first
                && ConsultantIdentity::name($user->last_name) === $last);

        return $matches->count() === 1 ? $matches->first() : null;
    }

    public function log(string $action, ?User $consultant, ?User $business, ?User $actor, ?User $previous = null, ?ConsultantRequest $request = null, ?string $note = null): ConsultantMembershipLog
    {
        return ConsultantMembershipLog::create([
            'action' => $action,
            'consultant_id' => $consultant?->id,
            'consultant_name' => $consultant?->name,
            'business_id' => $business?->id,
            'business_name' => $business?->businessDisplayName(),
            'previous_business_id' => $previous?->id,
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name,
            'consultant_request_id' => $request?->id,
            'note' => $note ?? ($previous ? 'Önceki işletme: '.$previous->businessDisplayName() : null),
            'created_at' => now(),
        ]);
    }

    private function assertBusiness(User $business): void
    {
        $ok = $business->isActive() && ($business->role === UserRole::AGENT
            || ($business->role === UserRole::SUPERVISOR && $business->id === User::ziyadeBusinessAccount()?->id));

        if (! $ok) {
            throw ValidationException::withMessages(['consultant_business_id' => 'Geçerli bir emlak işletmesi seçin.']);
        }
    }

    /** Mevcut kural korunur: emlak işletmesi en fazla 3 aktif danışman; Ziyade Emlak sınırsız. */
    private function assertCapacity(User $business): void
    {
        if ($business->role !== UserRole::AGENT) {
            return;
        }

        $count = AgentConsultant::query()->where('agent_id', $business->id)->where('status', 'active')->lockForUpdate()->count();
        if ($count >= AgentConsultantService::MAX_ACTIVE_CONSULTANTS) {
            throw ValidationException::withMessages(['consultant_business_id' => 'Bir emlak işletmesi en fazla '.AgentConsultantService::MAX_ACTIVE_CONSULTANTS.' aktif danışmana sahip olabilir.']);
        }
    }

    private function activateLink(User $business, User $consultant): void
    {
        AgentConsultant::updateOrCreate(
            ['agent_id' => $business->id, 'consultant_id' => $consultant->id],
            ['status' => 'active', 'assigned_at' => now(), 'revoked_at' => null],
        );
    }

    private function revokeLinks($links): void
    {
        foreach ($links as $link) {
            $link->update(['status' => 'revoked', 'revoked_at' => now()]);
        }
    }

    /** Bağlantıyı kaldırır; başka aktif bağlantısı kalmayan danışman Bireysel'e döner. Hesap ve ilanlar silinmez. */
    private function detach(User $consultant, User $business): void
    {
        $consultant = User::query()->whereKey($consultant->id)->lockForUpdate()->firstOrFail();
        $this->revokeLinks(AgentConsultant::query()->where('consultant_id', $consultant->id)->where('agent_id', $business->id)
            ->where('status', 'active')->lockForUpdate()->get());

        $stillLinked = AgentConsultant::query()->where('consultant_id', $consultant->id)->where('status', 'active')->exists();
        if (! $stillLinked && $consultant->role === UserRole::CONSULTANT) {
            $consultant->forceFill(['role' => UserRole::INDIVIDUAL])->save();
        }
    }

    /**
     * Site içi (panel zil simgesi) bildirim ve e-posta.
     *
     * @param  array<int, array{0: string, 1: string, 2: string}>  $actions  [ad, etiket, adres]
     */
    private function notify(?User $user, string $title, string $body, array $actions = []): void
    {
        if (! $user) {
            return;
        }

        FilamentNotification::make()->title($title)->body($body)
            ->actions(array_map(fn (array $a) => NotificationAction::make($a[0])->label($a[1])->url($a[2])->button(), $actions))
            ->sendToDatabase($user);

        rescue(fn () => $user->notify(new ConsultantMembershipMail(
            kind: Str::slug($title),
            subject: $title,
            lines: [$body],
            action: isset($actions[0]) ? [$actions[0][1], $actions[0][2]] : null,
            secondary: isset($actions[1]) ? [$actions[1][1], $actions[1][2]] : null,
        )));
    }
}
