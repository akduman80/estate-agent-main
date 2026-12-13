<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsappStatusShare extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'listing_id', 'scheduled_at', 'position', 'shared_at',
        'shared_on', 'slot', 'is_test', 'status', 'provider_id', 'error_code', 'created_at', 'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'shared_at' => 'datetime',
            'shared_on' => 'date',
            'created_at' => 'datetime',
            'is_test' => 'boolean',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}
