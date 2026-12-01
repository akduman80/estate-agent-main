<?php
namespace App\Http\Controllers;
use App\Services\ParcelPlanStore;
use Illuminate\Http\Request;

class ParcelPlanController extends Controller
{
    public function __invoke(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $identity=ParcelPlanStore::identity($request->all());$key=ParcelPlanStore::key($identity);$store=app(ParcelPlanStore::class);$plan=$store->get($key);
        if($request->boolean('image')){
            abort_unless($plan['image']??null,404);$path=$store->imagePath($plan['image']);abort_unless(is_file($path),404);
            return response()->file($path,['Content-Type'=>'image/png','X-Content-Type-Options'=>'nosniff','Cache-Control'=>'public, max-age=3600']);
        }
        return response()->json($plan?['available'=>true,'parcel_key'=>$key,'placement'=>$plan['placement'],'image_url'=>'/projeler?'.http_build_query(['parcel_tools_plan'=>1,'image'=>1]+$identity+['v'=>$plan['image']])]:['available'=>false,'parcel_key'=>$key,'message'=>'veri yok']);
    }
}
