<?php
require dirname(__DIR__).'/app/Services/ParcelElevation.php';
use App\Services\ParcelElevation;
function check($condition,$message){if(!$condition){fwrite(STDERR,'FAIL: '.$message."\n");exit(1);}}
$dir=sys_get_temp_dir().'/parcel-dem-test-'.getmypid();mkdir($dir);
$path=$dir.'/N37E036.hgt';$file=fopen($path,'wb');
// Synthetic slope: 1 m rise per eastward sample, constant north/south.
$row='';for($i=0;$i<3601;$i++)$row.=pack('n',100+$i);
for($i=0;$i<3601;$i++)fwrite($file,$row);fclose($file);
$service=new ParcelElevation($dir);
check(abs($service->height(36.5,37.5)-1900)<.001,'Bilinear height');
$geometry=['type'=>'Polygon','coordinates'=>[[[36.499,37.499],[36.501,37.499],[36.501,37.501],[36.499,37.501],[36.499,37.499]]]];
$data=$service->statistics($geometry);
check($data['available'] && abs($data['mean']-1900)<.1,'Mean height');
check(abs($data['slope_percent']-100/(111195/3600*cos(deg2rad(37.5))))<.1,'Gradient percent');
check($data['min']<1900 && $data['max']>1900,'Extrema');
check($service->height(40,40)===null,'No outside data');
unset($service);unlink($path);rmdir($dir);
echo "PASS: local SRTM signed big-endian grid, bilinear interpolation, mean/min/max, slope percent and missing tiles\n";
if(isset($argv[1],$argv[2])){
    $real=json_decode(file_get_contents($argv[2]),true);
    $result=(new ParcelElevation($argv[1]))->statistics($real['parcel']['geometry']);
    check($result['available'],'Real Osmaniye parcel coverage');
    check($result['min']<=$result['mean']&&$result['mean']<=$result['max']&&$result['slope_percent']>=0,'Real statistics');
    echo json_encode($result,JSON_UNESCAPED_UNICODE)."\n";
}
