<?php

namespace App\Support;

use App\Models\Listing;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * SEO: Osmaniye ilçe / ilan durumu / emlak türü açılış sayfaları.
 * Adres biçimi: /emlak/osmaniye[-ilce][-satilik|-kiralik][-kategori]
 * Örnek: /emlak/osmaniye-kadirli-satilik-daire
 */
class SeoLandings
{
    public const CITY = 'Osmaniye';

    public const DISTRICTS = ['Merkez', 'Kadirli', 'Düziçi', 'Bahçe', 'Hasanbeyli', 'Sumbas', 'Toprakkale'];

    public const TYPES = ['Satılık', 'Kiralık'];

    public const CATEGORIES = ['Daire', 'Müstakil Ev', 'Villa', 'Arsa', 'Tarla', 'İşyeri', 'Dükkan & Mağaza', 'Bina'];

    public static function slug(string $value): string
    {
        return Str::slug(str_replace(['&', 'İ', 'ı'], [' ', 'I', 'i'], $value));
    }

    public static function url(?string $district = null, ?string $type = null, ?string $category = null): string
    {
        $parts = array_filter([self::CITY, $district, $type, $category]);

        return route('seo.landing', ['slug' => implode('-', array_map([self::class, 'slug'], $parts))]);
    }

    /**
     * @return array{district:?string,type:?string,category:?string}|null
     */
    public static function parse(string $slug): ?array
    {
        $prefix = self::slug(self::CITY);
        if ($slug !== $prefix && ! str_starts_with($slug, $prefix.'-')) {
            return null;
        }

        $rest = ltrim(substr($slug, strlen($prefix)), '-');
        $result = ['district' => null, 'type' => null, 'category' => null];

        foreach ([['district', self::DISTRICTS], ['type', self::TYPES], ['category', self::categories()]] as [$key, $values]) {
            if ($rest === '') {
                break;
            }
            usort($values, fn ($a, $b) => strlen(self::slug($b)) <=> strlen(self::slug($a)));
            foreach ($values as $value) {
                $candidate = self::slug($value);
                if ($rest === $candidate || str_starts_with($rest, $candidate.'-')) {
                    $result[$key] = $value;
                    $rest = ltrim(substr($rest, strlen($candidate)), '-');
                    break;
                }
            }
        }

        if ($rest !== '' || $slug !== self::slug(implode('-', array_filter([self::CITY, ...array_values($result)])))) {
            return null;
        }

        return $result;
    }

    public static function categories(): array
    {
        return collect(self::CATEGORIES)->merge(self::publishedCategories())->filter()->unique()->values()->all();
    }

    public static function title(array $landing): string
    {
        $place = trim(self::CITY.' '.($landing['district'] ?? ''));
        $what = trim(($landing['type'] ?? '').' '.($landing['category'] ?? ''));

        return $place.' '.($what !== '' ? $what.' İlanları' : 'Emlak İlanları');
    }

    /**
     * Yayındaki ilanlardan, en az bir ilanı olan sayfa kombinasyonları.
     *
     * @return Collection<int, array{district:?string,type:?string,category:?string,count:int,url:string}>
     */
    public static function available(): Collection
    {
        return collect(Cache::remember('seo.landings.available', now()->addMinutes(30), function () {
            $rows = Listing::query()->published()
                ->where('city_id', self::CITY)
                ->get(['district_id', 'type', 'category']);

            $combos = [];
            foreach ($rows as $row) {
                $district = in_array($row->district_id, self::DISTRICTS, true) ? $row->district_id : null;
                $type = in_array($row->type, self::TYPES, true) ? $row->type : null;
                $category = filled($row->category) ? $row->category : null;

                foreach ([null, $district] as $d) {
                    foreach ([null, $type] as $t) {
                        foreach ([null, $category] as $c) {
                            $key = implode('|', [$d, $t, $c]);
                            $combos[$key] ??= ['district' => $d, 'type' => $t, 'category' => $c, 'count' => 0];
                            $combos[$key]['count']++;
                        }
                    }
                }
            }

            return collect($combos)
                ->map(fn ($combo) => $combo + ['url' => self::url($combo['district'], $combo['type'], $combo['category'])])
                ->sortByDesc('count')
                ->values()
                ->all();
        }));
    }

    public static function count(array $landing): int
    {
        return (int) (self::available()->first(fn ($combo) => $combo['district'] === $landing['district']
            && $combo['type'] === $landing['type']
            && $combo['category'] === $landing['category'])['count'] ?? 0);
    }

    /**
     * Açılış sayfasının altında gösterilecek ilgili sayfalar.
     */
    public static function related(array $landing, int $limit = 12): Collection
    {
        return self::available()
            ->reject(fn ($combo) => $combo['district'] === $landing['district'] && $combo['type'] === $landing['type'] && $combo['category'] === $landing['category'])
            ->filter(fn ($combo) => $landing['district'] === null || $combo['district'] === $landing['district'] || ($combo['type'] === $landing['type'] && $combo['category'] === $landing['category']))
            ->map(fn ($combo) => $combo + ['title' => self::title($combo)])
            ->take($limit)
            ->values();
    }

    private static function publishedCategories(): array
    {
        return Cache::remember('seo.landings.categories', now()->addMinutes(30), fn () => Listing::query()->published()
            ->whereNotNull('category')->where('category', '!=', '')
            ->distinct()->pluck('category')->all());
    }
}
