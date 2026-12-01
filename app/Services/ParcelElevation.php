<?php

namespace App\Services;

/** Local SRTM GL1 (1 arc second, EGM96 metres), big endian signed HGT. */
class ParcelElevation
{
    private array $files = [];
    public function __construct(private ?string $directory = null) { $this->directory ??= storage_path('app/private/parcel-dem'); }
    public function __destruct() { foreach ($this->files as $file) if (is_resource($file)) fclose($file); }

    public function height(float $lon, float $lat): ?float
    {
        $west=(int) floor($lon); $south=(int) floor($lat);
        $tile=sprintf('%s%02d%s%03d', $south>=0?'N':'S',abs($south),$west>=0?'E':'W',abs($west));
        if (!array_key_exists($tile,$this->files)) {
            $path=$this->directory.'/'.$tile.'.hgt';
            $this->files[$tile]=is_file($path) && filesize($path)===3601*3601*2 ? fopen($path,'rb') : null;
        }
        $file=$this->files[$tile]; if (!$file) return null;
        $x=($lon-$west)*3600; $y=($south+1-$lat)*3600;
        $left=min(3599,(int)floor($x)); $top=min(3599,(int)floor($y)); $fx=$x-$left; $fy=$y-$top;
        $values=[];
        foreach ([[$left,$top],[$left+1,$top],[$left,$top+1],[$left+1,$top+1]] as [$col,$row]) {
            fseek($file,($row*3601+$col)*2);$bytes=fread($file,2);if(strlen($bytes)!==2)return null;
            $v=unpack('n',$bytes)[1];if($v>=32768)$v-=65536;if($v===-32768)return null;$values[]=$v;
        }
        return (1-$fy)*((1-$fx)*$values[0]+$fx*$values[1])+$fy*((1-$fx)*$values[2]+$fx*$values[3]);
    }

    public function statistics(array $geometry): array
    {
        $polygons=($geometry['type']??'')==='Polygon'?[$geometry['coordinates']]:$geometry['coordinates'];
        $points=[];
        foreach($polygons as $polygon) foreach($polygon as $ring) foreach($ring as $p) {
            if(!is_array($p)||count($p)<2||!is_numeric($p[0])||!is_numeric($p[1])||abs($p[0])>180||abs($p[1])>85) throw new \InvalidArgumentException('Geçersiz koordinat');
            $points[]=$p;
        }
        if(count($points)<4||count($points)>1000)throw new \InvalidArgumentException('Geçersiz parsel');
        $xs=array_column($points,0);$ys=array_column($points,1);$w=min($xs);$e=max($xs);$s=min($ys);$n=max($ys);
        if($e-$w>.2||$n-$s>.2||$e<=$w||$n<=$s)throw new \InvalidArgumentException('Parsel kapsamı çok büyük');
        $cols=max(3,min(41,(int)ceil(($e-$w)*111195*cos(deg2rad(($s+$n)/2))/30)));
        $rows=max(3,min(41,(int)ceil(($n-$s)*111195/30)));
        $samples=[];
        for($j=0;$j<$rows;$j++)for($i=0;$i<$cols;$i++){
            $p=[$w+($e-$w)*($i+.5)/$cols,$s+($n-$s)*($j+.5)/$rows];
            if(self::inside($p,$polygons))$samples[]=$p;
        }
        // Boundary vertices ensure narrow/small parcels are represented too.
        foreach($polygons as $polygon)foreach(array_slice($polygon[0],0,-1) as $p)$samples[]=$p;
        $heights=[];$slopes=[];$step=1/3600;
        foreach($samples as [$lon,$lat]){
            $z=$this->height($lon,$lat);$l=$this->height($lon-$step,$lat);$r=$this->height($lon+$step,$lat);$b=$this->height($lon,$lat-$step);$a=$this->height($lon,$lat+$step);
            if(in_array(null,[$z,$l,$r,$b,$a],true))return ['available'=>false,'message'=>'veri yok'];
            $heights[]=$z;$dx=($r-$l)/(2*$step*111195*cos(deg2rad($lat)));$dy=($a-$b)/(2*$step*111195);
            $slopes[]=100*sqrt($dx*$dx+$dy*$dy);
        }
        if(!$heights)return ['available'=>false,'message'=>'veri yok'];
        return ['available'=>true,'mean'=>round(array_sum($heights)/count($heights),1),'min'=>round(min($heights),1),'max'=>round(max($heights),1),'slope_percent'=>round(array_sum($slopes)/count($slopes),1),'samples'=>count($heights),'source'=>'NASA/NGA SRTM GL1 · USGS / OpenTopography · 30 m · EGM96','message'=>'30 m sayısal yükseklik modelinden yaklaşık örnekleme; küçük parsellerde ayrıntılı arazi ölçümü değildir.'];
    }

    private static function inside(array $p,array $polygons): bool
    {
        $inRing=static function(array $ring)use($p):bool{$inside=false;for($i=0,$j=count($ring)-1;$i<count($ring);$j=$i++){
            [$xi,$yi]=$ring[$i];[$xj,$yj]=$ring[$j];if(($yi>$p[1])!==($yj>$p[1])&&$p[0]<($xj-$xi)*($p[1]-$yi)/($yj-$yi)+$xi)$inside=!$inside;
        }return $inside;};
        foreach($polygons as $polygon)if($inRing($polygon[0])){foreach(array_slice($polygon,1)as$hole)if($inRing($hole))continue 2;return true;}return false;
    }
}
