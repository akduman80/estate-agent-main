<?php

namespace App\Console\Commands;

use App\Models\Listing;
use App\Models\WhatsappStatusShare;
use App\Services\WhatsappStatusQueue;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class PrepareWhatsappStatus extends Command
{
    protected $signature = 'whatsapp-status:prepare
        {--record-shared= : WhatsApp Durum’da doğrulanmış mevcut ilan adresinin slug değeri}
        {--shared-at= : Paylaşım zamanı, saat dilimi içeren ISO 8601 biçiminde}';

    protected $description = 'WhatsApp Durum kuyruğunu hazırlar veya doğrulanmış deneme paylaşımını kaydeder';

    public function handle(WhatsappStatusQueue $queue): int
    {
        if ($slug = $this->option('record-shared')) {
            $listing = Listing::query()->where('slug', $slug)->firstOrFail(['id']);
            $share = WhatsappStatusShare::firstOrCreate(
                ['listing_id' => $listing->id],
                ['shared_at' => CarbonImmutable::parse($this->option('shared-at') ?: 'now')->utc()],
            );
            $this->info('Kayıt doğrulandı. İlan kimliği '.$share->listing_id);

            return self::SUCCESS;
        }

        $queue->prepare();

        return self::SUCCESS;
    }
}
