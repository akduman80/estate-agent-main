<section id="parcel-plan-manager" class="parcel-admin" aria-label="Yönetici imar planı yükleme">
    <h2>İmar planı yükle ve yerleştir</h2>
    <p role="status">{{ $message }}</p>
    <label>Belediyeden alınan JPG / PNG / PDF (ilk sayfa)<input data-plan-upload type="file" accept="image/jpeg,image/png,application/pdf" @disabled(!$parcelKey)></label>
    <p data-plan-upload-status aria-live="polite"></p>
    <p>Görsel yüklenince haritadaki merkez tutamacını sürükleyin. Döndürme ve boyut tutamaçlarını veya Parsel Araçları → Katmanlar kontrollerini kullanın.</p>
    <button type="button" wire:click="save" wire:loading.attr="disabled" @disabled(!$parcelKey)>İmar yerleşimini kaydet</button>
    @foreach($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
    <p>Bilgi amaçlıdır, resmi imar durumu belediyeden teyit edilmelidir</p>
</section>
