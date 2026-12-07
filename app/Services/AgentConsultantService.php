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

    /**
     * Eski hesap açarak danışman ekleme. Arayüzden kaldırıldı (yeni danışmanlar yalnız Bireysel üyelikten
     * gelir: ConsultantMembershipService); mevcut kayıtlar ve testler için korunur.
     */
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
     * İlana yalnız ilan sahibi işletmenin aktif danışmanı atanabilir: Ziyade Emlak ilanına Ziyade Emlak
     * danışmanı, emlak işletmesi ilanına o işletmenin danışmanı. Bireysel ilanlara danışman atanmaz.
     */
    public function guardListingAssignment(\App\Models\Listing $listing): void
    {
        if (! $listing->isDirty('assigned_consultant_id') || $listing->assigned_consultant_id === null) {
            return;
        }

        $consultant = User::find($listing->assigned_consultant_id);
        $allowed = $listing->isZiyadeListing()
            ? (bool) $consultant?->isZiyadeConsultant()
            : (bool) $consultant?->isActiveConsultantOf((int) $listing->user_id);

        if (! $allowed) {
            throw ValidationException::withMessages([
                'assigned_consultant_id' => 'İlana yalnızca ilan sahibi işletmenin danışmanı atanabilir.',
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
}
