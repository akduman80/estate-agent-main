<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\BusinessApprovalStatus;
use App\Enums\UserRole;
use App\Models\AgentConsultant;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ListingLifecycleService
{
    public function isInitialized(): bool
    {
        return DB::table('listing_lifecycle_state')->where('id', 1)->whereNotNull('activated_at')->exists();
    }

    public function isExempt(Listing $listing): bool
    {
        return in_array((int) $listing->user_id, config('listings.exempt_owner_ids', []), true)
            || ($listing->business_profile_id !== null && in_array((int) $listing->business_profile_id, config('listings.exempt_office_ids', []), true))
            || $this->ownerIsZiyade($listing);
    }

    /**
     * Ziyade Emlak ilanları süresizdir: supervisor hesaplarının ilanları ve Ziyade danışmanlarının
     * girdiği ilanlar (bu ilanların sahibi her zaman bir supervisor hesabıdır).
     */
    public function ownerIsZiyade(Listing $listing): bool
    {
        if (! $listing->user_id) {
            return false;
        }
        $owner = $listing->relationLoaded('user') && ! $listing->isDirty('user_id')
            ? $listing->user
            : User::query()->select(['id', 'role'])->find($listing->user_id);

        return $owner?->role === UserRole::SUPERVISOR;
    }

    public function eligible(Builder $query): Builder
    {
        return $query->whereNotIn('user_id', config('listings.exempt_owner_ids', []))
            ->whereNotIn('user_id', User::query()->where('role', UserRole::SUPERVISOR->value)->select('id'))
            ->where(fn (Builder $q) => $q->whereNull('business_profile_id')->orWhereNotIn('business_profile_id', config('listings.exempt_office_ids', [])));
    }

    public function canManage(Listing $listing, User $user): bool
    {
        if ((int) $listing->user_id === (int) $user->id) {
            return true;
        }

        // Danışman: kendisine atanmış ilan; atama yoksa kendi girdiği ilan. Bağlı olduğu hesapla aktif ilişki şart.
        $ownsWork = (int) $listing->assigned_consultant_id === (int) $user->id
            || ($listing->assigned_consultant_id === null && (int) $listing->created_by_id === (int) $user->id);

        return $user->role === UserRole::CONSULTANT
            && $ownsWork
            && AgentConsultant::where('agent_id', $listing->user_id)->where('consultant_id', $user->id)->where('status', 'active')->exists();
    }

    public function canRenew(Listing $listing, User $user): bool
    {
        return $this->canManage($listing, $user) && ! $this->isExempt($listing)
            && $listing->published_at !== null
            && (($listing->publication_status === 'approved' && $listing->is_active)
                || ($listing->publication_status === 'expired' && $listing->expired_at !== null));
    }

    public function renew(Listing $listing, User $actor): Listing
    {
        return DB::transaction(function () use ($listing, $actor): Listing {
            $current = Listing::whereKey($listing->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->canManage($current, $actor), 403);
            if (! $this->isInitialized() || ! $this->canRenew($current, $actor)) {
                throw ValidationException::withMessages(['listing' => 'Bu ilan yenilenebilir durumda değil.']);
            }
            if ($current->expired_at && $current->expired_at->copy()->addDays(config('listings.renewal_grace_days'))->lte(now())) {
                throw ValidationException::withMessages(['listing' => 'İlanın 10 günlük yenileme süresi dolmuş.']);
            }
            $owner = $current->user;
            if ($actor->account_status !== AccountStatus::ACTIVE || ! $actor->email_verified_at
                || $owner?->account_status !== AccountStatus::ACTIVE || ! $owner?->email_verified_at
                || ($owner->role === UserRole::AGENT && $owner->businessProfile?->approval_status !== BusinessApprovalStatus::APPROVED)) {
                throw ValidationException::withMessages(['listing' => 'Yenileme için aktif ve onaylı hesap gereklidir.']);
            }
            // Read existing authorization; do not call or alter the EIDS integration.
            if (! $current->eids_exempt && ($current->eids_status !== 'verified'
                || ($owner->role !== UserRole::SUPERVISOR && ! $owner->hasValidEidsIdentity())
                || $current->eidsVerification?->expires_at?->lte(now()))) {
                throw ValidationException::withMessages(['listing' => 'Geçerli EİDS yetkisi gerekiyor. Mevcut ilan doğrulama akışını kullanın.']);
            }
            // Serializes renewals of two expired listings competing for the last slot.
            User::whereKey($owner->id)->lockForUpdate()->firstOrFail();
            if (! ($current->is_active && $current->publication_status === 'approved')) {
                app(ListingQuotaService::class)->assertAvailable($owner);
            }
            $current->forceFill([
                'publication_status' => 'approved', 'is_active' => true,
                'renewed_at' => now(), 'expires_at' => now()->addDays(config('listings.publication_days')),
                'expired_at' => null, 'renew_count' => $current->renew_count + 1,
            ])->save();

            return $current->refresh();
        });
    }

    public function remainingDays(Listing $listing): ?int
    {
        return $listing->expires_at ? max(0, (int) ceil(now()->diffInDays($listing->expires_at, false))) : null;
    }

    public function graceDays(Listing $listing): int
    {
        return $listing->expired_at
            ? max(0, (int) ceil(now()->diffInDays($listing->expired_at->copy()->addDays(config('listings.renewal_grace_days')), false)))
            : 0;
    }
}
