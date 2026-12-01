<?php
$installation=$argv[1]??dirname(__DIR__);require $installation.'/vendor/autoload.php';
$app=require $installation.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach(['Services/ParcelToolStore','Support/ParcelToolAccess','Livewire/ParcelRegionPrices']as$file)require_once dirname(__DIR__).'/app/'.$file.'.php';
require_once dirname(__DIR__).'/app/Http/Controllers/ParcelPriceController.php';
function check($condition,$message){if(!$condition){fwrite(STDERR,'FAIL: '.$message."\n");exit(1);}}
$dir=sys_get_temp_dir().'/parcel-regions-test-'.getmypid();$store=new App\Services\ParcelToolStore($dir);$app->instance(App\Services\ParcelToolStore::class,$store);
$manager=new App\Livewire\ParcelRegionPrices;
try{$manager->mount();check(false,'Guest must be denied');}catch(Symfony\Component\HttpKernel\Exception\HttpException $e){check($e->getStatusCode()===403,'Guest 403');}
$user=new App\Models\User(['role'=>'individual','account_status'=>'active']);$user->email_verified_at=now();auth()->setUser($user);check(!App\Support\ParcelToolAccess::admin(),'Non-admin denied');
$user->role=App\Enums\UserRole::SUPERVISOR;check(App\Support\ParcelToolAccess::admin(),'Supervisor allowed');
$manager->mount();$manager->city='Osmaniye';$manager->district='Merkez';$manager->neighborhood='Yaverpaşa';$manager->category='Arsa';$manager->price='2500';$manager->save();
$place=['city'=>'OSMANİYE','district'=>'Merkez','neighborhood'=>'Yaverpaşa Mahallesi','category'=>'Arsa'];
check($store->regionPrice($place)['price']===2500,'Normalized region and price');
$place['category']='Tarla';check($store->regionPrice($place)===null,'Arsa and Tarla separation');
$manager->category='Tarla';$manager->price='1000';$manager->save();check(count($store->read('regions'))===2,'Separate category rows');
$manager->price='-1';try{$manager->save();check(false,'Invalid price accepted');}catch(Illuminate\Validation\ValidationException){}
$old=$store->revision('regions');$store->update('regions',fn($rows)=>$rows+['concurrency'=>[]]);
try{$store->update('regions',fn($rows)=>[], $old);check(false,'Stale write accepted');}catch(Illuminate\Validation\ValidationException){}
auth()->forgetUser();try{$manager->remove(array_key_first($store->read('regions')));check(false,'Guest write accepted');}catch(Symfony\Component\HttpKernel\Exception\HttpException){}
$insufficient=['count'=>4,'price_per_m2'=>null,'message'=>'yeterli veri yok'];
$fallback=App\Http\Controllers\ParcelPriceController::withRegion($insufficient,['price'=>2500]);check($fallback['price_per_m2']===2500.0&&$fallback['source']==='region','Four listings: region fallback');
check(App\Http\Controllers\ParcelPriceController::withRegion($insufficient,null)['price_per_m2']===null,'No listings/region: no value');
check(App\Http\Controllers\ParcelPriceController::withRegion(['count'=>5,'price_per_m2'=>3000],['price'=>2500])['price_per_m2']===3000,'Five listings: listing average priority');
echo "PASS: guest/non-admin denial, admin save, validation, category separation, Turkish matching and concurrent-write protection; production data untouched\n";
