<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsappStatusShare extends Model
{
    public $timestamps = false;

    protected $fillable = ['listing_id', 'scheduled_at', 'position', 'shared_at'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'shared_at' => 'datetime'];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}
