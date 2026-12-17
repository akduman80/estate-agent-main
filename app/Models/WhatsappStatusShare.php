<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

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

    public function recordMetrics(array $metrics): void
    {
        try {
            $path = Storage::disk('local')->path($this->metricsPath());
            // Zamanlayıcı (dağıtım kullanıcısı) ve panel (www-data) aynı dosyalara yazar: grup yazabilir olmalı.
            File::ensureDirectoryExists(dirname($path), 02775);
            File::replace($path, json_encode($metrics, JSON_THROW_ON_ERROR), 0660);
        } catch (\Throwable $exception) {
            Log::warning('WhatsApp listing status metrics could not be saved', [
                'share_id' => $this->id,
                'error_type' => class_basename($exception),
            ]);
        }
    }

    public function metrics(): array
    {
        $storage = Storage::disk('local');

        return $storage->json($this->metricsPath())
            ?? $storage->json('whatsapp-listing-status-metrics/'.$this->id.'.json')
            ?? [];
    }

    public function targetDigest(string $jid): string
    {
        return hash_hmac('sha256', 'whatsapp-status-target:'.$this->id.':'.$jid, (string) config('app.key'));
    }

    private function metricsPath(): string
    {
        return 'whatsapp-status-audits/'.$this->id.'.json';
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}
