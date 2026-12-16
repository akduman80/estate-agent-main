<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Support\Seo\FaqContent;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;

/**
 * Hakkımızda (/hakkimizda) ve Sık Sorulan Sorular (/sss) sayfaları.
 * Yalnızca firma bilgilerini ve kaynaklı genel bilgileri gösterir; veritabanına yazmaz.
 */
class CompanyPageController extends Controller
{
    public function about(): View
    {
        return view('company.about', $this->shared());
    }

    public function faq(): View
    {
        $shared = $this->shared();

        return view('company.faq', $shared + [
            'faqs' => FaqContent::items($shared['phone'], $shared['email']),
        ]);
    }

    private function shared(): array
    {
        $updated = config('seo.content_updated');

        return [
            'phone' => (string) Setting::get('site_phone', '0530 360 77 69'),
            'email' => (string) Setting::get('site_email', 'info@zydemlak.com'),
            'company' => config('seo.company', []),
            'updatedAt' => filled($updated) ? Carbon::parse($updated) : null,
        ];
    }
}
