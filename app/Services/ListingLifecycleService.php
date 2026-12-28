<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\BusinessApprovalStatus;
use App\Enums\UserRole;
use App\Models\AgentConsultant;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ListingLifecycleService
{
    public const EXPIRY_WARNING_DAYS = 3;

    public const DELETION_WARNING_DAYS = 2;

    public const NOTICES = [
        'before_expiry' => 'Süre 3 gün sonra doluyor', 'expired' => 'Yayından kalktı', 'before_deletion' => '2 gün sonra silinecek',
    ];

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
            if ($this->deletesAt($current)?->lte(now())) {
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
        $deletesAt = $this->deletesAt($listing);

        return $deletesAt ? max(0, (int) ceil(now()->diffInDays($deletesAt, false))) : 0;
    }

    /**
     * Uyarının GERÇEKTEN gönderildiği an; gitmediyse null. Kayıt yalnız başarılı gönderimden sonra yazılır.
     * Önceki yayın döneminden kalan kayıt yeni dönem için sayılmaz.
     */
    public function noticeSentAt(Listing $listing, string $kind): ?Carbon
    {
        $sentAt = DB::table('listing_lifecycle_notices')
            ->where(['listing_id' => $listing->id, 'cycle' => $listing->renew_count, 'kind' => $kind])->value('sent_at');
        $periodStart = $kind === 'before_expiry'
            ? $listing->expires_at?->copy()->subDays((int) config('listings.publication_days'))
            : $listing->expired_at;

        return $sentAt && $periodStart && Carbon::parse($sentAt)->gte($periodStart) ? Carbon::parse($sentAt) : null;
    }

    /**
     * Silinebileceği en erken an: "yayından kalktı" uyarısı gittikten 10 gün, "2 gün sonra silinecek" uyarısı
     * gittikten 2 gün sonra. Uyarılar gitmedikçe bu tarih ileri kayar.
     */
    public function deletesAt(Listing $listing): ?Carbon
    {
        if (! $listing->expired_at) {
            return null;
        }
        $graceEnds = ($this->noticeSentAt($listing, 'expired') ?? now())->copy()->addDays((int) config('listings.renewal_grace_days'));
        $lastWarningEnds = ($this->noticeSentAt($listing, 'before_deletion') ?? now())->copy()->addDays(self::DELETION_WARNING_DAYS);

        return $graceEnds->max($lastWarningEnds);
    }

    public function mayDelete(Listing $listing): bool
    {
        return $listing->publication_status === 'expired' && $listing->expired_at !== null && ! $this->isExempt($listing)
            && $this->noticeSentAt($listing, 'expired') !== null && $this->noticeSentAt($listing, 'before_deletion') !== null
            && $this->deletesAt($listing)->lte(now());
    }

    /** Bitişine 3 gün kalan veya bitişi geçmiş, yayındaki ilanlar. */
    public function nearingExpiry(): Builder
    {
        return $this->eligible(Listing::where('publication_status', 'approved')->where('is_active', true))
            ->whereNotNull('expires_at')->where('expires_at', '<=', now()->addDays(self::EXPIRY_WARNING_DAYS));
    }

    /** Sitenin süresi dolduğu için kapatılmış ilanlar (EİDS'in kapattıklarında expired_at boştur). */
    public function expired(): Builder
    {
        return $this->eligible(Listing::where('publication_status', 'expired'))->whereNotNull('expired_at');
    }

    /** EİDS yetkisi bitmiş ilanı EİDS süre takibi kapatır; sitenin süresi onu yayında tutmaz. */
    public function eidsEnded(Listing $listing): bool
    {
        return ! $listing->eids_exempt && (bool) $listing->eidsVerification?->expires_at?->lte(now());
    }

    /** Sırası gelmiş ama gitmemiş uyarı türü. */
    public function missingNotice(Listing $listing): ?string
    {
        if ($listing->publication_status === 'approved') {
            return $listing->expires_at && ! $this->eidsEnded($listing) && ! $this->noticeSentAt($listing, 'before_expiry') ? 'before_expiry' : null;
        }
        if (! $sentAt = $this->noticeSentAt($listing, 'expired')) {
            return 'expired';
        }
        $warnFrom = $sentAt->copy()->addDays((int) config('listings.renewal_grace_days') - self::DELETION_WARNING_DAYS);

        return $warnFrom->lte(now()) && ! $this->noticeSentAt($listing, 'before_deletion') ? 'before_deletion' : null;
    }
}
