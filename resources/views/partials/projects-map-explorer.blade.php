@php($mapPicker = $mapPicker ?? false)
@php($parcelProvider = (bool) config('parcel_tools.provider_enabled'))
<section id="{{ $mapPicker ? 'listing-map-explorer' : 'projects-map-explorer' }}" class="project-explorer mb-8" data-map-measurements aria-label="{{ $mapPicker ? 'İlan konumu haritası' : 'Projeler Haritası' }}"
    data-records="{{ json_encode($mapProjects ?? [], JSON_UNESCAPED_UNICODE) }}"
    data-regions-url="{{ route('projects.map.regions') }}"
    @if($parcelProvider) data-parcel-url="{{ route('projects.parcel.lookup') }}" data-address-url="{{ route('projects.map.address') }}" @endif>
    <div class="project-explorer__header">
        <h2>{{ $mapPicker ? 'İlan konumu haritası' : 'Projeler Haritası' }}</h2>
        <span class="project-explorer__count" data-count></span>
        <button type="button" data-action="expand" aria-pressed="false">Tam ekran</button>
    </div>
    <div class="project-explorer__toolbar" aria-label="Harita araçları">
        <button type="button" data-action="address" aria-expanded="false">Ara</button>
        <button type="button" data-action="location">Konumum</button>
        <button type="button" data-measure-toggle aria-pressed="false">Mesafe ölç</button>
        @unless($mapPicker)
            <button type="button" data-area-start aria-pressed="false">Alan / çevre ölç</button>
            <button type="button" data-file-open>Dosya yükle</button>
            <span class="project-explorer__slot" data-split-slot></span>
        @endunless
        <a href="https://parselsorgu.tkgm.gov.tr/" target="_blank" rel="noopener noreferrer" title="TKGM sayfası yeni sekmede açılır; e-Devlet girişi gerekir">Resmî Parsel Sorgu ↗</a>
        @unless($mapPicker)<button type="button" data-area-show hidden>Ölçüm sonucu</button>@endunless
        <button type="button" data-action="selected" hidden>Seçilen konum</button>
        <details class="project-explorer__layers" data-layers-menu>
            <summary>Katmanlar</summary>
            <div class="project-explorer__layers-menu" aria-label="Harita görünümü ve katmanlar">
                <div class="project-explorer__layers-basemap">
                    <button type="button" data-basemap="normal" aria-pressed="true">Normal</button>
                    <button type="button" data-basemap="satellite" aria-pressed="false">Uydu</button>
                </div>
                <label><input type="checkbox" data-layer="ilan" checked> İlanlar</label>
                <label><input type="checkbox" data-layer="proje" checked> Projeler</label>
                @if($parcelProvider)<label><input type="checkbox" data-boundary checked> Parsel sınırı</label>@endif
            </div>
        </details>
    </div>
    <div class="project-explorer__measurement" data-measure-panel hidden>
        <p data-measure-status role="status" aria-live="polite">Başlangıç noktasını seçin</p>
        <div class="project-explorer__measure-actions">
            <button type="button" data-measure-clear>Temizle</button>
            <button type="button" data-measure-close>Kapat</button>
        </div>
    </div>
    @unless($mapPicker)@include('partials.projects-map-area-bar')@endunless
    <div class="project-explorer__body">
        <div id="{{ $mapPicker ? 'listing-project-map' : 'project-map' }}" class="project-explorer__map" aria-label="İlan ve proje konumları"></div>
        <aside class="project-explorer__panel" data-panel hidden>
            <button type="button" class="project-explorer__close" data-action="close" aria-label="Harita panelini kapat">×</button>
            <{{ $mapPicker ? 'div' : 'form' }} data-address-form hidden>
                <div class="project-explorer__tabs" role="group" aria-label="Arama türü">
                    <button type="button" data-action="address" aria-pressed="true">Adres</button>
                    <button type="button" data-action="parcel" aria-pressed="false">{{ $parcelProvider ? 'Ada / Parsel' : 'Mahalle seç' }}</button>
                </div>
                <label for="{{ $mapPicker ? 'listing-address-query' : 'project-address-query' }}">İl, ilçe, mahalle/köy, sokak ve kapı numarası</label>
                <div class="project-explorer__search-row">
                    <input id="{{ $mapPicker ? 'listing-address-query' : 'project-address-query' }}" name="q" type="search" maxlength="250" placeholder="Osmaniye Merkez Raufbey" @required(! $mapPicker) data-search-required>
                    <button type="button" data-action="voice" aria-label="Türkçe sesli arama">🎙</button>
                    <button type="{{ $mapPicker ? 'button' : 'submit' }}" data-search-submit>Ara</button>
                </div>
                <p class="project-explorer__hint">Adres araması OpenStreetMap Nominatim üzerinden yapılır.</p>
            </{{ $mapPicker ? 'div' : 'form' }}>
            <{{ $mapPicker ? 'div' : 'form' }} data-parcel-form hidden>
                <div class="project-explorer__tabs" role="group" aria-label="Arama türü">
                    <button type="button" data-action="address" aria-pressed="false">Adres</button>
                    <button type="button" data-action="parcel" aria-pressed="true">{{ $parcelProvider ? 'Ada / Parsel' : 'Mahalle seç' }}</button>
                </div>
                <label>İl<select name="province" @required(! $mapPicker) data-search-required><option value="">İl seçin</option></select></label>
                <label>İlçe<select name="district" @required(! $mapPicker) data-search-required disabled><option value="">Önce il seçin</option></select></label>
                <label>Mahalle / Köy<select name="neighborhood" @required(! $mapPicker) data-search-required disabled><option value="">Önce ilçe seçin</option></select></label>
                @if($parcelProvider)
                <div class="project-explorer__search-row">
                    <label>Ada<input name="block" inputmode="numeric" pattern="[0-9]{1,12}" maxlength="12" @required(! $mapPicker) data-search-required></label>
                    <label>Parsel<input name="parcel" inputmode="numeric" pattern="[0-9]{1,12}" maxlength="12" @required(! $mapPicker) data-search-required></label>
                </div>
                @endif
                <button type="{{ $mapPicker ? 'button' : 'submit' }}" data-search-submit>{{ $parcelProvider ? 'Parseli Bul' : 'Mahalleyi haritada aç' }}</button>
                @unless($parcelProvider)<p class="project-explorer__hint">Ada ve parsel sorgusu TKGM'nin resmî sayfasında, e-Devlet girişiyle yapılır.</p>@endunless
            </{{ $mapPicker ? 'div' : 'form' }}>
            <div data-results hidden aria-label="Adres sonuçları"></div>
            <section data-location-details hidden>
                <h3>Seçilen konum</h3>
                <dl>
                    @foreach(['address' => 'Adres', 'city' => 'İl', 'district' => 'İlçe', 'neighborhood' => 'Mahalle / Köy', 'street' => 'Sokak', 'door' => 'Kapı numarası', 'block' => 'Ada', 'parcel' => 'Parsel', 'area' => 'Alan (m²)', 'perimeter' => 'Parsel çevresi', 'quality' => 'Nitelik', 'coordinates' => 'Koordinatlar'] as $field => $label)
                        <div hidden><dt>{{ $label }}</dt><dd data-field="{{ $field }}"></dd></div>
                    @endforeach
                </dl>
                <label data-door-choice-label hidden>Kapı kaydı seçin<select data-door-choice aria-label="Kayıtlı sokak ve kapı numarası"></select></label>
                <p class="project-explorer__hint" data-address-source></p>
                <div class="project-explorer__map-actions">
                    <a data-google target="_blank" rel="noopener noreferrer">Google Maps'te aç</a>
                    <a data-directions target="_blank" rel="noopener noreferrer">Yol tarifi al</a>
                </div>
                <div class="project-explorer__location-actions">
                    <button type="button" data-action="share-location">Konumu Paylaş</button>
                </div>
                <label data-share-fallback hidden>Konum kartı bilgileri<textarea data-share-content rows="8" readonly aria-label="Paylaşılacak konum kartının tüm bilgileri"></textarea></label>
            </section>
            <section data-record-details hidden></section>
            @unless($mapPicker)@include('partials.projects-map-area-panel')@endunless
        </aside>
    </div>
    <p class="project-explorer__status" data-status role="status" aria-live="polite">Harita yükleniyor…</p>
    <p class="project-explorer__hint project-explorer__attribution">Adres bilgileri OpenStreetMap üzerinden sorgulanır. Çizilen veya dosyadan açılan sınırlar resmî kadastro verisi değildir.</p>
</section>
