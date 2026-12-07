<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Emlak işletmesinin bireysel üyeye gönderdiği danışmanlık talebi. target_user_id işletmeye gösterilmez. */
class ConsultantRequest extends Model
{
    public const PENDING = 'pending';

    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    public const EXPIRED = 'expired';

    /** Üye başka bir işletmenin talebini kabul ettiği için kapandı. */
    public const CLOSED = 'closed';

    protected $fillable = [
        'public_id', 'business_id', 'requested_by_id', 'target_user_id', 'first_name', 'last_name',
        'phone', 'phone_normalized', 'status', 'expires_at', 'responded_at',
    ];

    protected $hidden = ['target_user_id'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'responded_at' => 'datetime'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(User::class, 'business_id');
    }

    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    public function isOpen(): bool
    {
        return $this->status === self::PENDING && $this->expires_at->isFuture();
    }

    /** Süresi dolmuş ama henüz zamanlanmış görevle işaretlenmemiş talep de "doldu" görünür. */
    public function effectiveStatus(): string
    {
        return $this->status === self::PENDING && ! $this->expires_at->isFuture() ? self::EXPIRED : $this->status;
    }

    public function statusLabel(): string
    {
        return match ($this->effectiveStatus()) {
            self::PENDING => 'Bekliyor',
            self::ACCEPTED => 'Kabul edildi',
            self::REJECTED => 'Reddedildi',
            self::CANCELLED => 'İptal edildi',
            self::EXPIRED => 'Süresi doldu',
            self::CLOSED => 'Kapandı',
            default => $this->status,
        };
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
