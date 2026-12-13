<?php

namespace App\Console\Commands;

use App\Models\Post;
use App\Services\News\AutoNewsPublisher;
use App\Services\News\NewsCoverRenderer;
use Illuminate\Console\Command;

class NewsCover extends Command
{
    protected $signature = 'news:cover {slug} {--subtitle=} {--tag=Emlak rehberi} {--icon=house} {--title= : Kapakta görünecek kısa başlık}';

    protected $description = 'Var olan bir haberin kapak görselini ZYDEMLAK şablonuyla üretir ve haberin kapak görseli yapar.';

    public function handle(AutoNewsPublisher $publisher): int
    {
        $post = Post::where('slug', $this->argument('slug'))->first();
        if (! $post) {
            $this->error('Haber bulunamadı.');

            return self::FAILURE;
        }
        $icon = in_array($this->option('icon'), NewsCoverRenderer::ICONS, true) ? $this->option('icon') : 'house';
        $path = $publisher->storeCover($post->slug, (string) ($this->option('title') ?: $post->title), (string) $this->option('subtitle'), (string) $this->option('tag'), $icon);
        $post->forceFill(['cover_image' => $path])->saveQuietly();
        $this->info('Kapak görseli kaydedildi: '.$path);

        return self::SUCCESS;
    }
}
