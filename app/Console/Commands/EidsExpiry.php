<?php

namespace App\Console\Commands;

use App\Models\Listing;
use App\Services\EidsExpiryService;
use Illuminate\Console\Command;

class EidsExpiry extends Command
{
    protected $signature = 'eids:expiry {--dry-run : Yalnız listeler; EİDS\'e sormaz, hiçbir şeyi değiştirmez} {--backfill : Kayıtlı cevaplardaki bitiş tarihlerini ayrı alana aktarır}';

    protected $description = 'EİDS yetki süresi: yeniden sorgu, 7/3/1 gün uyarısı ve süresi biten ilanı yayından kaldırma (silmez).';

    public function handle(EidsExpiryService $service): int
    {
        if ($this->option('dry-run')) {
            $service->monitored()->with(['user', 'eidsVerification'])->get()->sortBy(fn (Listing $l) => $l->eidsVerification->expires_at)
                ->each(fn (Listing $l) => $this->line(EidsExpiryService::format($l->eidsVerification->expires_at)." | #{$l->id} | {$l->user?->name} | {$l->title}"));

            return self::SUCCESS;
        }
        if ($this->option('backfill')) {
            $service->backfill()->each(fn (string $line) => $this->line($line));

            return self::SUCCESS;
        }
        $result = $service->run();
        foreach (array_filter($result) as $kind => $ids) {
            $this->line($kind.': #'.implode(', #', $ids));
        }

        return $result['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
