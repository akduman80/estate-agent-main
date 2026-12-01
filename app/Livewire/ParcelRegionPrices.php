<?php
namespace App\Livewire;

use App\Services\ParcelToolStore;
use App\Support\ParcelToolAccess;
use Livewire\Component;
use Livewire\Attributes\Locked;

class ParcelRegionPrices extends Component
{
    public string $city='';public string $district='';public string $neighborhood='';public string $category='Arsa';public string $price='';
    #[Locked] public string $revision='';
    public string $message='';
    public function mount(): void { ParcelToolAccess::authorize();$this->revision=app(ParcelToolStore::class)->revision('regions'); }
    public function save(): void
    {
        ParcelToolAccess::authorize();
        $row=$this->validate(['city'=>'required|string|max:120','district'=>'required|string|max:120','neighborhood'=>'required|string|max:120','category'=>'required|in:Arsa,Tarla','price'=>'required|numeric|min:0.01|max:1000000000000']);
        foreach(['city','district','neighborhood'] as $name)$row[$name]=trim($row[$name]);
        $row['price']=(float)$row['price'];$row['updated_at']=now()->toIso8601String();$row['updated_by']=auth()->id();
        $store=app(ParcelToolStore::class);$key=$store::regionKey($row);
        $store->update('regions',function($rows)use($key,$row){$rows[$key]=$row;return $rows;},$this->revision);
        $this->revision=$store->revision('regions');$this->message='Bölge fiyatı kaydedildi.';
    }
    public function edit(string $key): void
    {
        ParcelToolAccess::authorize();$store=app(ParcelToolStore::class);$row=$store->read('regions')[$key]??null;abort_unless($row,404);
        foreach(['city','district','neighborhood','category','price']as$name)$this->$name=(string)$row[$name];$this->revision=$store->revision('regions');
    }
    public function remove(string $key): void
    {
        ParcelToolAccess::authorize();abort_unless(preg_match('/^[a-f0-9]{64}$/D',$key),422);$store=app(ParcelToolStore::class);
        $store->update('regions',function($rows)use($key){unset($rows[$key]);return $rows;},$this->revision);$this->revision=$store->revision('regions');$this->message='Bu bölge fiyatı kaldırıldı.';
    }
    public function render()
    {
        ParcelToolAccess::authorize();return view('livewire.parcel-region-prices',['rows'=>app(ParcelToolStore::class)->read('regions')]);
    }
}
