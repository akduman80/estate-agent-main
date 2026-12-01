<?php
namespace App\Services;

class ParcelPlanStore
{
    public static function identity(array $data): array
    {
        return validator($data,['city'=>'required|string|max:120','district'=>'required|string|max:120','neighborhood'=>'required|string|max:120','block'=>'required|string|max:30','parcel'=>'required|string|max:30'])->validate();
    }
    public static function key(array $identity): string
    {
        $identity=self::identity($identity);
        return hash('sha256',implode('|',array_map(fn($name)=>ParcelToolStore::normal($identity[$name]),['city','district','neighborhood','block','parcel'])));
    }
    public static function placement(array $data): array
    {
        $result=validator($data,['corners'=>'required|array|size:3','corners.*'=>'required|array|size:2','corners.*.0'=>'required|numeric|between:-85,85','corners.*.1'=>'required|numeric|between:-180,180','opacity'=>'required|numeric|between:0,1'])->validate();
        $lats=array_column($result['corners'],0);$lngs=array_column($result['corners'],1);
        if(max($lats)-min($lats)>.2||max($lngs)-min($lngs)>.2)throw \Illuminate\Validation\ValidationException::withMessages(['placement'=>'Katman kapsamı çok büyük.']);
        $p=$result['corners'];$cross=($p[1][0]-$p[0][0])*($p[2][1]-$p[0][1])-($p[1][1]-$p[0][1])*($p[2][0]-$p[0][0]);
        if(abs($cross)<1e-14)throw \Illuminate\Validation\ValidationException::withMessages(['placement'=>'Katman boyutu sıfır olamaz.']);
        return $result;
    }
    public function get(string $key): array { abort_unless(preg_match('/^[a-f0-9]{64}$/D',$key),422);return app(ParcelToolStore::class)->read('plan-'.$key); }
    public function imagePath(string $image): string { abort_unless(preg_match('/^[a-f0-9]{32}\.png$/D',$image),404);return app(ParcelToolStore::class)->directory().'/images/'.$image; }
    public function save(string $key,array $identity,array $placement,?string $imagePath,string $revision): array
    {
        abort_unless(hash_equals(self::key($identity),$key),422);$placement=self::placement($placement);$store=app(ParcelToolStore::class);
        $image=null;
        if($imagePath){
            $size=getimagesize($imagePath);if(!$size||!in_array($size['mime'],['image/png','image/jpeg'],true)||$size[0]*$size[1]>20000000)throw \Illuminate\Validation\ValidationException::withMessages(['image'=>'JPG/PNG görseli en fazla 20 megapiksel olmalı.']);
            $decoded=$size['mime']==='image/png'?imagecreatefrompng($imagePath):imagecreatefromjpeg($imagePath);
            if(!$decoded)throw new \RuntimeException('Görsel okunamadı');
            $image=bin2hex(random_bytes(16)).'.png';$folder=$store->directory().'/images';if(!is_dir($folder))mkdir($folder,0770,true);
            imagesavealpha($decoded,true);if(!imagepng($decoded,$folder.'/'.$image))throw new \RuntimeException('Görsel yazılamadı');imagedestroy($decoded);chmod($folder.'/'.$image,0660);
        }
        try {
            return $store->update('plan-'.$key,function($current)use($image,$identity,$placement){
                $name=$image??($current['image']??null);if(!$name)throw \Illuminate\Validation\ValidationException::withMessages(['image'=>'Önce imar planı görseli yükleyin.']);
                return ['identity'=>$identity,'placement'=>$placement,'image'=>$name,'updated_at'=>now()->toIso8601String(),'updated_by'=>auth()->id()];
            },$revision);
        }catch(\Throwable $e){if($image&&is_file($folder.'/'.$image))unlink($folder.'/'.$image);throw $e;}
    }
}
