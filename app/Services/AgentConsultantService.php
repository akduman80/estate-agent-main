<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Models\AgentConsultant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AgentConsultantService
{
    public const MAX_ACTIVE_CONSULTANTS = 3;

    public function create(User $agent, array $data): User
    {
        // Ziyade Emlak (supervisor) de danışman ekleyebilir; Ziyade Emlak için danışman sayısı sınırı yoktur.
        $isZiyade = $agent->role === UserRole::SUPERVISOR;
        abort_unless(($agent->role === UserRole::AGENT || $isZiyade) && $agent->isActive(), 403);

        return DB::transaction(function () use ($agent, $data, $isZiyade): User {
            $activeCount = AgentConsultant::query()->where('agent_id', $agent->id)->where('status', 'active')->lockForUpdate()->count();
            if (! $isZiyade && $activeCount >= self::MAX_ACTIVE_CONSULTANTS) {
                throw ValidationException::withMessages(['consultant' => 'Bir agent en fazla 3 aktif danışman ekleyebilir.']);
            }

            $email = mb_strtolower(trim((string) ($data['email'] ?? '')));
            if (User::query()->where('email', $email)->exists()) {
                throw ValidationException::withMessages(['email' => 'Bu e-posta adresi zaten kayıtlı.']);
            }

            $consultant = User::create([
                'name' => trim($data['first_name'].' '.$data['last_name']),
                'first_name' => trim($data['first_name']),
                'last_name' => trim($data['last_name']),
                'title' => $isZiyade ? (trim((string) ($data['title'] ?? '')) ?: null) : null,
                'photo_path' => $isZiyade ? ($data['photo_path'] ?? null) : null,
                'email' => $email,
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'role' => UserRole::CONSULTANT,
                'account_status' => AccountStatus::ACTIVE,
                'email_verified_at' => now(),
            ]);

            AgentConsultant::create([
                'agent_id' => $agent->id,
                'consultant_id' => $consultant->id,
                'status' => 'active',
                'assigned_at' => now(),
            ]);

            return $consultant;
        });
    }

    /**
     * Mevcut bireysel üyeyi Ziyade Emlak danışmanı yapar. Güvenlik için yalnız ilanı ve işletme kaydı
     * olmayan aktif bireysel üyeler dönüştürülür; giriş bilgileri (e-posta/şifre/telefon) aynen kalır.
     */
    public function promoteMemberToZiyade(User $supervisor, User $member, ?string $title = null): User
    {
        abort_unless($supervisor->role === UserRole::SUPERVISOR && $supervisor->isActive(), 403);

        return DB::transaction(function () use ($supervisor, $member, $title): User {
            $member = User::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();
            if (! static::promotableMembers()->whereKey($member->id)->exists()) {
                throw ValidationException::withMessages(['member' => 'Yalnızca ilanı ve işletme kaydı olmayan aktif bireysel üyeler danışman yapılabilir.']);
            }

            $member->forceFill([
                'role' => UserRole::CONSULTANT,
                'title' => trim((string) $title) ?: $member->title,
            ])->save();

            AgentConsultant::updateOrCreate(
                ['agent_id' => $supervisor->id, 'consultant_id' => $member->id],
                ['status' => 'active', 'assigned_at' => now(), 'revoked_at' => null],
            );

            return $member->refresh();
        });
    }

    public static function promotableMembers()
    {
        return User::query()
            ->where('role', UserRole::INDIVIDUAL->value)
            ->where('account_status', AccountStatus::ACTIVE->value)
            ->whereDoesntHave('listings')
            ->whereDoesntHave('businessProfile');
    }

    /** Yalnız Ziyade Emlak ilanlarına (sahibi supervisor) Ziyade Emlak danışmanı atanabilir. */
    public function guardListingAssignment(\App\Models\Listing $listing): void
    {
        if (! $listing->isDirty('assigned_consultant_id') || $listing->assigned_consultant_id === null) {
            return;
        }

        $consultant = User::find($listing->assigned_consultant_id);
        if (! $listing->isZiyadeListing() || ! $consultant?->isZiyadeConsultant()) {
            throw ValidationException::withMessages([
                'assigned_consultant_id' => 'Yalnızca Ziyade Emlak ilanlarına Ziyade Emlak danışmanı atanabilir.',
            ]);
        }
    }

    public function canWorkFor(User $consultant, User $agent): bool
    {
        return $consultant->role === UserRole::CONSULTANT
            && $agent->role === UserRole::AGENT
            && $agent->isActive()
            && AgentConsultant::query()
                ->where('agent_id', $agent->id)
                ->where('consultant_id', $consultant->id)
                ->where('status', 'active')
                ->exists();
    }

    public function assign(User $agent, User $consultant): AgentConsultant
    {
        abort_unless($agent->role === UserRole::AGENT && $consultant->role === UserRole::CONSULTANT, 403);

        return DB::transaction(function () use ($agent, $consultant): AgentConsultant {
            $existing = AgentConsultant::query()
                ->where('agent_id', $agent->id)
                ->where('consultant_id', $consultant->id)
                ->lockForUpdate()
                ->first();

            if ($existing?->status === 'active') {
                throw ValidationException::withMessages(['consultant' => 'Bu danışman zaten bu agent’a bağlı.']);
            }

            $count = AgentConsultant::query()->where('agent_id', $agent->id)->where('status', 'active')->lockForUpdate()->count();
            if ($count >= self::MAX_ACTIVE_CONSULTANTS) {
                throw ValidationException::withMessages(['agent' => 'Bir agent en fazla 3 aktif danışmana sahip olabilir.']);
            }

            return AgentConsultant::updateOrCreate(
                ['agent_id' => $agent->id, 'consultant_id' => $consultant->id],
                ['status' => 'active', 'assigned_at' => now(), 'revoked_at' => null],
            );
        });
    }
}
