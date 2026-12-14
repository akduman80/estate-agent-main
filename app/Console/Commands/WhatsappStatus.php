<?php

namespace App\Console\Commands;

use App\Services\EvolutionClient;
use App\Services\WhatsappStatusPoster;
use Illuminate\Console\Command;

class WhatsappStatus extends Command
{
    protected $signature = 'whatsapp:status {--test : Şimdi 1 ilanı deneme olarak paylaş} {--slot= : Belirli bir saati zorla çalıştır (ör. 09:00)}';

    protected $description = 'Yayındaki ilanları WhatsApp Durum\'da zamanlanmış saatlerde paylaşır.';

    public function handle(WhatsappStatusPoster $poster, EvolutionClient $client): int
    {
        $settings = WhatsappStatusPoster::settings();
        $now = now('Europe/Istanbul');
        $due = [];
        if (! $this->option('test')) {
            if (! $settings['enabled']) {
                return self::SUCCESS;
            }

            if ($this->option('slot')) {
                $due = [(string) $this->option('slot')];
            } else {
                foreach ($settings['slots'] as $slot) {
                    $at = $now->copy()->setTimeFromTimeString($slot);
                    // Zamanından sonraki 45 dakika içinde (sunucu gecikse de) çalışır; dilim günde bir kez dolar.
                    if ($now->gte($at) && $now->lt($at->copy()->addMinutes(45))) {
                        $due[] = $slot;
                    }
                }
            }
            if ($due === []) {
                return self::SUCCESS;
            }
        }

        $state = $client->state();
        if ($state !== 'open') {
            $this->warn('WhatsApp bağlı değil ('.$state.'). Paylaşım yapılmadı.');

            return $this->option('test') ? self::FAILURE : self::SUCCESS;
        }

        if ($this->option('test')) {
            $listing = $poster->queue(1)->first();
            if (! $listing) {
                $this->warn('Paylaşılacak yayında ilan yok.');

                return self::FAILURE;
            }
            $ok = $poster->post($listing, null, true);
            $this->info(($ok ? 'Evolution API deneme paylaşımını kabul etti. ' : 'Deneme paylaşımı doğrulanamadı. ').$listing->slug);

            return $ok ? self::SUCCESS : self::FAILURE;
        }

        foreach ($due as $slot) {
            $sent = $poster->runSlot($slot);
            if ($sent > 0) {
                $this->info("{$slot}: {$sent} ilan paylaşıldı.");
            }
        }

        return self::SUCCESS;
    }
}
