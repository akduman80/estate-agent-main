<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SahibindenImportLink extends Model
{
    protected $fillable = ['external_id', 'listing_id', 'actor_id', 'advisor', 'source_payload', 'audit_path'];

    protected $hidden = ['source_payload'];

    protected function casts(): array
    {
        return ['source_payload' => 'encrypted:array'];
    }
}
