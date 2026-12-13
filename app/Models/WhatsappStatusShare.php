<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsappStatusShare extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['shared_on' => 'date', 'is_test' => 'boolean'];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}
