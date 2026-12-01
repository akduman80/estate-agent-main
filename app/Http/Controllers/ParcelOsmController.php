<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class ParcelOsmController extends Controller
{
    public const SERVERS = ['https://overpass-api.de/api/interpreter', 'https://overpass.kumi.systems/api/interpreter', 'https://overpass.private.coffee/api/interpreter'];

    public function __invoke(Request $request): \Illuminate\Http\JsonResponse
    {
        $input = $request->validate([
            'kind' => 'required|in:roads,nearby',
            'south' => 'required|numeric|between:-85,85', 'north' => 'required|numeric|between:-85,85',
            'west' => 'required|numeric|between:-180,180', 'east' => 'required|numeric|between:-180,180',
        ]);
        $bounds = array_map(fn ($name) => round((float) $input[$name], 6), ['south', 'west', 'north', 'east']);
        abort_unless($bounds[2] > $bounds[0] && $bounds[3] > $bounds[1] && $bounds[2]-$bounds[0] <= .2 && $bounds[3]-$bounds[1] <= .2, 422);
        $key = 'parcel-v2-osm:'.hash('sha256', $input['kind'].json_encode($bounds));
        $cache = Cache::build(['driver'=>'file','path'=>config('parcel_tools.osm_cache_path',storage_path('app/private/parcel-tools-v2/osm-cache'))]);
        if ($stored = $cache->get($key)) return response()->json($stored + ['cached' => true]);
        if ($cache->has($key.':failed')) return response()->json(['elements'=>[], 'message'=>'veri yok — OpenStreetMap servisi yanıt vermedi'], 503);
        if (! $cache->add($key.':busy', true, 30)) return response()->json(['elements'=>[], 'message'=>'Sorgu sürüyor, biraz sonra tekrar deneyin'], 429);
        try {
            $query = self::query($input['kind'], $bounds);
            foreach (self::SERVERS as $server) {
                try {
                    $reply = Http::asForm()->connectTimeout(3)->timeout(8)->post($server, ['data'=>$query]);
                    $data = $reply->json();
                    if (! $reply->successful() || ! is_array($data['elements'] ?? null) || isset($data['remark'])) continue;
                    $result = ['elements'=>$data['elements'], 'source'=>$server, 'fetched_at'=>now()->toIso8601String()];
                    $cache->put($key, $result, 7 * 86400);
                    return response()->json($result + ['cached'=>false]);
                } catch (\Throwable) { /* Try the next host; never fabricate OSM records. */ }
            }
            $cache->put($key.':failed', true, 30);
            return response()->json(['elements'=>[], 'message'=>'veri yok — OpenStreetMap servisi yanıt vermedi'], 503);
        } finally { $cache->forget($key.':busy'); }
    }

    public static function query(string $kind, array $bounds): string
    {
        $box = '('.implode(',', $bounds).')';
        $body = $kind === 'roads'
            ? 'way[highway~"^(motorway|trunk|primary|secondary|tertiary|unclassified|residential|service|living_street|track|road)(_link)?$"]'.$box.';'
            : '(nwr[amenity~"^(school|hospital|clinic|doctors)$"]'.$box.';nwr[healthcare~"^(hospital|clinic|doctor)$"]'.$box.';nwr[shop~"^(supermarket|convenience)$"]'.$box.';nwr[amenity=place_of_worship][religion=muslim]'.$box.';way[highway~"^(motorway|trunk|primary|secondary|tertiary)(_link)?$"]'.$box.';);';
        return '[out:json][timeout:7];'.$body.'out body geom;';
    }
}
