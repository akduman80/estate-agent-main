<?php
// Run with a Laravel installation as argv[1]; all cache writes stay in /tmp.
$installation = $argv[1] ?? dirname(__DIR__);
require $installation.'/vendor/autoload.php';
$app = require $installation.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
require_once dirname(__DIR__).'/app/Http/Controllers/ParcelOsmController.php';
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use App\Http\Controllers\ParcelOsmController;
function check($condition, $message) { if (!$condition) { fwrite(STDERR, 'FAIL: '.$message."\n"); exit(1); } }
config(['cache.stores.file.path'=>sys_get_temp_dir().'/parcel-v2-osm-test-'.getmypid()]);
Cache::forgetDriver('file');
$request=Illuminate\Http\Request::create('/projeler','GET',['kind'=>'roads','south'=>37.05,'west'=>36.26,'north'=>37.06,'east'=>36.27]);
Http::fake([
    ParcelOsmController::SERVERS[0]=>Http::failedConnection(),
    ParcelOsmController::SERVERS[1]=>Http::response(['elements'=>[['type'=>'way','id'=>123]]]),
]);
$controller=new ParcelOsmController;
$data=$controller($request)->getData(true);
check($data['source']===ParcelOsmController::SERVERS[1] && $data['cached']===false,'Second server fallback');
$count=count(Http::recorded());
check($controller($request)->getData(true)['cached']===true,'Server file cache hit');
check(count(Http::recorded())===$count,'Cache must not call external services');
Illuminate\Support\Carbon::setTestNow(now()->addDays(8));
Http::swap(new Illuminate\Http\Client\Factory());
Http::fake([
    ParcelOsmController::SERVERS[0]=>Http::response([],503),
    ParcelOsmController::SERVERS[1]=>Http::response(['remark'=>'timeout','elements'=>[]]),
    ParcelOsmController::SERVERS[2]=>Http::response(['elements'=>[]]),
]);
$data=$controller($request)->getData(true);
check($data['source']===ParcelOsmController::SERVERS[2] && !$data['cached'],'Third server and 7-day expiry');
check(str_contains(ParcelOsmController::query('nearby',[37,36,37.1,36.1]),'school|hospital'),'Nearby query');
Illuminate\Support\Carbon::setTestNow();
echo "PASS: ordered timeout/HTTP/remark fallbacks, server cache, 7-day expiry, empty genuine result and nearby query\n";
