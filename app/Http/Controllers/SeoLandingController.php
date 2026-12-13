<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Support\SeoLandings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * SEO: /emlak/osmaniye-kadirli-satilik-daire gibi ilçe ve tür açılış sayfaları.
 * İlan listesini ListingController ile aynı sorguyla gösterir; veritabanına yazmaz.
 */
class SeoLandingController extends Controller
{
    public function __invoke(Request $request, string $slug, ListingController $listings): View
    {
        $landing = SeoLandings::parse($slug);
        abort_if($landing === null, 404);

        $view = $listings->listingIndex($request, [
            'city' => SeoLandings::CITY,
            'district' => $landing['district'],
            'type' => $landing['type'],
            'category' => $landing['category'],
        ]);

        $paginator = $view->getData()['listings'];
        $paginator->withPath($request->url());
        $prices = Listing::query()->published()
            ->where('city_id', SeoLandings::CITY)
            ->when($landing['district'], fn ($query, $value) => $query->where('district_id', $value))
            ->when($landing['type'], fn ($query, $value) => $query->where('type', $value))
            ->when($landing['category'], fn ($query, $value) => $query->where('category', $value))
            ->where(fn ($query) => $query->whereNull('currency')->orWhere('currency', '')->orWhere('currency', 'TRY')->orWhere('currency', 'TL'))
            ->where('price', '>', 0)
            ->selectRaw('MIN(price) as min_price, MAX(price) as max_price')
            ->first();

        return $view->with('seoLanding', $landing + [
            'title' => SeoLandings::title($landing),
            'total' => $paginator->total(),
            'min_price' => $prices?->min_price,
            'max_price' => $prices?->max_price,
            'related' => SeoLandings::related($landing),
        ]);
    }
}
