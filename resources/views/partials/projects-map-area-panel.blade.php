<section data-file-panel hidden>
    <h3>Sınır dosyası yükle</h3>
    <p class="project-explorer__text">KML, KMZ, GeoJSON veya DXF dosyasındaki sınır haritada açılır; alanı, çevresi ve kenarları hesaplanır.</p>
    <button type="button" class="project-explorer__primary" data-file-choose>Dosya seç</button>
    <input type="file" data-area-file accept=".kml,.kmz,.geojson,.json,.dxf" hidden aria-label="Sınır dosyası">
    <label data-file-system-label hidden>Dosyanın koordinat sistemi<select data-file-system><option value="">Seçin</option></select></label>
    <p class="project-explorer__text" data-file-status role="status" aria-live="polite"></p>
    <div class="project-explorer__tip">
        <strong>Parselin gerçek sınırı için</strong>
        <ol>
            <li><a href="https://parselsorgu.tkgm.gov.tr/" target="_blank" rel="noopener noreferrer">Resmî Parsel Sorgu</a> sayfasına kendi e-Devlet hesabınızla girin.</li>
            <li>Parseli bulup sınırını KML, GeoJSON veya DXF olarak indirin.</li>
            <li>İndirdiğiniz dosyayı buradan açın.</li>
        </ol>
    </div>
    <p class="project-explorer__hint">Dosya tarayıcınızda okunur, sunucuya gönderilmez. Dosyayı kullanma hakkı size ait olmalıdır. En fazla 5 MB.</p>
</section>
<section data-area-details hidden>
    <h3>Ölçüm sonucu</h3>
    <p class="project-explorer__badge" data-area-source></p>
    <label data-area-picker-label hidden>Dosyadaki alanlar<select data-area-picker></select></label>
    <p class="project-explorer__error" data-area-error hidden></p>
    <div data-area-ready hidden>
        <div class="project-explorer__figures">
            <div class="project-explorer__figure--main"><span>Alan</span><strong data-area-m2></strong><small><span data-area-donum></span> · <span data-area-hectare></span></small></div>
            <div><span>Toplam çevre</span><strong data-area-perimeter></strong><small data-area-holes hidden>İç boşluklar alandan düşüldü; çevre yalnız dış sınırdır.</small></div>
        </div>
        <dl>
            <div data-area-address-row hidden><dt>Adres</dt><dd><span data-area-address></span> <small>(OpenStreetMap)</small></dd></div>
            <div><dt>Merkez</dt><dd data-area-center></dd></div>
        </dl>
        <details class="project-explorer__more"><summary data-area-edge-title>Kenar uzunlukları</summary><ul data-area-edges></ul></details>
        <details class="project-explorer__more"><summary>Köşe koordinatları</summary><ol data-area-corners></ol></details>
        <details class="project-explorer__more" data-declare-box>
            <summary>Ada, parsel ve tapu bilgisi ekle</summary>
            <p class="project-explorer__badge" data-kind="user" data-declare-badge hidden></p>
            <div class="project-explorer__grid">
                <label>İl<input data-declare="city" maxlength="60" autocomplete="off"></label>
                <label>İlçe<input data-declare="district" maxlength="60" autocomplete="off"></label>
                <label>Mahalle<input data-declare="neighborhood" maxlength="80" autocomplete="off"></label>
                <label>Nitelik<input data-declare="quality" maxlength="120" placeholder="Arsa, tarla…" autocomplete="off"></label>
                <label>Ada<input data-declare="block" maxlength="12" inputmode="numeric" autocomplete="off"></label>
                <label>Parsel<input data-declare="parcel" maxlength="12" inputmode="numeric" autocomplete="off"></label>
            </div>
            <label>Tapuda yazan yüzölçümü (m²)<input data-declare="deedArea" maxlength="20" inputmode="decimal" autocomplete="off"></label>
            <p class="project-explorer__hint">Tapu yüzölçümü ayrı bilgidir; yukarıdaki geometrik ölçümü değiştirmez.</p>
        </details>
        <div class="project-explorer__grid project-explorer__grid--actions">
            <button type="button" class="project-explorer__primary" data-area-split>Alanı böl</button>
            <button type="button" data-area-share>Paylaş</button>
            <button type="button" data-area-copy>Sonucu kopyala</button>
            <a data-area-google target="_blank" rel="noopener noreferrer">Google Maps'te aç</a>
            <a data-area-directions target="_blank" rel="noopener noreferrer">Yol tarifi al</a>
        </div>
        <label data-area-share-fallback hidden>Ölçüm metni<textarea data-area-share-text rows="8" readonly></textarea></label>
    </div>
    <div class="project-explorer__grid project-explorer__grid--actions">
        <button type="button" data-area-edit>Köşeleri düzenle</button>
        <button type="button" data-area-clear>Ölçümü temizle</button>
    </div>
    <p class="project-explorer__hint">Resmî kadastro verisi değildir; resmî işlemlerde kullanılamaz.</p>
</section>
