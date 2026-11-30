<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ParcelPriceController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $place = $request->validate([
            'city' => ['required', 'string', 'max:255'],
            'district' => ['required', 'string', 'max:255'],
            'neighborhood' => ['required', 'string', 'max:255'],
        ]);
        $normal = static fn (string $value): string => preg_replace('/\s+(mahallesi|mahalle|mah\.?|köyü|köy)$/u', '', mb_strtolower(trim($value), 'UTF-8'));
        $sum = 0.0;
        $count = 0;
        // Read public TL sale offers only. No model saves, schema or data writes.
        foreach (Listing::query()->published()->where('type', 'Satılık')->whereIn('category', ['Arsa', 'Tarla'])
            ->where('currency', 'TRY')->where('price', '>', 0)->where('square_meters', '>', 0)
            ->where(fn ($query) => $query->whereNull('form_details->hide_location')->orWhere('form_details->hide_location', false))
            ->select(['id', 'city_id', 'district_id', 'neighborhood_id', 'price', 'square_meters'])->cursor() as $listing) {
            if ($normal((string) $listing->city_id) !== $normal($place['city'])
                || $normal((string) $listing->district_id) !== $normal($place['district'])
                || $normal((string) $listing->neighborhood_id) !== $normal($place['neighborhood'])) {
                continue;
            }
            $sum += (float) $listing->price / (float) $listing->square_meters;
            $count++;
        }

        return response()->json(['count' => $count, 'price_per_m2' => $count >= 5 ? round($sum / $count, 2) : null,
            'message' => $count >= 5 ? 'Yayındaki satılık arsa/tarla ilanlarının aritmetik m² fiyat ortalaması.' : 'yeterli veri yok']);
    }
}
