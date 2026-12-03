<x-filament-panels::page>
    <x-filament::section>
        <p>İzinli dosya veya manuel giriş → danışman eşleştirme → karşılaştırma → seçilenleri taslak kaydetme.</p>
        <p>API bağlantısı için Sahibinden sözleşmesi ve platform onayı gerekir. Bu modül mağazayı taramaz, erişim kısıtlamalarını aşmaz. Resmî ZIP dosyası, ilan JSON’u ve fotoğraflarıyla birlikte desteklenir.</p>
        <p>Yeni ilanlar yayına açılmaz. EİDS ve mevcut onay süreci ilan yönetimi ekranından tamamlanır. Ortak yayınlanmış ilanlar yalnız raporlanır; mevcut fotoğraflar silinmez.</p>
    </x-filament::section>
    <form wire:submit="prepare" class="space-y-6">
        {{ $this->form }}
        @error('source') <p role="alert">{{ $message }}</p> @enderror
        @error('import') <p role="alert">{{ $message }}</p> @enderror
        <x-filament::button type="submit" wire:loading.attr="disabled">Aktarım önizleme ve karşılaştırma</x-filament::button>
    </form>
    @if($preview)
        <x-filament::section heading="Karşılaştırma ve seçim">
            <p>Kaynak: {{ count($preview) }} satır / {{ count(array_unique(array_column($preview, 'external_id'))) }} farklı ilan.
                Yeni: {{ collect($preview)->where('state', 'new')->count() }};
                ortak: {{ collect($preview)->where('state', 'common')->count() }};
                mükerrer: {{ collect($preview)->where('state', 'duplicate')->count() }};
                eşleştirme incelemesi: {{ collect($preview)->where('state', 'review')->count() }}.</p>
            <p>Her satır varsayılan olarak atlanır. Toplu işlem için birden fazla satır seçin. Benzer mevcut ilanlar incelenmeden yeni kayıt açılamaz.</p>
            @foreach(collect($preview)->groupBy('advisor') as $advisor => $items)
                <p>{{ $advisor }}: {{ $items->count() }} kaynak ilan.</p>
            @endforeach
            <div class="space-y-6">
                @foreach($preview as $i => $row)
                    <article wire:key="import-row-{{ $i }}" class="space-y-3 rounded-xl border p-4" style="overflow-wrap:anywhere;min-width:0">
                        <h3>#{{ $row['external_id'] }} — {{ $row['title'] }}</h3>
                        @if(($row['source_id_kind'] ?? '') === 'opaque_export_id') <p>Bu değer resmî dosyanın kaynak kodudur; gerçek sayısal Sahibinden ilan numarası dosyada bulunmuyor.</p> @endif
                        @foreach($row['warnings'] ?? [] as $warning) <p>{{ $warning }}</p> @endforeach
                        <p>{{ $row['advisor'] }} · {{ ['new'=>'Yeni', 'common'=>'Ortak', 'review'=>'Olası eşleşme: inceleyin', 'duplicate'=>'Mükerrer / çakışma'][$row['state']] }}
                            @if($row['listing_id']) · Site ilanı #{{ $row['listing_id'] }} @endif
                        </p>
                        @if($row['assignment_error']) <p role="alert">{{ $row['assignment_error'] }}</p> @endif
                        <details><summary>Aktarılacak bilgiler ve tüm fotoğraf adları</summary><pre style="white-space:pre-wrap;overflow-wrap:anywhere">{{ json_encode($row['source'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre></details>
                        @if($row['missing_photos']) <p>Yüklenmesi gereken fotoğraflar: {{ implode(', ', $row['missing_photos']) }}</p> @endif
                        @if($row['state'] === 'review') <p>İncelenecek mevcut ilanlar: {{ implode(', ', $row['candidates']) }}. Kaynak numarası doğrulanmadan aktarım yapılmaz.</p> @endif
                        @foreach($row['differences'] as $field => $difference)
                            <details><summary>{{ $field }} farkı</summary><pre style="white-space:pre-wrap;overflow-wrap:anywhere">{{ json_encode($difference, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre></details>
                        @endforeach
                        @if(in_array($row['state'], ['new','common','review']) && !$row['assignment_error'])
                            <label>İşlem
                                <select wire:model="choices.{{ $i }}.action" style="color:#111;background:#fff;max-width:100%">
                                    <option value="skip">Atla</option>
                                    @if($row['state'] === 'new') <option value="create">Yeni taslak oluştur</option>
                                    @elseif($row['state'] === 'review') <option value="link">Doğruladığım mevcut ilanla kaynak numarasını eşleştir</option>
                                    @else <option value="update">Seçili alanları güncelle (yalnız taslak)</option> @endif
                                </select>
                            </label>
                            @if($row['state'] === 'review')
                                <label>Doğruladığınız mevcut ilan
                                    <select wire:model="choices.{{ $i }}.listing_id" style="color:#111;background:#fff;max-width:100%">
                                        <option value="">Seçin</option>
                                        @foreach($row['candidates'] as $candidate) <option value="{{ $candidate }}">#{{ $candidate }}</option> @endforeach
                                    </select>
                                </label>
                                <p>Bu işlem yalnız kaynak numarası bağlantısını kaydeder. Mevcut fiyat, açıklama, fotoğraflar ve yayın durumu korunur. Sonrasında yeniden karşılaştırın.</p>
                            @endif
                            @if($row['state'] === 'common')
                                <div class="flex flex-wrap gap-4">
                                    @foreach(['price'=>'Fiyat', 'description'=>'Açıklama', 'photos'=>'Fotoğrafları ekle (silme yok)'] as $field=>$label)
                                        <label><input type="checkbox" value="{{ $field }}" wire:model="choices.{{ $i }}.fields"> {{ $label }}</label>
                                    @endforeach
                                </div>
                            @endif
                        @endif
                    </article>
                @endforeach
            </div>
            @if($previewKey)
                <x-filament::button wire:click="transfer" wire:confirm="Seçili yeni ilanlar taslak kaydedilecek; seçilen taslak alanları veya kaynak numarası eşleştirmeleri uygulanacak. Devam edilsin mi?" wire:loading.attr="disabled">Seçilen işlemleri uygula</x-filament::button>
            @endif
            <x-filament::button color="gray" wire:click="downloadReport">Sonuç raporunu indir</x-filament::button>
        </x-filament::section>
    @endif
    @if($results)
        <x-filament::section heading="Aktarım sonuçları">
            <p>Yeni taslak: {{ collect($results)->where('result','created_draft')->count() }};
                eşleştirilen mevcut: {{ collect($results)->where('result','linked_existing')->count() }};
                güncellenen taslak: {{ collect($results)->where('result','updated_draft')->count() }};
                başarısız: {{ collect($results)->where('result','failed')->count() }}.</p>
            @foreach($results as $result)
                <p style="overflow-wrap:anywhere">#{{ $result['external_id'] ?? '?' }} · {{ $result['advisor'] ?? '' }} · {{ $result['result'] }} · {{ $result['reason'] ?? ('Site ilanı #'.($result['listing_id'] ?? '')) }}</p>
            @endforeach
        </x-filament::section>
    @endif
</x-filament-panels::page>
