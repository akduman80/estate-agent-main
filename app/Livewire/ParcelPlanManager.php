<?php
namespace App\Livewire;

use App\Services\ParcelToolStore;
use App\Services\ParcelPlanStore;
use App\Support\ParcelToolAccess;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

class ParcelPlanManager extends Component
{
    use WithFileUploads;
    #[Locked] public array $identity=[];
    #[Locked] public string $parcelKey='';
    #[Locked] public string $revision='';
    public array $placement=[];
    public $image;
    public string $message='Haritada bir ada/parsel seçin.';
    public function mount(): void { ParcelToolAccess::authorize(); }
    #[On('parcel-plan-selected')]
    public function selectParcel(array $identity): void
    {
        ParcelToolAccess::authorize();$this->identity=ParcelPlanStore::identity($identity);$this->parcelKey=ParcelPlanStore::key($this->identity);$this->revision=app(ParcelToolStore::class)->revision('plan-'.$this->parcelKey);
        $this->placement=app(ParcelPlanStore::class)->get($this->parcelKey)['placement']??[];$this->image=null;$this->resetValidation();$this->message='Seçili parsel: '.implode(' / ',$this->identity);
    }
    public function updatedImage(): void
    {
        ParcelToolAccess::authorize();$this->validate(['image'=>'required|image|mimes:png,jpg,jpeg|max:2048']);
        if(!$this->parcelKey){$this->addError('image','Önce parsel seçin.');return;}
        $this->dispatch('parcel-plan-preview',url:$this->image->temporaryUrl(),parcelKey:$this->parcelKey);
        $this->message='Önizleme hazır. Haritada yerleştirip kaydedin.';
    }
    #[On('parcel-plan-placement')]
    public function setPlacement(array $placement,string $parcelKey): void
    {
        ParcelToolAccess::authorize();if(!hash_equals($this->parcelKey,$parcelKey))return;$this->placement=ParcelPlanStore::placement($placement);
    }
    public function save(): void
    {
        ParcelToolAccess::authorize();abort_unless($this->parcelKey,422);
        if($this->image)$this->validate(['image'=>'image|mimes:png,jpg,jpeg|max:2048']);
        $plan=app(ParcelPlanStore::class)->save($this->parcelKey,$this->identity,$this->placement,$this->image?->getRealPath(),$this->revision);
        $this->revision=app(ParcelToolStore::class)->revision('plan-'.$this->parcelKey);$this->image=null;$this->message='İmar planı yerleşimi kaydedildi.';
        $this->dispatch('parcel-plan-saved',parcelKey:$this->parcelKey);
    }
    public function render() { ParcelToolAccess::authorize();return view('livewire.parcel-plan-manager'); }
}
