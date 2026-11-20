<?php

namespace App\Services;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class GiftOccasionCalendar
{
    public function defaults(): array
    {
        $events = [];
        foreach (config('gift_occasions.fixed') as [$date, $title, $theme, $respect, $source]) {
            // Community awareness days use warm, inclusive artwork; mourning ribbons are for memorials.
            if ($respect && ! in_array($date, ['03-12', '03-18', '07-15', '09-19', '11-10'], true)) $theme = 'family';
            $events[] = $this->template($title, $theme, $respect) + ['id' => 'fixed-'.$date, 'rule' => 'annual', 'date' => '2026-'.$date, 'source' => config('gift_occasions.sources.'.$source, '')];
        }
        foreach (['mother' => 'Anneler Günü', 'father' => 'Babalar Günü'] as $rule => $title) {
            $events[] = $this->template($title, 'family') + ['id' => $rule, 'rule' => $rule, 'source' => config('gift_occasions.sources.meb')];
        }
        foreach (['Miraç Kandili', 'Berat Kandili', 'Ramazan Ayı', 'Kadir Gecesi', 'Ramazan Bayramı Arefesi', 'Ramazan Bayramı', 'Kurban Bayramı Arefesi', 'Kurban Bayramı', 'Hicri Yılbaşı', 'Aşure Günü', 'Mevlid Kandili', 'Üç Ayların Başlangıcı', 'Regaip Kandili'] as $title) {
            $events[] = $this->template($title, 'spiritual', ! in_array($title, ['Ramazan Ayı', 'Ramazan Bayramı', 'Kurban Bayramı'], true)) + ['id' => 'religious-'.Str::slug($title), 'rule' => 'religious', 'religious_name' => $title];
        }
        foreach (['Doğum Günü', 'Evlilik Yıl Dönümü'] as $title) {
            $events[] = $this->template($title, 'love') + ['id' => 'personal-'.Str::slug($title), 'rule' => 'always'];
        }
        return ['enabled' => true, 'interval' => 5, 'mourning_start' => null, 'mourning_end' => null, 'events' => $events];
    }

    private function template(string $title, string $theme, bool $respect = false): array
    {
        $copy = match ($title) {
            'Öğretmenler Günü', 'Dünya Öğretmenler Günü' => 'Hayatımıza iz bırakan öğretmenlerimize, isme özel bir teşekkür.',
            'Anneler Günü' => 'Birlikte güldüğünüz o fotoğraf, annenizin her gün yanında olsun.',
            'Babalar Günü' => 'Babanızla biriktirdiğiniz güzel anıları, ona özel bir hatıraya dönüştürün.',
            'Sevgililer Günü' => 'Sizin hikâyeniz, sizin fotoğrafınız. Sevdiğinize yalnız ona özel bir hatıra.',
            'Doğum Günü' => 'Yeni yaşına bir gülümseme ekleyin. İsmiyle, fotoğrafıyla, tamamen ona özel.',
            'Evlilik Yıl Dönümü' => 'Birlikte geçen yılların en güzel karesi, her gün yanınızda olsun.',
            'Atatürk’ü Anma Günü' => 'Gazi Mustafa Kemal Atatürk’ü saygı, sevgi ve özlemle anıyoruz.',
            'Çanakkale Zaferi ve Şehitleri Anma Günü' => 'Bu toprakları bize emanet eden kahramanlarımızı saygı, rahmet ve minnetle anıyoruz.',
            'Gaziler Günü' => 'Vatanımız için fedakârlık gösteren gazilerimize saygı ve minnetle.',
            'Demokrasi ve Millî Birlik Günü' => 'Şehitlerimizi rahmetle, gazilerimizi minnetle anıyoruz.',
            'Dünya Engelliler Günü' => 'Herkes için erişilebilir, eşit ve kapsayıcı bir yaşam.',
            'Dünya Çocuk Hakları Günü' => 'Her çocuğun güvenle büyüdüğü, sevgiyle karşılandığı bir dünya için.',
            'Dünya Otizm Farkındalık Günü' => 'Farklılıklarımızla birlikte, anlayış ve dayanışmayla.',
            'Osmaniye’nin Kurtuluş Günü' => '7 Ocak’ın gururunu birlikte yaşıyoruz. Osmaniye’mizin kurtuluşu kutlu olsun.',
            default => $respect ? 'Saygı, dayanışma ve güzel dileklerle…' : match ($theme) {
                'profession' => 'Emeğinize değer katan, isme özel bir teşekkür.',
                'national' => 'Aynı gurur, aynı heyecan. Bayramımız kutlu olsun.',
                'spiritual' => 'Paylaştıkça çoğalan huzur, bereket ve güzel hatıralar.',
                'family' => 'En güzel anılar, birlikte biriktirdiklerimiz. Sevdiklerinize özel bir hatıra.',
                default => 'Bir fotoğraf, bir isim, unutulmayacak bir hatıra.',
            },
        };
        return ['title' => $title, 'theme' => $theme, 'respect' => $respect, 'active' => true,
            'copy' => $copy,
            'products' => $respect ? [] : match ($theme) {
                'family', 'spiritual' => ['mug', 'coffee2', 'coffee6', 'towel'],
                'profession' => ['mug', 'magnet', 'shirt', 'sweatshirt'],
                'national' => ['mug', 'shirt', 'sweatshirt'],
                'celebrate' => ['mug', 'coffee6', 'small-magnet', 'polo'],
                default => ['mug', 'coffee2', 'magnet', 'small-magnet'],
            }, 'media' => null, 'media_credit' => null,
            'start' => null, 'end' => null];
    }

    public function settings(): array
    {
        return Setting::get(config('gift_occasions.setting_key'), $this->defaults());
    }

    public function religiousYears(): array
    {
        $bundled = json_decode(file_get_contents(resource_path('data/gift-religious-days.json')), true, 64, JSON_THROW_ON_ERROR);
        $disk = Storage::disk('local');
        if ($disk->exists('gift-occasions/religious.json')) {
            $updated = json_decode($disk->get('gift-occasions/religious.json'), true);
            if (is_array($updated)) {
                $bundled = array_replace($bundled, $updated);
            }
        }
        return $bundled;
    }

    public function bundle(?array $settings = null, ?int $year = null): array
    {
        $settings ??= $this->settings();
        $year ??= (int) now('Europe/Istanbul')->format('Y');
        $religious = $this->religiousYears();
        $occurrences = [];
        $perennials = [];
        foreach ($settings['events'] ?? [] as $event) {
            if (! ($event['active'] ?? false)) continue;
            $event['memorial'] = in_array($event['id'] ?? '', ['fixed-03-12', 'fixed-03-18', 'fixed-07-15', 'fixed-09-19', 'fixed-11-10'], true)
                || (($event['theme'] ?? '') === 'respect' && ($event['respect'] ?? false));
            if (in_array($event['id'] ?? '', ['fixed-03-12', 'fixed-03-18', 'fixed-07-15', 'fixed-09-19', 'fixed-11-10'], true)) {
                $event['respect'] = true;
                $event['theme'] = 'respect';
            }
            $event['products'] = array_values(array_intersect($event['products'] ?? [], array_keys(config('gift_occasions.products'))));
            $event['media_url'] = $this->mediaUrl($event['media'] ?? null);
            $event['media_type'] = str_ends_with(strtolower($event['media'] ?? ''), '.mp4') ? 'video' : 'image';
            $event['art_url'] = $this->artUrl($event);
            if (($event['rule'] ?? '') === 'always') { $perennials[] = $event; continue; }
            for ($y = $year - 1; $y <= $year + 2; $y++) {
                foreach ($this->dates($event, $y, $religious) as [$date, $duration, $source]) {
                    $day = CarbonImmutable::parse($date, 'Europe/Istanbul');
                    $occurrences[] = array_merge($event, ['date' => $date, 'last_date' => $day->addDays($duration - 1)->toDateString(),
                        'start_date' => ($event['start'] ?? null) ?: $day->subDays(15)->toDateString(),
                        'end_date' => ($event['end'] ?? null) ?: $day->addDays($duration - 1)->toDateString(), 'source' => $source]);
                }
            }
        }
        usort($occurrences, fn ($a, $b) => strcmp($a['date'], $b['date']));
        return ['enabled' => (bool) ($settings['enabled'] ?? true), 'interval' => max(3, min(30, (int) ($settings['interval'] ?? 5))),
            'mourning_start' => $settings['mourning_start'] ?? null, 'mourning_end' => $settings['mourning_end'] ?? null,
            'events' => $occurrences, 'perennials' => $perennials, 'products' => config('gift_occasions.products'),
            'year' => $year, 'religious_years' => array_keys($religious)];
    }

    private function mediaUrl(?string $path): ?string
    {
        // Only dedicated local uploads can be rendered. External URLs and traversal are never accepted.
        if (! $path || ! preg_match('~^gift-occasions/[a-zA-Z0-9_-]+\.(webp|mp4)$~D', $path)) return null;
        return Storage::disk('gift_occasions')->exists($path) ? Storage::disk('gift_occasions')->url($path) : null;
    }

    private function artUrl(array $event): string
    {
        $id = $event['id'] ?? '';
        $theme = in_array($event['theme'] ?? '', array_keys(config('gift_occasions.themes')), true) ? $event['theme'] : 'celebrate';
        $relative = 'images/gift-occasions/showcase/occasions/'.$id.'.webp';
        if (preg_match('/^[a-zA-Z0-9_-]+$/D', $id) && is_file(public_path($relative))) return '/'.$relative;
        return '/images/gift-occasions/showcase/'.$theme.'.webp';
    }

    private function dates(array $event, int $year, array $religious): array
    {
        $rule = $event['rule'] ?? 'once';
        $source = $event['source'] ?? '';
        if ($rule === 'religious') {
            return array_map(fn ($row) => [$row[0], $row[2], $religious[$year]['source']], array_values(array_filter($religious[$year]['events'] ?? [], fn ($row) => $row[1] === ($event['religious_name'] ?? $event['title']))));
        }
        if (in_array($rule, ['mother', 'father'], true)) {
            $month = $rule === 'mother' ? 5 : 6;
            return [[CarbonImmutable::create($year, $month, 1, 0, 0, 0, 'Europe/Istanbul')->nthOfMonth($rule === 'mother' ? 2 : 3, CarbonImmutable::SUNDAY)->toDateString(), 1, $source]];
        }
        $date = $event['date'] ?? '';
        if (! preg_match('/^\d{4}-(\d{2})-(\d{2})$/D', $date, $parts)) return [];
        if ($rule === 'annual') {
            return checkdate((int) $parts[1], (int) $parts[2], $year) ? [[sprintf('%04d-%s-%s', $year, $parts[1], $parts[2]), 1, $source]] : [];
        }
        return (int) substr($date, 0, 4) === $year ? [[$date, 1, $source]] : [];
    }

    public function active(array $bundle, string $today): array
    {
        $active = array_values(array_filter($bundle['events'], fn ($e) => $today >= $e['start_date'] && $today <= min($e['end_date'], $e['last_date'])));
        usort($active, fn ($a, $b) => ((int) ($a['respect'] ?? false) <=> (int) ($b['respect'] ?? false)) ?: strcmp($a['date'], $b['date']));
        $memorial = array_values(array_filter($active, fn ($e) => ($e['memorial'] ?? false) && $today >= $e['date'] && $today <= $e['last_date']));
        $mourning = $bundle['mourning_start'] && $bundle['mourning_end'] && $today >= $bundle['mourning_start'] && $today <= $bundle['mourning_end'];
        if ($mourning) return [['title' => 'Saygı ve rahmetle anıyoruz', 'copy' => 'Kaybettiklerimizin hatırası önünde saygıyla eğiliyoruz.', 'theme' => 'respect', 'respect' => true, 'memorial' => true, 'products' => [], 'art_url' => '/images/gift-occasions/showcase/respect.webp']];
        $perennials = array_values(array_filter($bundle['perennials'], fn ($e) => (! ($e['start'] ?? null) || $today >= $e['start']) && (! ($e['end'] ?? null) || $today <= $e['end'])));
        return $memorial ?: ($active ?: ($perennials ?: [$this->fallback()]));
    }

    public function fallback(): array
    {
        return ['id' => 'fallback-gifts', 'title' => 'Her güne özel bir hediye', 'copy' => 'Fotoğrafınızla, isminizle, size özel bir hatıra.', 'theme' => 'celebrate', 'respect' => false, 'memorial' => false,
            'products' => ['mug', 'coffee2', 'magnet'], 'art_url' => '/images/gift-occasions/showcase/celebrate.webp'];
    }
}
