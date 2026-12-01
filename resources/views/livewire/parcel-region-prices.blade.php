<section class="parcel-admin" aria-label="Bölge m² Fiyatları">
    <h1>Bölge m² Fiyatları</h1>
    <p>Beşten az uygun satılık ilan varsa bu fiyat kullanılır. Arsa ve tarla fiyatları ayrı tutulur.</p>
    <form wire:submit="save">
        @foreach(['city'=>'İl','district'=>'İlçe','neighborhood'=>'Mahalle'] as $field=>$label)
            <label>{{ $label }}<input wire:model="{{ $field }}" required maxlength="120"></label>
        @endforeach
        <label>Taşınmaz türü<select wire:model="category"><option>Arsa</option><option>Tarla</option></select></label>
        <label>TL/m²<input wire:model="price" required type="number" min="0.01" max="1000000000000" step="0.01"></label>
        <button type="submit" wire:loading.attr="disabled">Kaydet</button>
    </form>
    @foreach($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
    <p role="status">{{ $message }}</p>
    <div class="parcel-admin__table"><table><thead><tr><th>İl / İlçe / Mahalle</th><th>Tür</th><th>TL/m²</th><th>İşlem</th></tr></thead><tbody>
    @forelse($rows as $key=>$row)
        <tr wire:key="{{ $key }}"><td>{{ $row['city'] }} / {{ $row['district'] }} / {{ $row['neighborhood'] }}</td><td>{{ $row['category'] }}</td><td>{{ number_format($row['price'],2,',','.') }}</td><td><button type="button" wire:click="edit('{{ $key }}')">Düzenle</button><button type="button" wire:click="remove('{{ $key }}')" wire:confirm="Bu bölge fiyatı kaldırılsın mı?">Kaldır</button></td></tr>
    @empty<tr><td colspan="4">veri yok</td></tr>@endforelse
    </tbody></table></div>
    <a href="/admin">Admin paneline dön</a> · <a href="/projeler">Projeler haritası</a>
</section>
