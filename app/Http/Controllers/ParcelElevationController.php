<?php
namespace App\Http\Controllers;

use App\Services\ParcelElevation;
use Illuminate\Http\Request;

class ParcelElevationController extends Controller
{
    public function __invoke(Request $request): \Illuminate\Http\JsonResponse
    {
        $input=$request->validate(['geometry'=>'required|json|max:30000']);
        try {
            $geometry=json_decode($input['geometry'],true,32,JSON_THROW_ON_ERROR);
            if(!in_array($geometry['type']??'', ['Polygon','MultiPolygon'],true)||!is_array($geometry['coordinates']??null))return response()->json(['message'=>'Geçersiz parsel'],422);
            return response()->json(app(ParcelElevation::class)->statistics($geometry));
        }catch(\InvalidArgumentException|\JsonException|\TypeError|\ValueError $e){return response()->json(['message'=>'Geçersiz parsel'],422);}
    }
}
