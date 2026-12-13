<?php

namespace App\Console\Commands;

use App\Models\Post;
use App\Services\News\AutoNewsPublisher;
use App\Services\News\NewsCoverRenderer;
use Illuminate\Console\Command;

class AutoNews extends Command
{
    protected $signature = 'news:auto {--topic= : Konu sırası (0\'dan başlar)} {--dry-run : Yazar ama kaydetmez} {--force : Ayar kapalı olsa da çalıştır}';

    protected $description = 'Güncel kaynaklara dayalı haber yazar, kapak görselini üretir ve yayınlar.';

    public function handle(AutoNewsPublisher $publisher): int
    {
        if (! $this->option('force') && ! $publisher->enabled()) {
            $this->info('Otomatik haber kapalı (auto_news_enabled).');

            return self::SUCCESS;
        }
        try {
            $post = $publisher->publishNext($this->option('topic') !== null ? (int) $this->option('topic') : null, (bool) $this->option('dry-run'));
        } catch (\Throwable $exception) {
            report($exception);
            $this->error('Haber oluşturulamadı: '.$exception->getMessage());

            return self::FAILURE;
        }
        if ($post) {
            $this->info("Haber kaydedildi (#{$post->id}, {$post->status}): {$post->title}");
        }

        return self::SUCCESS;
    }
}
