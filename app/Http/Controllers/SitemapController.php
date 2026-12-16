<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Models\Post;
use App\Models\Project;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * SEO: Google ve diğer arama motorları için otomatik site haritası (/sitemap.xml).
 * Yalnızca herkese açık, yayında olan ilan, haber ve proje sayfalarını listeler.
 * Veritabanına yazmaz; EİDS ve diğer entegrasyonlara dokunmaz.
 */
class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $xml = Cache::store('file')->remember('seo.sitemap.xml.v5', now()->addMinutes(30), fn () => $this->build());

        return response($xml, 200)
            ->header('Content-Type', 'application/xml; charset=UTF-8')
            ->header('X-Robots-Tag', 'noindex');
    }

    private function build(): string
    {
        $urls = [];

        foreach ([
            ['home', 'daily', '1.0'],
            ['listings.index', 'daily', '0.9'],
            ['projects.index', 'weekly', '0.8'],
            ['blogs.index', 'daily', '0.7'],
            ['contact', 'monthly', '0.5'],
            ['seo.about', 'monthly', '0.5'],
            ['seo.faq', 'monthly', '0.6'],
        ] as [$route, $freq, $priority]) {
            $urls[] = ['loc' => $this->absolute(route($route, [], false)), 'lastmod' => null, 'changefreq' => $freq, 'priority' => $priority];
        }

        // Görsel sitemap: ilan fotoğrafları, ilan sayfasında herkese gösterilen filigranlı kopyalardır.
        $this->collect($urls, fn () => Listing::query()->published()->with('images')->latest('updated_at')->get(['id', 'slug', 'updated_at']),
            'listings.show', 'listing', 'daily', '0.8',
            fn (Listing $listing) => $listing->images->take(10)->map(fn ($image) => $this->absolute(\App\Services\ListingPhoto::url($image)))->all());

        $this->collect($urls, fn () => Post::query()->where('status', 'published')
            ->where(fn ($query) => $query->whereNull('published_at')->orWhere('published_at', '<=', now()))
            ->latest('updated_at')->get(['id', 'slug', 'updated_at']),
            'blogs.show', 'post', 'weekly', '0.6');

        $this->collect($urls, fn () => Project::query()->published()->latest('updated_at')->get(['id', 'slug', 'updated_at']),
            'projects.show', 'project', 'weekly', '0.7');

        try {
            foreach (\App\Support\SeoLandings::available() as $landing) {
                $urls[] = [
                    'loc' => $this->absolute(parse_url($landing['url'], PHP_URL_PATH)),
                    'lastmod' => null,
                    'changefreq' => 'daily',
                    'priority' => $landing['district'] === null && $landing['category'] === null ? '0.8' : '0.7',
                ];
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        $lines = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">'];

        foreach ($urls as $url) {
            $lines[] = '  <url>';
            $lines[] = '    <loc>'.e($url['loc']).'</loc>';
            if ($url['lastmod']) {
                $lines[] = '    <lastmod>'.$url['lastmod'].'</lastmod>';
            }
            $lines[] = '    <changefreq>'.$url['changefreq'].'</changefreq>';
            $lines[] = '    <priority>'.$url['priority'].'</priority>';
            foreach ($url['images'] ?? [] as $image) {
                $lines[] = '    <image:image><image:loc>'.e($image).'</image:loc></image:image>';
            }
            $lines[] = '  </url>';
        }

        $lines[] = '</urlset>';

        return implode("\n", $lines)."\n";
    }

    private function collect(array &$urls, callable $query, string $route, string $parameter, string $freq, string $priority, ?callable $images = null): void
    {
        try {
            foreach ($query() as $model) {
                if (blank($model->slug)) {
                    continue;
                }

                $urls[] = [
                    'loc' => $this->absolute(route($route, [$parameter => $model->slug], false)),
                    'lastmod' => $model->updated_at?->toAtomString(),
                    'changefreq' => $freq,
                    'priority' => $priority,
                    'images' => $images ? $images($model) : [],
                ];
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function absolute(string $path): string
    {
        $origin = rtrim((string) config('app.url'), '/');
        if (app()->environment('production')) {
            $origin = preg_replace('~^http:~', 'https:', $origin);
        }

        return $origin.$path;
    }
}
