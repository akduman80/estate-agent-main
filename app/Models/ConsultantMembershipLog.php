<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Danışman atama, çıkarma, ayrılma ve taşıma kayıtları. Yalnız admin görür; kayıtlar değiştirilmez. */
class ConsultantMembershipLog extends Model
{
    public const UPDATED_AT = null;

    public const ACTIONS = [
        'assigned' => 'Doğrudan atandı',
        'accepted' => 'Talebi kabul etti',
        'rejected' => 'Talebi reddetti',
        'transferred' => 'Başka işletmeye taşındı',
        'removed' => 'İşletmeden çıkarıldı',
        'left' => 'İşletmeden ayrıldı',
        'migrated' => 'Ziyade Emlak yapısına taşındı',
    ];

    protected $fillable = [
        'consultant_id', 'business_id', 'previous_business_id', 'actor_id', 'consultant_request_id',
        'action', 'consultant_name', 'business_name', 'actor_name', 'note', 'created_at',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function consultant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'consultant_id');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(User::class, 'business_id');
    }

    public function previousBusiness(): BelongsTo
    {
        return $this->belongsTo(User::class, 'previous_business_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }
}
