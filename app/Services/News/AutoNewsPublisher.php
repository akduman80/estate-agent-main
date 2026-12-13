<?php

namespace App\Services\News;

use App\Models\Category;
use App\Models\Post;
use App\Models\Setting;
use App\Models\User;
use App\Services\WhatsappNotifications;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Otomatik haberi yazar, kapağını üretir, kaydeder ve WhatsApp ile bildirir. */
class AutoNewsPublisher
{
    public function __construct(private AutoNewsWriter $writer, private NewsCoverRenderer $covers) {}

    public function enabled(): bool
    {
        return (bool) config('auto_news.enabled', true) && (bool) Setting::get('auto_news_enabled', true);
    }

    public function publishNext(?int $topicIndex = null, bool $dryRun = false): ?Post
    {
        $topics = array_values((array) config('auto_news.topics', []));
        if ($topics === []) {
            throw new RuntimeException('auto_news.topics boş.');
        }
        $counter = (int) Setting::get('auto_news_counter', 0);
        $topic = $topics[($topicIndex ?? $counter) % count($topics)];

        $recent = Post::query()->latest('id')->limit(30)->pluck('title')->all();
        $article = $this->writer->write($topic['topic'], $topic['tag'], $recent);

        if ($dryRun) {
            echo $article['title']."\n\n".$article['summary']."\n\n".$article['html']."\n";

            return null;
        }

        $slug = $this->uniqueSlug($article['title']);
        $coverPath = $this->storeCover($slug, $article['title'], $article['cover_subtitle'], $topic['tag'], $topic['icon']);

        $status = in_array(Setting::get('auto_news_status', 'published'), ['published', 'in_review', 'draft'], true)
            ? Setting::get('auto_news_status', 'published') : 'published';

        $post = Post::create([
            'title' => $article['title'],
            'slug' => $slug,
            'summary' => '<p>'.e($article['summary']).'</p>',
            'content' => $article['html'],
            'cover_image' => $coverPath,
            'status' => $status,
            'published_at' => now(),
            'is_featured' => false,
            'category_id' => $this->categoryId(),
            'user_id' => $this->authorId(),
        ]);

        $this->putSetting('auto_news_counter', $counter + 1);
        $this->notify($post, $status);

        return $post;
    }

    public function storeCover(string $slug, string $title, string $subtitle, string $tag, string $icon): string
    {
        $png = $this->covers->render($title, $subtitle, $tag, $icon);
        $path = 'posts/kapak-'.Str::limit($slug, 80, '').'-'.Str::lower(Str::random(6)).'.png';
        if (! $this->disk()->put($path, $png, ['visibility' => 'public'])) {
            throw new RuntimeException('Kapak görseli kaydedilemedi.');
        }

        return $path;
    }

    public function disk(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return Storage::disk(config('filament.default_filesystem_disk', 'public'));
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::limit(Str::slug($title), 180, '') ?: 'emlak-haberi';
        $slug = $base;
        $i = 2;
        while (Post::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    private function categoryId(): ?int
    {
        return Category::where('name', config('auto_news.category'))->value('id') ?? Category::query()->value('id');
    }

    private function authorId(): ?int
    {
        return User::where('email', config('auto_news.author_email'))->value('id')
            ?? User::where('role', 'supervisor')->orderBy('id')->value('id');
    }

    private function putSetting(string $key, mixed $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        Setting::clearCache($key);
    }

    private function notify(Post $post, string $status): void
    {
        try {
            $site = rtrim((string) config('app.url'), '/');
            app(WhatsappNotifications::class)->record('news', (string) $post->id, array_filter([
                $status === 'published' ? 'Ziyade Emlak | Yeni haber yayınlandı' : 'Ziyade Emlak | Haber onayınızı bekliyor',
                'Başlık: '.$post->title,
                $status === 'published' ? 'Haber: '.$site.'/haberler/'.$post->slug : null,
                'Düzenle / kaldır: '.$site.'/admin/posts/'.$post->id.'/edit',
            ]));
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
