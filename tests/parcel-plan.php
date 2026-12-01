<?php
$installation=$argv[1]??dirname(__DIR__);require $installation.'/vendor/autoload.php';$app=require $installation.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach(['Services/ParcelToolStore','Services/ParcelPlanStore','Support/ParcelToolAccess','Livewire/ParcelPlanManager','Http/Controllers/ParcelPlanController']as$file)require_once dirname(__DIR__).'/app/'.$file.'.php';
function check($condition,$message){if(!$condition){fwrite(STDERR,'FAIL: '.$message."\n");exit(1);}}
$dir=sys_get_temp_dir().'/parcel-plan-test-'.getmypid();$store=new App\Services\ParcelToolStore($dir);$app->instance(App\Services\ParcelToolStore::class,$store);
$manager=new App\Livewire\ParcelPlanManager;
try{$manager->save();check(false,'Guest save accepted');}catch(Symfony\Component\HttpKernel\Exception\HttpException $e){check($e->getStatusCode()===403,'Guest 403');}
$user=new App\Models\User(['role'=>'supervisor','account_status'=>'active']);$user->email_verified_at=now();auth()->setUser($user);
$identity=['city'=>'Osmaniye','district'=>'Merkez','neighborhood'=>'Yaverpaşa','block'=>'3022','parcel'=>'2'];$manager->selectParcel($identity);$key=$manager->parcelKey;
$placement=['corners'=>[[37.082,36.210],[37.0822,36.212],[37.080,36.2102]],'opacity'=>.45];
$manager->setPlacement($placement,$key);check($manager->placement==$placement,'Placement received: '.json_encode($manager->placement));
try{App\Services\ParcelPlanStore::placement(['corners'=>[[0,0],[0,0],[0,0]],'opacity'=>2]);check(false,'Invalid placement accepted');}catch(Illuminate\Validation\ValidationException){}
mkdir($dir,0770,true);$image=imagecreatetruecolor(80,60);$file=$dir.'/fixture.png';imagepng($image,$file);imagedestroy($image);
$plans=new App\Services\ParcelPlanStore;$plan=$plans->save($key,$identity,$placement,$file,$manager->revision);
check(is_file($plans->imagePath($plan['image'])),'Stored sanitized PNG');
check($plans->get($key)['placement']==$placement,'Persisted placement');
$manager->selectParcel($identity);check($manager->placement==$placement,'Reopen same parcel');
$revision=$manager->revision;$placement['opacity']=.3;$manager->setPlacement($placement,$key);$manager->save();check($plans->get($key)['placement']['opacity']===.3,'Update saved placement');
try{$plans->save($key,$identity,$placement,null,$revision);check(false,'Stale save accepted');}catch(Illuminate\Validation\ValidationException){}
$controller=new App\Http\Controllers\ParcelPlanController;$request=Illuminate\Http\Request::create('/projeler','GET',$identity);$json=$controller($request)->getData(true);check($json['available']&&$json['parcel_key']===$key,'Public read');
$request=Illuminate\Http\Request::create('/projeler','GET',$identity+['image'=>1]);check($controller($request)->headers->get('Content-Type')==='image/png','Public sanitized image');
$identity['parcel']='3';check(!$controller(Illuminate\Http\Request::create('/projeler','GET',$identity))->getData(true)['available'],'Different parcel no data');
try{$plans->imagePath('../../.env');check(false,'Path traversal accepted');}catch(Symfony\Component\HttpKernel\Exception\HttpException){}
auth()->forgetUser();try{$manager->setPlacement($placement,$key);check(false,'Guest editing accepted');}catch(Symfony\Component\HttpKernel\Exception\HttpException){}
echo "PASS: admin-only writes, image sanitizing, affine corners/opacity, save/reopen, isolated parcels, stale writes, public view and path validation\n";
