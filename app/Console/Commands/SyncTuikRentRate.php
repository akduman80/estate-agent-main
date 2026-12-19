<?php

namespace App\Console\Commands;

use App\Models\RentPeriodRate;
use App\Services\TuikRentRateSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

class SyncTuikRentRate extends Command
{
    protected $signature = 'rent:sync-tuik';

    protected $description = 'Kira artış oranını (TÜFE 12 aylık ortalama) TÜİK Veri Portalı\'ndan çekip ana sayfayı günceller.';

    public function handle(TuikRentRateSync $sync): int
    {
        if (RentPeriodRate::whereDate('period', now()->startOfMonth()->toDateString())->exists()) {
            $this->info('Bu ayın kira artış oranı zaten kayıtlı.');

            return self::SUCCESS;
        }

        try {
            $result = $sync->sync();
        } catch (\Throwable $exception) {
            report($exception);
            $this->error('Kira artış oranı alınamadı: '.$exception->getMessage());
            $this->warnAdminIfLate($exception->getMessage());

            return self::FAILURE;
        }

        $this->info($result['message']);
        if ($result['status'] === 'conflict') {
            $this->warnAdminIfLate($result['message'], force: true);
        }

        return self::SUCCESS;
    }

    /** Ayın 6'sına kadar oran hâlâ yoksa yöneticiye günde en fazla bir e-posta gönderir. */
    private function warnAdminIfLate(string $reason, bool $force = false): void
    {
        $hasCurrent = RentPeriodRate::whereDate('period', now()->startOfMonth()->toDateString())->exists();
        if (! $force && ($hasCurrent || now()->day < 6)) {
            return;
        }
        if (! Cache::add('rent_sync_alert_'.now()->toDateString(), true, now()->endOfDay())) {
            return;
        }

        try {
            Mail::raw("ZYDEMLAK kira artış oranı otomatik güncellenemedi.\n\nNeden: {$reason}\n\nYönetim paneli > İçerik > Kira Dönem Oranları sayfasından \"TÜİK'ten şimdi çek\" düğmesine basın veya oranı elle ekleyin.", function ($message): void {
                $message->to(config('security.approval_email'))->subject('Kira artış oranı güncellenemedi');
            });
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
