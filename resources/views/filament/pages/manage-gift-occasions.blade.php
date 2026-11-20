<x-filament-panels::page>
    <p>Bu bölüm yalnız Hediye Mağazası’nı yönetir. Varsayılan reklamlar 15 gün önce başlar. Dinî günler Diyanet’in doğrulanmış yerel takviminden alınır.</p>
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}
        <div class="flex flex-wrap gap-3">
            <x-filament::button type="submit" wire:loading.attr="disabled">Ayarları kaydet</x-filament::button>
            <x-filament::button type="button" color="gray" wire:click="preview" wire:loading.attr="disabled">Kaydetmeden önizle</x-filament::button>
        </div>
    </form>
    @if($previewHtml)
        <section aria-label="Kaydedilmemiş reklam önizlemesi">
            <h2>Önizleme · Taslak ayarlar</h2>
            <p>Takvimde bir güne dokunarak o günün tasarımını inceleyebilirsiniz. Zamanlama, Türkiye’de bugünün tarihine göre çalışır.</p>
            <iframe title="Özel günler reklam önizlemesi" sandbox="allow-scripts" srcdoc="{{ $previewHtml }}" style="width:100%;height:850px;border:1px solid #cbd5e1;border-radius:16px;background:white" wire:key="{{ hash('sha256', $previewHtml) }}"></iframe>
        </section>
    @endif
</x-filament-panels::page>
