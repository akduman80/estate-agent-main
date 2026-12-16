<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Support\SeoLandings;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * /llms.txt: yapay zekâ araçları için kısa, herkese açık site özeti.
 * Zorunlu bir standart değildir; her platform okumayabilir. Kişisel veri içermez, veritabanına yazmaz.
 */
class LlmsTxtController extends Controller
{
    public function __invoke(): Response
    {
        abort_unless(config('seo.enabled'), 404);

        $body = Cache::store('file')->remember('seo.llms.txt.v2', now()->addMinutes(30), fn () => $this->build());

        return response($body, 200)->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    private function build(): string
    {
        $phone = (string) Setting::get('site_phone', '0530 360 77 69');
        $email = (string) Setting::get('site_email', 'info@zydemlak.com');

        $lines = [
            '# ZİYADE EMLAK (ZYDEMLAK)',
            '',
            '> Osmaniye merkezli emlak ofisi. zydemlak.com üzerinde Osmaniye ve ilçelerindeki satılık ve kiralık konut, arsa, tarla ve iş yeri ilanları, proje haritaları ve emlak haberleri yayımlanır.',
            '',
            '## İletişim',
            '- Firma: ZİYADE EMLAK',
            '- Telefon: '.$phone,
            '- E-posta: '.$email,
            '- Adres: Kazım Karabekir Mah., Beycioğlu Ali Ağa Cad. No: 100/A, 80010 Merkez / Osmaniye',
            '- Çalışma saatleri: '.config('seo.company.opening_hours', ''),
            '- Taşınmaz Ticareti Yetki Belgesi no: '.config('seo.company.license_number', ''),
            '- İletişim sayfası: '.route('contact'),
            '',
            '## Önemli sayfalar',
            '- [Tüm ilanlar]('.route('listings.index').')',
            '- [Projeler ve proje haritası]('.route('projects.index').')',
            '- [Emlak haberleri]('.route('blogs.index').')',
            '- [Hakkımızda]('.route('seo.about').')',
            '- [Sık sorulan sorular: ev ve arsa alırken dikkat edilecekler, ada parsel, EİDS, kira artışı]('.route('seo.faq').')',
            '',
        ];

        try {
            $landings = SeoLandings::available()->take(40);
            if ($landings->isNotEmpty()) {
                $lines[] = '## Osmaniye bölge ve tür sayfaları';
                foreach ($landings as $landing) {
                    $lines[] = '- ['.SeoLandings::title($landing).']('.$landing['url'].'): '.$landing['count'].' güncel ilan';
                }
                $lines[] = '';
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        $lines[] = '## Notlar';
        $lines[] = '- İlan bilgileri (fiyat, durum) ilan sahiplerinin girdiği bilgilerdir ve değişebilir; güncel bilgi için ilan sayfasına bakın.';
        $lines[] = '- Tapulu ilanlarda EİDS doğrulama durumu her ilanın kendi sayfasında gösterilir.';
        $lines[] = '- Site haritası: '.route('sitemap');

        return implode("\n", $lines)."\n";
    }
}
