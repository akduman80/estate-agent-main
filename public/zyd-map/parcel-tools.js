(() => {
    'use strict';
    window.ZydParcelTools = (map, root, { onStart = () => {}, onMissing = () => {} } = {}) => {
        if (root.id !== 'projects-map-explorer' || !window.turf || !window.ZydParcelGeometry) return null;
        const L = window.L, g = window.ZydParcelGeometry, t = window.turf;
        const button = document.createElement('button');
        button.type = 'button'; button.textContent = 'Alan Bölme Taslağı'; button.dataset.splitToggle = ''; button.setAttribute('aria-expanded', 'false');
        (root.querySelector('[data-split-slot]') || root.querySelector('.project-explorer__toolbar')).append(button);
        const panel = document.createElement('section');
        panel.className = 'parcel-tools'; panel.hidden = true; panel.setAttribute('aria-label', 'Alan Bölme Taslağı');
        panel.innerHTML = `<div class="parcel-tools__heading"><h3>Alan Bölme Taslağı</h3><button type="button" data-pt="close">Kapat</button></div>
            <p class="parcel-tools__notice" data-pt="basis"></p>
            <div class="parcel-tools__split">
                <div class="parcel-tools__seg" role="group" aria-label="Bölme yöntemi"><button type="button" data-pt-mode="equal" aria-pressed="true">Eşit parça</button><button type="button" data-pt-mode="area" aria-pressed="false">m² ile</button><button type="button" data-pt-mode="size" aria-pressed="false">En × Boy</button></div>
                <div class="parcel-tools__row" data-pt-show="equal">
                    <div class="parcel-tools__field"><span id="parcel-tools-count-label">Parça</span><div class="parcel-tools__stepper"><button type="button" data-pt="count-down" aria-label="Parça sayısını azalt">−</button><input data-pt="count" type="number" min="2" max="50" step="1" value="4" inputmode="numeric" aria-labelledby="parcel-tools-count-label"><button type="button" data-pt="count-up" aria-label="Parça sayısını artır">+</button></div></div>
                    <div class="parcel-tools__field parcel-tools__grow"><span>Şekil</span><div class="parcel-tools__shapes" role="group" aria-label="Parça şekli">
                        <button type="button" data-pt-shape="strip" aria-pressed="true" title="Yan yana tam eşit şeritler"><svg viewBox="0 0 22 22" aria-hidden="true"><path d="M3 3h16v16H3zM8.3 3v16M13.6 3v16"/></svg>Şerit</button>
                        <button type="button" data-pt-shape="square" aria-pressed="false" title="Izgara şeklinde eşit bloklar"><svg viewBox="0 0 22 22" aria-hidden="true"><path d="M3 3h16v16H3zM11 3v16M3 11h16"/></svg>Kare</button>
                        <button type="button" data-pt-shape="tri" aria-pressed="false" title="Ortadan köşelere eşit üçgenler"><svg viewBox="0 0 22 22" aria-hidden="true"><path d="M3 3h16v16H3zM3 3l16 16M19 3L3 19"/></svg>Üçgen</button>
                    </div></div>
                </div>
                <div class="parcel-tools__row" data-pt-show="area" hidden><label class="parcel-tools__field parcel-tools__grow">Her parça kaç m²?<input data-pt="area" type="number" min="1" step="0.01" value="300" inputmode="decimal"></label></div>
                <div class="parcel-tools__row" data-pt-show="size" hidden><label class="parcel-tools__field parcel-tools__grow">En / cephe (m)<input data-pt="width" type="number" min="0.5" max="10000" step="0.01" value="12" inputmode="decimal"></label><label class="parcel-tools__field parcel-tools__grow">Boy (m)<input data-pt="depth" type="number" min="0.5" max="10000" step="0.01" value="20" inputmode="decimal"></label></div>
                <div class="parcel-tools__field"><span id="parcel-tools-road-label">Yol ayır</span><div class="parcel-tools__row">
                    <div class="parcel-tools__seg parcel-tools__grow" role="group" aria-labelledby="parcel-tools-road-label"><button type="button" data-pt-road="none" aria-pressed="true">Yok</button><button type="button" data-pt-road="mid" aria-pressed="false">Ortadan</button><button type="button" data-pt-road="side" aria-pressed="false">Kenardan</button></div>
                    <label class="parcel-tools__road-width" data-pt="road-width-box" hidden><input data-pt="road-width" type="number" min="1" max="60" step="0.5" value="7" inputmode="decimal" aria-label="Yol genişliği (metre)"> m</label>
                </div></div>
                <button type="button" class="parcel-tools__primary" data-pt="apply">Böl</button>
            </div>
            <p data-pt="status" role="status" aria-live="polite">Bölme şeklini seçip Böl'e basın.</p>
            <div data-pt="results" class="parcel-tools__results"></div>
            <div class="parcel-tools__actions parcel-tools__actions--three"><button type="button" data-pt="undo" disabled>Geri al</button><button type="button" data-pt="clear">Temizle</button><button type="button" data-pt="pdf" class="parcel-tools__pdf">PDF indir</button></div>
            <button type="button" class="parcel-tools__link" data-pt="split">Çizgiyi haritada kendim çizeceğim</button>
            <div data-pt="main"></div>
            <details class="parcel-tools__advanced"><summary>Gelişmiş araçlar</summary><div data-pt="extensions"></div></details>
            <p class="parcel-tools__notice">Bölme sonucu taslaktır; resmî ifraz işlemi, aplikasyon veya kadastro ölçümü değildir.</p>`;
        root.querySelector('.project-explorer__body').append(panel);
        // Panel açıkken masaüstünde arama panelinin yerini alır; telefonda haritanın altında durur.
        new MutationObserver(() => { root.classList.toggle('project-explorer--parcel-tools', !panel.hidden); map.invalidateSize(); }).observe(panel, { attributes: true, attributeFilter: ['hidden'] });
        const q = name => panel.querySelector(`[data-pt="${name}"]`);
        const format = n => Number(n).toLocaleString('tr-TR', { maximumFractionDigits: 2 });
        const message = s => { q('status').textContent = s; };
        const shapes = L.layerGroup().addTo(map), handles = L.layerGroup().addTo(map);
        let source = null, metadata = {}, key = '', parts = [], lines = [], picking = false, points = [];
        const colors = Array.from({length:500},(_,i)=>i<4?['#15803d','#ea580c','#7c3aed','#0284c7'][i]:'#'+[0,1,2].map(j=>Math.round(128+100*Math.cos((i*137.508+j*120)*Math.PI/180)).toString(16).padStart(2,'0')).join(''));
        let remainderPart=false, remainderSet=new Set();
        let roadParts = [], roadWidth = 0, history = [];
        const partName=i=>'P'+(i+1)+((remainderPart&&i===parts.length-1)||remainderSet.has(i)?' (artık parça)':'');
        const focusParcel=()=>{if(source)map.fitBounds(L.geoJSON(source).getBounds(),{padding:[45,45],maxZoom:20,animate:false});};
        const extensions = [];
        const section = (title, html, target = 'extensions') => {
            const node = document.createElement('details');
            const summary = document.createElement('summary'); summary.textContent = title; node.append(summary);
            const content = document.createElement('div'); content.innerHTML = html; node.append(content); q(target).append(node); return content;
        };
        const valuePanel = section('Değer hesabı', `<label>Metrekare fiyatı (TL)<input type="number" min="0" max="1000000000000" step="0.01" inputmode="decimal" data-price></label><label>Taşınmaz türü<select data-price-category><option>Arsa</option><option>Tarla</option></select></label><button type="button" data-average>Bölge ortalaması</button><output data-price-status></output><output data-values></output><p class="parcel-tools__notice" data-value-legal-notice>Bu değer, bölgedeki ilanlara dayanan yaklaşık bir tahmindir; lisanslı gayrimenkul değerleme raporu değildir.</p>`, 'main');
        const price = valuePanel.querySelector('[data-price]');
        const priceStatus = valuePanel.querySelector('[data-price-status]');
        extensions.push(() => {
            const amount = Number(price.value);
            valuePanel.querySelector('[data-values]').textContent = price.value !== '' && Number.isFinite(amount) && amount >= 0 && amount <= 1e12
                ? [['Alanın tamamı', source], ...parts.map((p, i) => [partName(i), p])].map(([name, p]) => `${name}: ${(g.area(p) * amount).toLocaleString('tr-TR', { style: 'currency', currency: 'TRY', maximumFractionDigits: 2 })}`).join('\n') : '';
        });
        price.addEventListener('input', renderValues);
        function renderValues() { extensions.forEach(fn => fn()); }
        valuePanel.querySelector('[data-average]').addEventListener('click', async event => {
            const snapshot = key;
            if (!metadata.city || !metadata.district || !metadata.neighborhood) { priceStatus.textContent = 'yeterli veri yok — il, ilçe ve mahalle gerekli'; return; }
            event.target.disabled = true; priceStatus.textContent = 'Hesaplanıyor…';
            try {
                const response = await fetch('/projeler?' + new URLSearchParams({ parcel_tools_price: '1', city: metadata.city, district: metadata.district, neighborhood: metadata.neighborhood,category:valuePanel.querySelector('[data-price-category]').value }), { signal: AbortSignal.timeout(15000), headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error();
                const reply = await response.json();
                if (snapshot !== key) return;
                priceStatus.textContent = `${reply.message} (${reply.count} ilan)`;
                if ((reply.count >= 5 || reply.source==='region') && Number.isFinite(reply.price_per_m2) && reply.price_per_m2 > 0) { price.value = reply.price_per_m2; render(); }
            } catch { if (snapshot === key) priceStatus.textContent = 'veri yok — ortalama alınamadı'; }
            finally { event.target.disabled = false; }
        });
        const autoPanel = section('Otomatik bölme', `<label>A parçası (m²)<input type="number" min="0.01" step="0.01" inputmode="decimal" data-target></label><label>Bölme yönü<select data-direction><option value="ns">Kuzey-güney</option><option value="ew">Doğu-batı</option><option value="edge">Seçilen kenara paralel</option></select></label><label>Paralel kenar<select data-edge></select></label><div class="parcel-tools__actions"><button type="button" data-auto>Alanı böl</button><label>Eşit parça sayısı<input data-equal-count type="number" min="2" max="50" step="1" value="2" inputmode="numeric"></label><button type="button" data-equal>Eşit parçalara böl</button></div><label>Başlangıç kenarı<select data-start-edge></select></label><p>Sabit parçalar seçilen kenarın bulunduğu taraftan başlar. Kenar kesim yönüne paralelse bu kenardan başlayın; dikse aynı taraftaki uç kullanılır.</p><h4>Karma bölme</h4><div data-fixed-rows></div><button type="button" data-add-fixed>Sabit parça ekle</button><label>Kalan alan<select data-remainder-mode><option value="count">Kalanı N eşit parçaya böl</option><option value="area">Kalanı X m²'lik parçalara böl</option></select></label><label>N / X değeri<input data-remainder-value type="number" min="0.01" step="0.01" value="2"></label><button type="button" data-mixed>Karma bölmeyi uygula</button><p>Çizginin yönü seçilir. A alanı ±1 m² doğrulukla hesaplanır. Karmaşık parsellerde başka yön gerekebilir.</p>`);
        const edgeChoice = autoPanel.querySelector('[data-edge]');
        const populateEdges = () => {
            const previous = edgeChoice.value; edgeChoice.replaceChildren();
            if (source) g.edges(source).forEach((edge,i) => { const option = document.createElement('option'); option.value=i; option.textContent=`Kenar ${i+1} (${format(g.length(edge))} m)`; edgeChoice.append(option); });
            const start=autoPanel.querySelector('[data-start-edge]');const old=start.value;start.replaceChildren(...[...edgeChoice.options].map(o=>o.cloneNode(true)));if([...start.options].some(o=>o.value===old))start.value=old;
            if ([...edgeChoice.options].some(o=>o.value===previous)) edgeChoice.value=previous;
            populateSizeEdges();
        };
        autoPanel.querySelector('[data-add-fixed]').addEventListener('click',()=>{
            const row=document.createElement('div');row.className='parcel-tools__fixed';row.innerHTML='<label>1 parça (m²)<input type="number" min="0.01" step="0.01" data-fixed-area inputmode="decimal"></label><button type="button">Satırı kaldır</button>';row.querySelector('button').onclick=()=>row.remove();autoPanel.querySelector('[data-fixed-rows]').append(row);
        });
        const autoSplit = equal => {
            onStart(); picking = false; edgeMode=false; renderFrontage(); handles.clearLayers();
            try {
                const direction = autoPanel.querySelector('[data-direction]').value;
                const edge = Number(edgeChoice.value);
                let result;
                const start=Number(autoPanel.querySelector('[data-start-edge]').value);
                if (equal==='mixed') result=g.mixed(source,[...autoPanel.querySelectorAll('[data-fixed-area]')].map(n=>Number(n.value)),autoPanel.querySelector('[data-remainder-mode]').value,Number(autoPanel.querySelector('[data-remainder-value]').value),direction,edge,start);
                else if (equal) result = g.equal(source, Number(autoPanel.querySelector('[data-equal-count]').value), direction, edge,start);
                else { const cut = g.automatic(source,Number(autoPanel.querySelector('[data-target]').value),direction,edge,source,start); result={parts:cut.parts,lines:[cut]}; }
                remainderPart=!!result.remainder; remainderSet=new Set(); roadParts=[]; parts=result.parts; lines=result.lines; draw(); message('Otomatik bölme tamamlandı. Alan hassasiyeti ±1 m².');
            } catch(e) { message(e.message); }
        };
        autoPanel.querySelector('[data-auto]').addEventListener('click',()=>autoSplit(false));
        autoPanel.querySelector('[data-equal]').addEventListener('click',()=>autoSplit(true));
        autoPanel.querySelector('[data-mixed]').addEventListener('click',()=>autoSplit('mixed'));
        // Ölçülü bölme: parseli verilen en × boy (veya m²) ölçüsünde ızgara parçalara ayırır.
        const sizePanel = section('Ölçülü bölme (en × boy / m²)', `<label>Ölçü türü<select data-size-mode><option value="wh">En × boy (m)</option><option value="square">Kare parça (m²)</option><option value="area">En (m) + parça alanı (m²)</option></select></label><label data-size-box="w">En / cephe (m)<input data-size-width type="number" min="0.5" max="10000" step="0.01" value="12" inputmode="decimal"></label><label data-size-box="h">Boy / derinlik (m)<input data-size-depth type="number" min="0.5" max="10000" step="0.01" value="12" inputmode="decimal"></label><label data-size-box="a" style="display:none">Parça alanı (m²)<input data-size-area type="number" min="0.25" max="100000000" step="0.01" value="144" inputmode="decimal"></label><label>Yerleşim<select data-size-direction><option value="edge">Ön kenara göre</option><option value="ns">En doğu-batı, boy kuzey-güney</option><option value="ew">En kuzey-güney, boy doğu-batı</option></select></label><label data-size-box="edge">Ön kenar (cephe)<select data-size-edge></select></label><label>Başlangıç ucu<select data-size-start><option value="0">Sol uç</option><option value="1">Sağ uç</option></select></label><label style="flex-direction:row;align-items:center"><input data-size-partial type="checkbox"> Sığmayan artık parçaları da göster</label><output data-size-info></output><div class="parcel-tools__actions"><button type="button" data-size-apply>Ölçüye göre böl</button></div><output data-size-summary></output><p>Örnek: 12 × 12 m veya 144 m² kare. Parçalar seçilen ön kenardan başlayarak sıra sıra dizilir; parsel sınırına sığmayan yerler artık alan olarak kalır. Yol, ifraz ve imar şartları hesaba katılmaz; çizim taslaktır.</p>`);
        const sizeField = name => sizePanel.querySelector(`[data-size-${name}]`);
        const sizeBox = name => sizePanel.querySelector(`[data-size-box="${name}"]`);
        const sizeEdge = sizeField('edge');
        const sizeEdgeLayer = L.layerGroup().addTo(map);
        const showSizeEdge = () => {
            sizeEdgeLayer.clearLayers();
            if (!source || sizeField('direction').value !== 'edge') return;
            const edge = g.edges(source)[Number(sizeEdge.value)];
            if (edge) L.geoJSON(edge,{interactive:false,style:{color:'#f59e0b',weight:8,opacity:0.9}}).addTo(sizeEdgeLayer);
        };
        function populateSizeEdges() {
            sizeEdge.replaceChildren(...[...edgeChoice.options].map(o=>o.cloneNode(true)));
            if (!source) return;
            const lengths = g.edges(source).map(edge=>g.length(edge));
            sizeEdge.value = String(lengths.indexOf(Math.max(...lengths)));
            sizeEdgeLayer.clearLayers();
        }
        const sizeDims = () => {
            const mode = sizeField('mode').value, w = Number(sizeField('width').value), h = Number(sizeField('depth').value), a = Number(sizeField('area').value);
            if (mode === 'square') { if (!Number.isFinite(a) || a <= 0) throw new Error('Parça alanını (m²) girin.'); return [Math.sqrt(a), Math.sqrt(a)]; }
            if (!Number.isFinite(w) || w <= 0) throw new Error('En / cephe ölçüsünü (m) girin.');
            if (mode === 'area') { if (!Number.isFinite(a) || a <= 0) throw new Error('Parça alanını (m²) girin.'); return [w, a / w]; }
            if (!Number.isFinite(h) || h <= 0) throw new Error('Boy / derinlik ölçüsünü (m) girin.');
            return [w, h];
        };
        const updateSizeInfo = () => {
            const mode = sizeField('mode').value;
            sizeBox('w').style.display = mode === 'square' ? 'none' : '';
            sizeBox('h').style.display = mode === 'wh' ? '' : 'none';
            sizeBox('a').style.display = mode === 'wh' ? 'none' : '';
            sizeBox('edge').style.display = sizeField('direction').value === 'edge' ? '' : 'none';
            try {
                const [w, h] = sizeDims();
                let text = `Parça ölçüsü: ${format(w)} × ${format(h)} m = ${format(w * h)} m²`;
                if (source) text += `\nParsel alanına göre en fazla ${Math.floor(g.area(source) / (w * h) + 0.001)} parça (parselin şekline göre daha az çıkabilir)`;
                sizeField('info').textContent = text;
            } catch (e) { sizeField('info').textContent = e.message; }
        };
        const gridSplit = (f, width, depth, direction, edgeIndex, fromEnd, partial, axis = null) => {
            if (![width, depth].every(n => Number.isFinite(n) && n >= 0.5 && n <= 10000)) throw new Error('En ve boy 0,5 ile 10.000 m arasında olmalı.');
            const projected = t.toMercator(f);
            // Mercator ölçek düzeltmesi: girilen metre, parselin enleminde Web Mercator birimine çevrilir.
            const k = g.mercatorScale(t.centroid(f).geometry.coordinates[1]);
            let u = direction === 'ew' ? [0, 1] : [1, 0], n = [-u[1], u[0]], n0 = null;
            if (direction === 'edge') {
                const chosen = g.edges(f)[edgeIndex];
                if (!chosen) throw new Error('Ön kenarı seçin.');
                const [a, b] = chosen.geometry.coordinates.map(p => t.toMercator(t.point(p)).geometry.coordinates);
                const len = Math.hypot(b[0] - a[0], b[1] - a[1]);
                if (!(len > 0)) throw new Error('Seçilen kenar çok kısa. Başka kenar seçin.');
                u = [(b[0] - a[0]) / len, (b[1] - a[1]) / len]; n = [-u[1], u[0]];
                const c = t.toMercator(t.centroid(f)).geometry.coordinates;
                if ((c[0] - a[0]) * n[0] + (c[1] - a[1]) * n[1] < 0) n = n.map(v => -v);
                n0 = a[0] * n[0] + a[1] * n[1];
            }
            // Sade bölme: cephe yönü ve başlangıç çizgisi (ör. yol kenarı) doğrudan verilebilir.
            if (axis) { u = axis.u; n = axis.n; n0 = axis.n0; }
            const us = [], vs = [];
            t.coordEach(projected, p => { us.push(p[0] * u[0] + p[1] * u[1]); vs.push(p[0] * n[0] + p[1] * n[1]); });
            const minU = Math.min(...us), maxU = Math.max(...us), minN = Math.min(...vs), maxN = Math.max(...vs);
            if (n0 === null) n0 = minN;
            const W = width * k, D = depth * k;
            const cols = Math.max(1, Math.ceil((maxU - minU) / W - 1e-9)), rowFrom = Math.floor((minN - n0) / D + 1e-9), rowTo = Math.ceil((maxN - n0) / D - 1e-9);
            if (cols * (rowTo - rowFrom) > 5000) throw new Error('Bu ölçüyle çok fazla parça çıkıyor. Daha büyük ölçü girin.');
            const s = fromEnd ? -1 : 1, uStart = fromEnd ? maxU : minU;
            const P = (x, y) => [u[0] * x + n[0] * y, u[1] * x + n[1] * y];
            const target = width * depth, tolerance = Math.max(0.5, target * 0.005);
            const full = [], rest = [];
            for (let r = rowFrom; r < rowTo; r++) for (let c = 0; c < cols; c++) {
                const x1 = uStart + s * c * W, x2 = uStart + s * (c + 1) * W, y1 = n0 + r * D, y2 = n0 + (r + 1) * D;
                const cell = t.polygon([[P(x1, y1), P(x2, y1), P(x2, y2), P(x1, y2), P(x1, y1)]]);
                let piece = null;
                try { piece = t.intersect(t.featureCollection([projected, cell])); } catch { piece = null; }
                if (!piece) continue;
                const wgs = t.toWgs84(piece), area = g.area(wgs);
                if (area < 0.05) continue;
                (Math.abs(area - target) <= tolerance ? full : rest).push(wgs);
            }
            const restArea = rest.reduce((sum, p) => sum + g.area(p), 0);
            const kept = partial ? rest.filter(p => g.area(p) >= 1) : [];
            if (!full.length && !kept.length) throw new Error(`Bu parsele ${format(width)} × ${format(depth)} m ölçüsünde tam parça sığmıyor. Ölçüyü küçültün veya yerleşimi / ön kenarı değiştirin.`);
            if (full.length + kept.length > 500) throw new Error('En fazla 500 parça gösterilebilir. Daha büyük ölçü girin.');
            return { parts: [...full, ...kept], full: full.length, rest: rest.length, restArea };
        };
        sizePanel.addEventListener('input', updateSizeInfo);
        sizePanel.addEventListener('change', () => { updateSizeInfo(); showSizeEdge(); });
        sizeField('apply').addEventListener('click', () => {
            onStart(); picking = false; edgeMode = false; renderFrontage(); handles.clearLayers();
            try {
                if (!source) throw new Error('Önce bir alan çizin veya dosya yükleyin.');
                const [w, h] = sizeDims(), partial = sizeField('partial').checked;
                const result = gridSplit(source, w, h, sizeField('direction').value, Number(sizeEdge.value), sizeField('start').value === '1', partial);
                remainderPart = false; roadParts = []; parts = result.parts; lines = [];
                remainderSet = new Set(parts.map((_, i) => i).filter(i => i >= result.full));
                draw(); showSizeEdge();
                let text = `${format(w)} × ${format(h)} m (${format(w * h)} m²) ölçüsünde ${result.full} tam parça çıktı.`;
                if (result.rest) text += ` Sığmayan artık alan: ${format(result.restArea)} m²${partial ? '' : ' (haritada gösterilmiyor)'}.`;
                sizeField('summary').textContent = text; message(text);
            } catch (e) { sizeField('summary').textContent = e.message; message(e.message); }
        });
        let edgeMode = false, frontEdges = new Set(), autoFrontage = null;
        const edgeLayer = L.layerGroup().addTo(map);
        const roadPanel = section('Yol cephesi', `<div class="parcel-tools__actions"><button type="button" data-roads>OSM yollarını bul</button><button type="button" data-manual-road>Kenar seç / yol cephesi işaretle</button><button type="button" data-road-clear>İşaretleri temizle</button></div><output data-frontage>Henüz işaretlenmedi.</output><p>OSM tespiti yol eksenine 12 m yakınlık ve yön uyumuna dayanır; yaklaşık değerdir. Eksik yol verisinde kenarı elle işaretleyin. Numaralı kenara dokunarak seçimi açıp kapatın.</p>`);
        const frontageOutput = roadPanel.querySelector('[data-frontage]');
        const renderFrontage = () => {
            edgeLayer.clearLayers();
            if (!source) return;
            const edges = g.edges(source);
            for (const [i,edge] of edges.entries()) {
                if (frontEdges.has(i)) L.geoJSON(edge,{interactive:false,style:{color:'#dc2626',weight:7}}).addTo(edgeLayer);
                if (edgeMode) {
                    const point=t.along(edge,t.length(edge)/2);
                    const mark = L.marker([point.geometry.coordinates[1],point.geometry.coordinates[0]],{title:`Kenar ${i+1}: yol cephesi seç`,icon:L.divIcon({className:'parcel-tools__edge',html:String(i+1),iconSize:[32,32],iconAnchor:[16,16]})}).addTo(edgeLayer);
                    mark.on('click',()=>toggleFront(i));
                }
            }
            const rows=[...frontEdges].map(i=>({index:i,length:autoFrontage?.find(r=>r.index===i)?.length ?? g.length(edges[i])}));
            frontageOutput.textContent=rows.length ? rows.map(r=>`Kenar ${r.index+1}: ${format(r.length)} m`).join('\n')+`\nToplam yol cephesi: ${format(rows.reduce((n,r)=>n+r.length,0))} m (${autoFrontage?'OSM yaklaşık':'elle işaretlendi'})` : 'Henüz işaretlenmedi.';
        };
        const toggleFront = i => { autoFrontage=null; if(frontEdges.has(i)) frontEdges.delete(i); else frontEdges.add(i); renderFrontage(); render(); };
        const overpass = async (kind,bounds) => {
            const [west,south,east,north]=bounds;
            try {
                const response=await fetch('/projeler?'+new URLSearchParams({parcel_tools_osm:'1',kind,west,south,east,north}),{signal:AbortSignal.timeout(28000),headers:{Accept:'application/json'}});
                if(!response.ok)throw new Error();const data=await response.json();if(!Array.isArray(data.elements))throw new Error();return data.elements;
            }catch{throw new Error('veri yok — OpenStreetMap servisi yanıt vermedi. Biraz sonra tekrar deneyin.');}
        };
        roadPanel.querySelector('[data-manual-road]').addEventListener('click',()=>{onStart();picking=false;edgeMode=!edgeMode;if(edgeMode)focusParcel();renderFrontage();message(edgeMode?'Numaralı kenara veya kenarın yakınına dokunun.':'Kenar seçimi kapatıldı.');});
        roadPanel.querySelector('[data-road-clear]').addEventListener('click',()=>{frontEdges.clear();autoFrontage=null;renderFrontage();render();});
        roadPanel.querySelector('[data-roads]').addEventListener('click',async event=>{
            const snapshot=key; event.target.disabled=true;frontageOutput.textContent='OSM yolları sorgulanıyor…';
            try {
                const bounds=t.bbox(t.buffer(source,80,{units:'meters'}));
                const records=await overpass('roads',bounds);
                if(snapshot!==key)return;
                const roads=records.filter(r=>r.geometry?.length>=2).map(r=>t.lineString(r.geometry.map(p=>[p.lon,p.lat])));
                autoFrontage=g.frontage(source,roads);frontEdges=new Set(autoFrontage.map(r=>r.index));renderFrontage();render();
            }catch(e){if(snapshot===key)frontageOutput.textContent=e.message;}
            finally{event.target.disabled=false;}
        });
        let buildable=null, zoningText='Mesafeleri girip hesaplayın.';
        const zoningLayer=L.layerGroup().addTo(map);
        const zoningPanel=section('İmar çekme mesafeleri',`<label>Ön bahçe (m)<input data-front-distance type="number" min="0" max="1000" step="0.1" inputmode="decimal"></label><label>Yan bahçe (m)<input data-side-distance type="number" min="0" max="1000" step="0.1" inputmode="decimal"></label><label>Arka bahçe (m)<input data-rear-distance type="number" min="0" max="1000" step="0.1" inputmode="decimal"></label><label>Ön kenar<select data-front-edge></select></label><label>Arka kenar<select data-rear-edge></select></label><label>TAKS<input data-taks type="number" min="0" max="1" step="0.01" inputmode="decimal"></label><label>KAKS<input data-kaks type="number" min="0" max="20" step="0.01" inputmode="decimal"></label><button type="button" data-zoning>Yapılaşabilir alanı hesapla</button><output data-zoning-result>Mesafeleri girip hesaplayın.</output><p>Ön ve arka kenarı, otomatik bölmedeki kenar numaralarına göre seçin. Resmî imar durumu sorgulanmaz; girilen mesafelerin geometrik taslağı gösterilir. TAKS/KAKS brüt parsel alanına uygulanır; taban alanı çekmelerle sınırlanır.</p>`);
        const populateZoningEdges=()=>{
            for(const name of ['front','rear']){
                const select=zoningPanel.querySelector(`[data-${name}-edge]`);select.replaceChildren(new Option('Kenar seçin',''));
                g.edges(source).forEach((edge,i)=>select.append(new Option(`Kenar ${i+1}`,String(i))));
            }
        };
        const invalidateZoning=()=>{buildable=null;zoningLayer.clearLayers();zoningText='Mesafeleri girip hesaplayın.';zoningPanel.querySelector('[data-zoning-result]').textContent=zoningText;};
        zoningPanel.addEventListener('input',invalidateZoning);
        zoningPanel.addEventListener('change',invalidateZoning);
        zoningPanel.querySelector('[data-zoning]').addEventListener('click',()=>{
            try{
                const names=['front-distance','side-distance','rear-distance'];
                const values=names.map(name=>zoningPanel.querySelector(`[data-${name}]`).value);
                const front=zoningPanel.querySelector('[data-front-edge]').value,rear=zoningPanel.querySelector('[data-rear-edge]').value;
                if(values.some(v=>v==='')||front===''||rear==='')throw new Error('Üç mesafeyi ve ön/arka kenarları girin.');
                buildable=g.setback(source,Number(front),Number(rear),values.map(Number));zoningLayer.clearLayers();
                if(buildable){
                    const layer=L.geoJSON(buildable,{interactive:false,style:{color:'#1d4ed8',fillOpacity:0.5,weight:2}}).addTo(zoningLayer);
                    layer.eachLayer(part=>{
                        const element=part.getElement();if(!element)return;
                        const svg=element.ownerSVGElement,ns='http://www.w3.org/2000/svg';
                        let defs=svg.querySelector('defs');if(!defs){defs=document.createElementNS(ns,'defs');svg.prepend(defs);}
                        if(!defs.querySelector('#parcel-hatch')){
                            const pattern=document.createElementNS(ns,'pattern');pattern.id='parcel-hatch';pattern.setAttribute('width','8');pattern.setAttribute('height','8');pattern.setAttribute('patternUnits','userSpaceOnUse');
                            const path=document.createElementNS(ns,'path');path.setAttribute('d','M-2,2 L2,-2 M0,8 L8,0 M6,10 L10,6');path.setAttribute('stroke','#1d4ed8');path.setAttribute('stroke-width','2');pattern.append(path);defs.append(pattern);
                        }
                        element.setAttribute('fill','url(#parcel-hatch)');
                    });
                }
                zoningText=`Yapılaşabilir alan: ${format(buildable?g.area(buildable):0)} m²`;
                const taks=zoningPanel.querySelector('[data-taks]').value,kaks=zoningPanel.querySelector('[data-kaks]').value;
                if(taks!==''&&kaks!==''){
                    const result=g.capacity(source,buildable,Number(taks),Number(kaks));
                    zoningText+=`\nTAKS: ${format(Number(taks))} · KAKS: ${format(Number(kaks))}\nTaban alanı: ${format(result.footprint)} m²\nToplam inşaat alanı (KAKS): ${format(result.total)} m²`;
                }else zoningText+='\nTaban/toplam inşaat alanı: veri yok — TAKS ve KAKS girin';
                zoningText+=`\nÖn / yan / arka çekme: ${values.join(' / ')} m · ön kenar ${Number(front)+1}, arka kenar ${Number(rear)+1}`;
                zoningPanel.querySelector('[data-zoning-result]').textContent=zoningText;
            }catch(e){invalidateZoning();zoningPanel.querySelector('[data-zoning-result]').textContent=e.message;}
        });
        // Hızlı imar: TAKS/KAKS ile taban ve toplam inşaat alanı (çekme mesafeleri Gelişmiş araçlarda).
        const capacityPanel=section('İmar (TAKS / KAKS)','<label>TAKS<input data-quick-taks type="number" min="0" max="1" step="0.01" inputmode="decimal" placeholder="0,30"></label><label>KAKS<input data-quick-kaks type="number" min="0" max="20" step="0.01" inputmode="decimal" placeholder="1,50"></label><output data-quick-capacity>TAKS ve KAKS girin.</output><p>Brüt parsel alanına göre yaklaşık hesaptır. Bahçe çekme mesafeleri için Gelişmiş araçlar › İmar çekme mesafeleri bölümünü kullanın.</p>','main');
        const quickTaks=capacityPanel.querySelector('[data-quick-taks]'),quickKaks=capacityPanel.querySelector('[data-quick-kaks]'),quickCapacity=capacityPanel.querySelector('[data-quick-capacity]');
        const updateCapacity=()=>{
            if(!source){quickCapacity.textContent='Önce bir alan çizin veya dosya yükleyin.';return;}
            const taks=quickTaks.value,kaks=quickKaks.value;
            if(taks===''&&kaks===''){quickCapacity.textContent='TAKS ve KAKS girin.';return;}
            const total=g.area(source),lines=[];
            if(taks!==''){const v=Number(taks);lines.push(Number.isFinite(v)&&v>=0&&v<=1?`Taban alanı: ${format(total*v)} m²`:'TAKS 0 ile 1 arasında olmalı.');}
            if(kaks!==''){const v=Number(kaks);lines.push(Number.isFinite(v)&&v>=0&&v<=20?`Toplam inşaat alanı: ${format(total*v)} m²`:'KAKS 0 ile 20 arasında olmalı.');}
            quickCapacity.textContent=lines.join('\n');
        };
        const syncCapacity=()=>{
            zoningPanel.querySelector('[data-taks]').value=quickTaks.value;zoningPanel.querySelector('[data-kaks]').value=quickKaks.value;
            invalidateZoning();updateCapacity();
        };
        quickTaks.addEventListener('input',syncCapacity);quickKaks.addEventListener('input',syncCapacity);
        zoningPanel.querySelector('[data-taks]').addEventListener('input',event=>{quickTaks.value=event.target.value;updateCapacity();});
        zoningPanel.querySelector('[data-kaks]').addEventListener('input',event=>{quickKaks.value=event.target.value;updateCapacity();});
        extensions.push(updateCapacity);
        let elevationText='';
        const elevationPanel=section('Eğim ve yükseklik','<button type="button" data-elevation>Rakım ve eğimi hesapla</button><output data-elevation-result>Henüz hesaplanmadı.</output><p>NASA/NGA SRTM GL1 · USGS / OpenTopography · 30 m · EGM96. Yaklaşık örnekleme; küçük parsellerde ayrıntılı arazi ölçümü değildir.</p>');
        const loadElevation=async()=>{
            const snapshot=key;const button=elevationPanel.querySelector('button');button.disabled=true;elevationPanel.querySelector('output').textContent='Hesaplanıyor…';
            try{const response=await fetch('/projeler?'+new URLSearchParams({parcel_tools_elevation:'1',geometry:JSON.stringify(source.geometry)}),{signal:AbortSignal.timeout(15000),headers:{Accept:'application/json'}});if(!response.ok)throw new Error();const data=await response.json();if(snapshot!==key)return;
                elevationText=data.available?'Ortalama rakım: '+format(data.mean)+' m · En yüksek nokta: '+format(data.max)+' m · En düşük nokta: '+format(data.min)+' m · Ortalama eğim: %'+format(data.slope_percent):'veri yok';
            }catch{if(snapshot===key)elevationText='veri yok';}finally{if(snapshot===key){elevationPanel.querySelector('output').textContent=elevationText;button.disabled=false;}}
        };
        elevationPanel.querySelector('button').addEventListener('click',loadElevation);
        const nearbyPanel=section('Yakın yerlere mesafe', '<button type="button" data-nearby>Yakın yerleri bul</button><output data-nearby-results>Henüz aranmadı.</output><p>Parsel sınırına kuş uçuşu mesafeler. OSM kayıtları içinde, parsel çevresinde en az 5 km arama yapılır; daha uzaktaki veya OSM’de kayıtlı olmayan yerler için veri yok gösterilir.</p>');
        const nearbyOutput=nearbyPanel.querySelector('[data-nearby-results]');
        nearbyPanel.querySelector('[data-nearby]').addEventListener('click',async event=>{
            const snapshot=key;event.target.disabled=true;nearbyOutput.textContent='OSM çevre verileri sorgulanıyor…';
            try{
                const [west,south,east,north]=t.bbox(t.buffer(source,5000,{units:'meters'}));
                const box=`(${south},${west},${north},${east})`;
                const records=await overpass('nearby',[west,south,east,north]);
                if(snapshot!==key)return;
                const types=[['Okul',r=>r.tags?.amenity==='school'],['Hastane / sağlık ocağı',r=>['hospital','clinic','doctors'].includes(r.tags?.amenity)||['hospital','clinic','doctor'].includes(r.tags?.healthcare)],['Market',r=>['supermarket','convenience'].includes(r.tags?.shop)],['Cami',r=>r.tags?.amenity==='place_of_worship'&&r.tags?.religion==='muslim'],['Ana yol',r=>/^(motorway|trunk|primary|secondary|tertiary)(_link)?$/.test(r.tags?.highway||'')]];
                nearbyOutput.textContent=types.map(([name,filter])=>{
                    let best=null;
                    for(const record of records.filter(filter)){
                        try{const feature=g.osmFeature(record);if(!feature)continue;const distance=g.distanceToParcel(source,feature);if(distance!==null&&(!best||distance<best.distance))best={record,distance};}catch{ /* malformed OSM geometry is not an estimate */ }
                    }
                    return best?`${name}: ${best.record.tags?.name||'İsimsiz OSM kaydı'} · ${format(best.distance)} m`:`${name}: veri yok`;
                }).join('\n');
            }catch(e){if(snapshot===key)nearbyOutput.textContent=e.message;}
            finally{event.target.disabled=false;}
        });
        const layerPanel=section('Katmanlar','<div class="parcel-tools__actions"><button type="button" data-pt-map="normal">Normal harita</button><button type="button" data-pt-map="satellite">Uydu görüntüsü</button></div><p>Normal: © OpenStreetMap katkıcıları · Uydu: Esri World Imagery.</p>');
        layerPanel.querySelectorAll('[data-pt-map]').forEach(button=>button.addEventListener('click',()=>root.querySelector(`[data-basemap="${button.dataset.ptMap}"]`).click()));
        const plan=window.ZydParcelPlan?.(map,layerPanel);
        const pdfPanel=section('PDF olarak gönder','<button type="button" data-pdf>PDF Oluştur</button><output data-pdf-status></output><p>Çizim, hesaplar, logo ve iletişim bilgileri parça tablosuyla indirilir. PDF sunucuya kaydedilmez.</p>');
        pdfPanel.querySelector('[data-pdf]').addEventListener('click',async event=>{
            const status=pdfPanel.querySelector('[data-pdf-status]');event.target.disabled=true;status.textContent='PDF hazırlanıyor…';
            try{
                if(!source||!window.PDFLib)throw new Error('PDF oluşturulamadı; sayfayı yenileyin.');
                const canvas=document.createElement('canvas');canvas.width=1240;canvas.height=1754;
                const ctx=canvas.getContext('2d');ctx.fillStyle='#fff';ctx.fillRect(0,0,1240,1754);
                const brand=document.getElementById('parcel-report-brand');
                const logo=new Image();logo.crossOrigin='anonymous';
                await new Promise((resolve,reject)=>{logo.onload=resolve;logo.onerror=()=>reject(new Error('Logo yüklenemedi. PDF oluşturulmadı.'));logo.src=brand.dataset.logo;});
                const scale=Math.min(230/logo.naturalWidth,95/logo.naturalHeight);ctx.drawImage(logo,55,35,logo.naturalWidth*scale,logo.naturalHeight*scale);
                ctx.fillStyle='#0f172a';ctx.font='bold 32px Arial';ctx.fillText('Ziyade Emlak · Alan Bölme Taslağı',330,70);
                ctx.font='21px Arial';ctx.fillText(`zydemlak.com · ${brand.dataset.phone}`,330,107);
                ctx.font='20px Arial';ctx.fillText(new Date().toLocaleString('tr-TR'),55,160);
                const geometry=t.toMercator(source),box=t.bbox(geometry);
                const factor=Math.min(1050/(box[2]-box[0]),410/(box[3]-box[1]));
                const center=[(box[0]+box[2])/2,(box[1]+box[3])/2];
                const xy=p=>[620+(p[0]-center[0])*factor,425-(p[1]-center[1])*factor];
                ctx.fillStyle='#f1f5f9';ctx.fillRect(55,195,1130,470);ctx.save();ctx.beginPath();ctx.rect(55,195,1130,470);ctx.clip();
                const shape=(feature,fill,stroke,width=3)=>{
                    ctx.beginPath();const projected=t.toMercator(feature);
                    t.flattenEach(projected,p=>p.geometry.coordinates.forEach(ring=>{ring.forEach((p,i)=>{const [x,y]=xy(p);if(i===0)ctx.moveTo(x,y);else ctx.lineTo(x,y);});ctx.closePath();}));
                    ctx.fillStyle=fill;ctx.fill('evenodd');ctx.strokeStyle=stroke;ctx.lineWidth=width;ctx.stroke();
                };
                shape(source,'#e2e8f0','#a16207');roadParts.forEach(p=>shape(p,'#94a3b8b0','#64748b'));parts.forEach((p,i)=>shape(p,colors[i]+'70',colors[i]));
                if(buildable){
                    const tile=document.createElement('canvas');tile.width=tile.height=12;const pen=tile.getContext('2d');pen.strokeStyle='#1d4ed8';pen.lineWidth=2;pen.beginPath();pen.moveTo(0,12);pen.lineTo(12,0);pen.stroke();shape(buildable,ctx.createPattern(tile,'repeat'),'#1d4ed8');
                }
                const line=(coordinates,color,width)=>{ctx.beginPath();coordinates.forEach((p,i)=>{const [x,y]=xy(t.toMercator(t.point(p)).geometry.coordinates);if(i===0)ctx.moveTo(x,y);else ctx.lineTo(x,y);});ctx.strokeStyle=color;ctx.lineWidth=width;ctx.stroke();};
                lines.forEach(l=>line(l.endpoints,'#111827',3));
                for(const index of frontEdges)line(g.edges(source)[index].geometry.coordinates,'#dc2626',7);
                ctx.fillStyle='#0f172a';ctx.font='bold 25px Arial';
                parts.forEach((p,i)=>{const center=xy(t.toMercator(t.pointOnFeature(p)).geometry.coordinates);ctx.fillText('P'+(i+1),center[0],center[1]);});
                ctx.restore();ctx.fillStyle='#0f172a';ctx.font='bold 23px Arial';ctx.fillText('Kuzey ↑',1060,230);
                ctx.font='19px Arial';ctx.fillText('Şematik çizim · P1, P2… · yol cephesi kırmızı · yapı alanı taralı',55,695);
                const content=[
                    `Sınır kaynağı: ${metadata.source||'Kullanıcı çizimi – yaklaşık ölçüm'}`,
                    ...['city','district','neighborhood'].map((field,i)=>metadata[field]?`${['İl','İlçe','Mahalle'][i]}: ${metadata[field]}`:''),
                    ...(metadata.declared?[metadata.declaredLabel+':',...['block','parcel','deedArea','quality'].map((field,i)=>metadata[field]?`${['Ada','Parsel','Tapuda yazan alan (m²)','Nitelik'][i]}: ${metadata[field]}`:'')]:[]),
                    `Konum: ${metadata.latitude?.toFixed(6)||'veri yok'}, ${metadata.longitude?.toFixed(6)||'veri yok'}`,
                    ...[...q('results').children].filter(n=>n.dataset.parcelResult==='Alanın tamamı').map(n=>n.textContent),
                    price.value!==''?`m² fiyatı: ${format(Number(price.value))} TL`:'',
                    valuePanel.querySelector('[data-values]').textContent.split('\n')[0],
                    priceStatus.textContent,
                    frontEdges.size?'Yol cephesi: '+frontageOutput.textContent:'',
                    buildable?'İmar hesabı (girilen değerlerle): '+zoningText:'',
                    elevationText==='veri yok'?'':elevationText,
                    /\d m/.test(nearbyOutput.textContent)?'Yakın yerler: '+nearbyOutput.textContent:'',
                    plan&&plan.summary()!=='veri yok'?'İmar planı katmanı: '+plan.summary():'',
                    autoFrontage||/\d m/.test(nearbyOutput.textContent)?'OSM tespitleri yaklaşık, çevre araması en az 5 km; yol eksenine 12 m yakınlık esas alınır.':'',
                ].filter(Boolean).flatMap(s=>s.split('\n'));
                let font=22,wrapped=[];
                const wrap=()=>{
                    ctx.font=`${font}px Arial`;wrapped=[];
                    for(const row of content){let current='';for(const word of row.split(/\s+/)){if(ctx.measureText(current+' '+word).width>535 && current){wrapped.push(current);current=word;}else current+=(current?' ':'')+word;}if(current)wrapped.push(current);wrapped.push('');}
                };
                wrap();while(Math.ceil(wrapped.length/2)*(font+7)>850&&font>16){font--;wrap();}
                const half=Math.ceil(wrapped.length/2),lineHeight=Math.min(font+7,850/half);
                ctx.fillStyle='#0f172a';wrapped.forEach((text,i)=>ctx.fillText(text,55+(i>=half?575:0),735+(i%half)*lineHeight));
                ctx.fillStyle='#475569';ctx.font='20px Arial';ctx.fillText('Değerler bilgi amaçlıdır, resmi ölçüm yerine geçmez',55,1660);
                ctx.font='17px Arial';ctx.fillText('Hesap: Turf.js, WGS84 · Sınır resmî kadastro verisi değildir · Çevre ve yollar: © OpenStreetMap katkıcıları',55,1695);
                const drawLegalFooter = pen => {
                    pen.fillStyle='#475569';pen.font='17px Arial';
                    pen.fillText('Bu rapor yalnızca bilgilendirme amaçlıdır; resmi belge yerine geçmez ve tapu, kadastro,',55,1720);
                    pen.fillText('imar ve belediye işlemlerinde kullanılamaz.',55,1742);
                };
                drawLegalFooter(ctx);
                const pdfDocument=await window.PDFLib.PDFDocument.create();
                const page=pdfDocument.addPage([595.28,841.89]);const png=await pdfDocument.embedPng(canvas.toDataURL('image/png'));page.drawImage(png,{x:0,y:0,width:595.28,height:841.89});
                // Dedicated, paginated part table keeps every piece legible, including 50+ parts.
                for(let offset=0;offset<parts.length;offset+=24){
                    const table=document.createElement('canvas');table.width=1240;table.height=1754;const pen=table.getContext('2d');pen.fillStyle='#fff';pen.fillRect(0,0,1240,1754);pen.fillStyle='#0f172a';pen.font='bold 32px Arial';pen.fillText('Parça tablosu',55,75);pen.font='21px Arial';pen.fillText('Parça       Alan (m²)       Çevre (m)       Yol cephesi (m)       Değer (TL)',55,130);
                    parts.slice(offset,offset+24).forEach((p,j)=>{const i=offset+j,y=195+j*58;pen.fillStyle=colors[i];pen.fillRect(55,y-20,18,18);pen.fillStyle='#0f172a';pen.font='20px Arial';const frontage=g.partFrontage(p,source,[...frontEdges]);[partName(i),format(g.area(p)),format(g.perimeter(p)),frontage===null?'veri yok':format(frontage),price.value!==''?format(g.area(p)*Number(price.value)):'veri yok'].forEach((v,k)=>pen.fillText(v,[85,280,460,650,930][k]||85,y));});
                    pen.fillStyle='#475569';pen.fillText('Bilgi amaçlıdır, resmi ölçüm yerine geçmez.',55,1660);drawLegalFooter(pen);const image=await pdfDocument.embedPng(table.toDataURL('image/png'));pdfDocument.addPage([595.28,841.89]).drawImage(image,{x:0,y:0,width:595.28,height:841.89});
                }
                const blob=new Blob([await pdfDocument.save()],{type:'application/pdf'}),url=URL.createObjectURL(blob),download=window.document.createElement('a');
                download.href=url;download.download=`parsel-${String(metadata.block||'ada').replace(/[^0-9a-z-]/gi,'')}-${String(metadata.parcel||'rapor').replace(/[^0-9a-z-]/gi,'')}.pdf`;download.click();setTimeout(()=>URL.revokeObjectURL(url),30000);
                status.textContent='PDF ve tüm parça tabloları indirildi.';
            }catch(e){status.textContent=e.message||'PDF oluşturulamadı.';}
            finally{event.target.disabled=false;}
        });
        const render = () => {
            root.classList.toggle('project-explorer--split', parts.length > 0);
            q('results').replaceChildren();
            if (!source) return;
            const rows = [['Alanın tamamı', source], ...parts.map((p, i) => [partName(i), p])];
            for (const [label, f] of rows) {
                const row = document.createElement('p'); row.textContent = `${label}: ${format(g.area(f))} m² · çevre ${format(g.perimeter(f))} m`;
                if(f!==source){const frontage=g.partFrontage(f,source,[...frontEdges]);if(frontage!==null)row.textContent+=' · yol cephesi '+format(frontage)+' m';const dot=document.createElement('span');dot.className='parcel-tools__dot';dot.style.background=colors[parts.indexOf(f)];row.prepend(dot);}
                row.dataset.parcelResult = label; q('results').append(row);
            }
            roadParts.forEach(p => {
                const row = document.createElement('p'); row.textContent = `Yol (${format(roadWidth)} m): ${format(g.area(p))} m²`;
                const dot=document.createElement('span');dot.className='parcel-tools__dot';dot.style.background='#94a3b8';row.prepend(dot);
                row.dataset.parcelResult = 'Yol'; q('results').append(row);
            });
            if (lines.length) {
                const box = document.createElement('details'), title = document.createElement('summary');
                title.textContent = `Bölme çizgileri (${lines.length})`; box.append(title);
                for (const [i, line] of lines.entries()) {
                    const row = document.createElement('p'); row.textContent = `Bölme çizgisi ${i + 1}: ${format(line.cutLength)} m`; box.append(row);
                }
                q('results').append(box);
            }
            extensions.forEach(fn => fn());
        };
        const draw = () => {
            shapes.clearLayers();
            roadParts.forEach(p => {
                L.geoJSON(p, { interactive: false, style: { color: '#64748b', fillColor: '#94a3b8', fillOpacity: 0.75, weight: 2 } }).addTo(shapes);
                const point=t.pointOnFeature(p).geometry.coordinates;L.marker([point[1],point[0]],{interactive:false,icon:L.divIcon({className:'parcel-tools__part-label parcel-tools__road-label',html:`Yol ${format(roadWidth)} m`,iconSize:[70,24]})}).addTo(shapes);
            });
            parts.forEach((p, i) => {
                L.geoJSON(p, { interactive: false, style: { color: colors[i], fillColor: colors[i], fillOpacity: 0.3, weight: 3 } }).addTo(shapes);
                const point=t.pointOnFeature(p).geometry.coordinates;L.marker([point[1],point[0]],{interactive:false,icon:L.divIcon({className:'parcel-tools__part-label',html:'P'+(i+1),iconSize:[40,24]})}).addTo(shapes);
            });
            lines.forEach(line => L.polyline(line.endpoints.map(p => [p[1], p[0]]), { interactive: false, color: '#111827', dashArray: '8 5', weight: 3 }).addTo(shapes));
            render();
        };
        const clear = () => { invalidateZoning(); picking = false; edgeMode=false; frontEdges.clear(); autoFrontage=null; edgeLayer.clearLayers(); frontageOutput.textContent='Henüz işaretlenmedi.'; points = []; remainderPart=false; remainderSet=new Set(); parts = []; lines = []; roadParts = []; roadWidth = 0; shapes.clearLayers(); handles.clearLayers(); sizeEdgeLayer.clearLayers(); sizeField('summary').textContent=''; render(); message('Bölme temizlendi.'); };
        const applyManual = () => {
            try {
                const result = g.cut(source, points); remainderPart=false; remainderSet=new Set(); parts = result.parts; lines = [result]; draw(); message('A yeşil, B turuncu. Uçları sürükleyerek çizgiyi değiştirebilirsiniz.');
            } catch (error) { parts = []; lines = []; draw(); message(error.message); }
        };
        const addHandle = coordinate => {
            const index = points.length - 1;
            const marker = L.marker([coordinate[1], coordinate[0]], { draggable: true, autoPan: true, title: `Bölme ucu ${index + 1}`, alt: `Bölme ucu ${index + 1}`, icon: L.divIcon({ className: 'parcel-tools__handle', html: `${index + 1}`, iconSize: [44, 44], iconAnchor: [22, 22] }) }).addTo(handles);
            marker.on('drag', () => { const p = marker.getLatLng(); points[index] = [p.lng, p.lat]; applyManual(); });
        };
        button.addEventListener('click', () => { if (!source) { onMissing(); return; } onStart(); panel.hidden = !panel.hidden; if (!panel.hidden && !elevationText) loadElevation(); button.setAttribute('aria-expanded', String(!panel.hidden)); map.invalidateSize(); if(!panel.hidden)focusParcel(); });
        q('close').addEventListener('click', () => { panel.hidden = true; picking = false; edgeMode=false; renderFrontage(); button.setAttribute('aria-expanded', 'false'); map.invalidateSize(); });
        // Sade bölme (Aralık 2026): Eşit parça (şerit / kare / üçgen), m² ile, En × Boy; isteğe bağlı yol (ortadan / kenardan).
        const snapshot = () => ({ parts, lines, roadParts, roadWidth, remainderPart, remainderSet: new Set(remainderSet) });
        const remember = () => { if (parts.length || roadParts.length) { history.push(snapshot()); if (history.length > 20) history.shift(); } q('undo').disabled = !history.length; };
        q('clear').addEventListener('click', () => { remember(); clear(); });
        q('undo').addEventListener('click', () => {
            const previous = history.pop(); q('undo').disabled = !history.length;
            if (!previous) return;
            picking = false; handles.clearLayers();
            ({ parts, lines, roadParts, roadWidth, remainderPart, remainderSet } = previous);
            draw(); message('Önceki bölme geri getirildi.');
        });
        q('split').addEventListener('click', () => { remember(); clear(); onStart(); picking = true; message('Parselin dışından başlayıp diğer tarafına uzanan iki nokta seçin.'); });
        let splitMode = 'equal', splitShape = 'strip', roadMode = 'none';
        const pressGroup = (attr, value) => panel.querySelectorAll(`[${attr}]`).forEach(b => b.setAttribute('aria-pressed', String(b.getAttribute(attr) === value)));
        panel.querySelectorAll('[data-pt-mode]').forEach(b => b.addEventListener('click', () => {
            splitMode = b.dataset.ptMode; pressGroup('data-pt-mode', splitMode);
            panel.querySelectorAll('[data-pt-show]').forEach(row => { row.hidden = row.dataset.ptShow !== splitMode; });
        }));
        panel.querySelectorAll('[data-pt-shape]').forEach(b => b.addEventListener('click', () => { splitShape = b.dataset.ptShape; pressGroup('data-pt-shape', splitShape); }));
        panel.querySelectorAll('[data-pt-road]').forEach(b => b.addEventListener('click', () => { roadMode = b.dataset.ptRoad; pressGroup('data-pt-road', roadMode); q('road-width-box').hidden = roadMode === 'none'; }));
        const stepCount = d => { const input = q('count'); input.value = String(Math.min(50, Math.max(2, Math.round(Number(input.value) || 2) + d))); };
        q('count-down').addEventListener('click', () => stepCount(-1));
        q('count-up').addEventListener('click', () => stepCount(1));

        const toM = p => t.toMercator(t.point(p)).geometry.coordinates;
        const toW = p => t.toWgs84(t.point(p)).geometry.coordinates;
        const dot2 = (p, v) => p[0] * v[0] + p[1] * v[1];
        const scaleAt = f => g.mercatorScale(t.centroid(f).geometry.coordinates[1]);
        const extent = (f, v) => { const values = []; t.coordEach(t.toMercator(f), p => values.push(dot2(p, v))); return Math.max(...values) - Math.min(...values); };
        const firstWorking = attempts => { let last = null; for (const attempt of attempts) { try { return attempt(); } catch (e) { last = e; } } throw last || new Error('Bu parsel bu şekilde bölünemedi.'); };
        // Cephe: yol cephesi olarak işaretli en uzun kenar; yoksa parselin en uzun kenarı. n parselin içine bakar.
        const frontAxis = f => {
            const list = g.edges(f), lengths = list.map(e => g.length(e));
            const marked = [...frontEdges].filter(i => list[i]).sort((a, b) => lengths[b] - lengths[a]);
            const index = marked.length ? marked[0] : lengths.indexOf(Math.max(...lengths));
            const [a, b] = list[index].geometry.coordinates.map(toM), len = Math.hypot(b[0] - a[0], b[1] - a[1]);
            const u = [(b[0] - a[0]) / len, (b[1] - a[1]) / len]; let n = [-u[1], u[0]];
            if (dot2(toM(t.centroid(f).geometry.coordinates), n) < dot2(a, n)) n = n.map(v => -v);
            return { a, u, n };
        };
        // Kesim çizgileri d yönüne paralel olacak biçimde hedef alanları sırayla ayırır (±1 m²).
        const directionRef = (f, d) => { const c = toM(t.centroid(f).geometry.coordinates); return t.polygon([[c, [c[0] + d[0] * 100, c[1] + d[1] * 100], [c[0] - d[1] * 100, c[1] + d[0] * 100], c].map(toW)]); };
        const strips = (f, targets, d) => {
            const ref = directionRef(f, d), out = [], cuts = []; let rest = f;
            for (const target of targets.slice(0, -1)) {
                const r = g.automatic(rest, target, 'edge', 0, ref, null);
                const hits = t.lineIntersect(rest, t.lineString(r.endpoints)).features.map(p => p.geometry.coordinates);
                out.push(r.parts[0]); rest = r.parts[1];
                cuts.push({ endpoints: hits.length >= 2 ? [hits[0], hits.at(-1)] : r.endpoints, cutLength: r.cutLength });
            }
            out.push(rest);
            if (out.some((p, i) => Math.abs(g.area(p) - targets[i]) > 1)) throw new Error('±1 m² doğruluğu sağlanamadı.');
            return { parts: out, lines: cuts };
        };
        const equalStrips = (f, count, axis) => count < 2 ? { parts: [f], lines: [] } : firstWorking([
            () => strips(f, Array(count).fill(g.area(f) / count), axis.n),
            () => strips(f, Array(count).fill(g.area(f) / count), axis.u),
            () => g.equal(f, count, 'ns', 0, null),
            () => g.equal(f, count, 'ew', 0, null),
        ]);
        // Kare: cepheye paralel sıralar, her sıra cepheye dik eşit bloklara ayrılır; bloklar kareye yakın tutulur.
        const equalGrid = (f, count, axis) => {
            if (count < 2) return { parts: [f], lines: [] };
            const rows = Math.min(count, Math.max(1, Math.round(Math.sqrt(count * extent(f, axis.n) / Math.max(extent(f, axis.u), 1e-9)))));
            if (rows === 1) return equalStrips(f, count, axis);
            const each = g.area(f) / count, base = Math.floor(count / rows), extra = count % rows;
            const perRow = Array.from({ length: rows }, (_, i) => base + (i < extra ? 1 : 0));
            const band = firstWorking([() => strips(f, perRow.map(k => k * each), axis.u), () => strips(f, perRow.map(k => k * each), axis.n)]);
            const out = [], cuts = [...band.lines];
            band.parts.forEach((row, i) => {
                const k = perRow[i];
                if (k < 2) { out.push(row); return; }
                const r = firstWorking([() => strips(row, Array(k).fill(g.area(row) / k), axis.n), () => strips(row, Array(k).fill(g.area(row) / k), axis.u)]);
                out.push(...r.parts); cuts.push(...r.lines);
            });
            if (out.some(p => Math.abs(g.area(p) - each) > 1)) throw new Error('±1 m² doğruluğu sağlanamadı.');
            return { parts: out, lines: cuts };
        };
        // Üçgen: parselin ağırlık merkezinden kenarlara eşit alanlı üçgen dilimler.
        const equalFan = (f, count) => {
            if (count < 2) return { parts: [f], lines: [] };
            const refuse = () => new Error('Üçgen bölme bu parselin şekline uymuyor. Şerit veya Kare deneyin.');
            if (f.geometry.type !== 'Polygon' || f.geometry.coordinates.length !== 1) throw refuse();
            const center = t.centroid(f).geometry.coordinates;
            if (!t.booleanPointInPolygon(center, f, { ignoreBoundary: true })) throw refuse();
            const ring = f.geometry.coordinates[0].slice(0, -1), m = ring.length;
            const tri = (p, q) => (p[0] === q[0] && p[1] === q[1]) ? 0 : g.area(t.polygon([[center, p, q, center]]));
            const step = g.area(f) / count, pieces = [], spokes = [ring[0]];
            let current = [ring[0]], from = ring[0], acc = 0;
            for (let i = 0; i < m; i++) {
                const q = ring[(i + 1) % m];
                let segment = tri(from, q);
                while (pieces.length < count - 1 && acc + segment >= step - 1e-9) {
                    const need = step - acc, fm = toM(from), qm = toM(q);
                    const at = s => toW([fm[0] + (qm[0] - fm[0]) * s, fm[1] + (qm[1] - fm[1]) * s]);
                    let lo = 0, hi = 1;
                    for (let k = 0; k < 45; k++) { const mid = (lo + hi) / 2; if (tri(from, at(mid)) < need) lo = mid; else hi = mid; }
                    const x = at((lo + hi) / 2);
                    current.push(x); pieces.push(current); spokes.push(x);
                    current = [x]; from = x; acc = 0; segment = tri(from, q);
                }
                current.push(q); acc += segment; from = q;
            }
            pieces.push(current);
            const clean = pts => pts.filter((p, i) => i === 0 || Math.hypot(p[0] - pts[i - 1][0], p[1] - pts[i - 1][1]) > 1e-11);
            let out;
            try { out = pieces.map(pts => t.polygon([[center, ...clean(pts), center]])); } catch { throw refuse(); }
            const inside = x => { for (let k = 1; k < 20; k++) { if (!t.booleanPointInPolygon([center[0] + (x[0] - center[0]) * k / 20, center[1] + (x[1] - center[1]) * k / 20], f)) return false; } return true; };
            if (out.some(p => t.kinks(p).features.length || Math.abs(g.area(p) - step) > 1) || !spokes.every(inside)) throw refuse();
            return { parts: out, lines: spokes.map(x => ({ endpoints: [center, x], cutLength: g.distance(center, x) })) };
        };
        const areaStrips = (f, value, axis) => {
            const total = g.area(f), count = Math.floor((total + 0.005) / value), rest = total - count * value;
            if (count > 500) throw new Error('En fazla 500 parça hesaplanabilir. Daha büyük parça alanı girin.');
            if (count === 0) return { parts: [f], lines: [], remainder: [0] };
            const targets = Array(count).fill(value); if (rest > 0.005) targets.push(rest);
            if (targets.length === 1) return { parts: [f], lines: [], remainder: [] };
            const r = firstWorking([
                () => strips(f, targets, axis.n), () => strips(f, targets, axis.u),
                () => g.mixed(f, [], 'area', value, 'ns', 0, null), () => g.mixed(f, [], 'area', value, 'ew', 0, null),
            ]);
            return { parts: r.parts, lines: r.lines, remainder: rest > 0.005 ? [r.parts.length - 1] : [] };
        };
        // Yol: cepheye paralel şerit. Kenardan: cephe kenarı boyunca; ortadan: iki yan istenen alan oranında kalacak yerde.
        const splitRoad = (f, axis, width, where, ratio) => {
            const fm = t.toMercator(f), wk = width * scaleAt(f), base = dot2(axis.a, axis.n), values = [];
            t.coordEach(fm, p => values.push(dot2(p, axis.n) - base));
            const lo = Math.min(...values) - 1, hi = Math.max(...values) + 1, big = 4 * (hi - lo + extent(f, axis.u)) + 1000;
            const P = (x, y) => [axis.a[0] + axis.u[0] * x + axis.n[0] * y, axis.a[1] + axis.u[1] * x + axis.n[1] * y];
            const piece = (y1, y2) => { let r = null; try { r = t.intersect(t.featureCollection([fm, t.polygon([[P(-big, y1), P(big, y1), P(big, y2), P(-big, y2), P(-big, y1)]])])); } catch { r = null; } return r ? t.toWgs84(r) : null; };
            const single = p => p && p.geometry.type === 'Polygon' && g.area(p) >= 1;
            if (where === 'side') {
                if (wk >= hi - 1) throw new Error('Yol genişliği parselden büyük.');
                const road = piece(lo, wk), rest = piece(wk, hi);
                if (!road || !single(rest)) throw new Error('Bu yol parseli tek parça bırakmıyor. Daha dar yol girin.');
                return { road: [road], sides: [{ f: rest, axis: { ...axis, a: P(0, wk) } }] };
            }
            const areaOf = p => p ? g.area(p) : 0;
            let a = lo + 1 + wk / 2, b = hi - 1 - wk / 2;
            if (!(b > a)) throw new Error('Yol genişliği parselden büyük.');
            for (let i = 0; i < 50; i++) {
                const mid = (a + b) / 2, A = areaOf(piece(lo, mid - wk / 2)), B = areaOf(piece(mid + wk / 2, hi));
                if (A / Math.max(A + B, 1e-9) < ratio) a = mid; else b = mid;
            }
            const mid = (a + b) / 2, low = piece(lo, mid - wk / 2), high = piece(mid + wk / 2, hi), road = piece(mid - wk / 2, mid + wk / 2);
            if (!single(low) || !single(high) || !road) throw new Error('Ortadan yol bu parseli iki düzgün parçaya ayırmıyor. Kenardan yol deneyin.');
            return { road: [road], sides: [
                { f: low, axis: { ...axis, n: axis.n.map(v => -v), a: P(0, mid - wk / 2) } },
                { f: high, axis: { ...axis, a: P(0, mid + wk / 2) } },
            ] };
        };
        const applySplit = () => {
            onStart(); picking = false; edgeMode = false; renderFrontage(); handles.clearLayers();
            try {
                if (!source) throw new Error('Önce bir alan çizin veya dosya yükleyin.');
                const total = g.area(source), axis = frontAxis(source);
                const count = Number(q('count').value), each = Number(q('area').value), width = Number(q('width').value), depth = Number(q('depth').value), roadW = Number(q('road-width').value);
                if (splitMode === 'equal' && (!Number.isInteger(count) || count < 2 || count > 50)) throw new Error('Parça sayısı 2 ile 50 arasında tam sayı olmalı.');
                if (splitMode === 'area' && (!Number.isFinite(each) || each <= 0)) throw new Error('Parça alanını (m²) girin.');
                if (splitMode === 'area' && roadMode === 'none' && each >= total - 0.005) throw new Error('Parça alanı parselin tamamından küçük olmalı.');
                if (splitMode === 'size' && ![width, depth].every(n => Number.isFinite(n) && n >= 0.5 && n <= 10000)) throw new Error('En ve boy 0,5 ile 10.000 m arasında olmalı.');
                if (roadMode !== 'none' && (!Number.isFinite(roadW) || roadW < 1 || roadW > 60)) throw new Error('Yol genişliği 1 ile 60 m arasında olmalı.');
                let sides = [{ f: source, axis, count }], road = [];
                if (roadMode !== 'none') {
                    const ratio = splitMode === 'equal' ? Math.floor(count / 2) / count : 0.5;
                    ({ road, sides } = splitRoad(source, axis, roadW, roadMode, ratio));
                    if (roadMode === 'mid') { sides[0].count = Math.floor(count / 2); sides[1].count = count - sides[0].count; } else sides[0].count = count;
                }
                const result = { parts: [], lines: [], remainder: new Set(), restArea: 0 };
                let sizeError = null;
                for (const side of sides) {
                    let r;
                    if (splitMode === 'equal') r = splitShape === 'square' ? equalGrid(side.f, side.count, side.axis) : splitShape === 'tri' ? equalFan(side.f, side.count) : equalStrips(side.f, side.count, side.axis);
                    else if (splitMode === 'area') r = areaStrips(side.f, each, side.axis);
                    else {
                        try { r = gridSplit(side.f, width, depth, 'ns', 0, false, false, { u: side.axis.u, n: side.axis.n, n0: dot2(side.axis.a, side.axis.n) }); }
                        catch (e) { sizeError = e; continue; }
                        result.restArea += r.restArea;
                    }
                    (r.remainder || []).forEach(i => result.remainder.add(result.parts.length + i));
                    result.parts.push(...r.parts); result.lines.push(...(r.lines || []));
                }
                if (!result.parts.length) throw sizeError || new Error('Bu parsel bu şekilde bölünemedi.');
                remember();
                parts = result.parts; lines = result.lines; roadParts = road; roadWidth = road.length ? roadW : 0;
                remainderPart = false; remainderSet = result.remainder;
                draw(); q('undo').disabled = !history.length;
                const roadText = road.length ? ` Yol: ${format(roadW)} m genişlik, ${format(road.reduce((n, p) => n + g.area(p), 0))} m².` : '';
                const full = parts.length - remainderSet.size;
                if (splitMode === 'equal') message(`${parts.length} eşit parçaya bölündü, her biri yaklaşık ${format(g.area(parts[0]))} m².${roadText}`);
                else if (splitMode === 'area') message(`${full} parça × ${format(each)} m²${remainderSet.size ? ` + artık parça ${format([...remainderSet].reduce((n, i) => n + g.area(parts[i]), 0))} m²` : ''}.${roadText}`);
                else message(`${format(width)} × ${format(depth)} m (${format(width * depth)} m²) ölçüsünde ${parts.length} parça.${result.restArea > 0.5 ? ` Sığmayan alan: ${format(result.restArea)} m².` : ''}${roadText}`);
            } catch (e) { message(e.message); }
        };
        q('apply').addEventListener('click', applySplit);
        panel.querySelector('.parcel-tools__split').addEventListener('keydown', event => { if (event.key === 'Enter' && event.target.matches('input')) { event.preventDefault(); applySplit(); } });
        // Hızlı PDF: Gelişmiş araçlardaki PDF düğmesini çalıştırır, durumu ana satıra yansıtır.
        const pdfButton = pdfPanel.querySelector('[data-pdf]'), pdfStatus = pdfPanel.querySelector('[data-pdf-status]');
        new MutationObserver(() => { if (pdfStatus.textContent) message(pdfStatus.textContent); }).observe(pdfStatus, { childList: true, characterData: true, subtree: true });
        q('pdf').addEventListener('click', () => { if (!pdfButton.disabled) pdfButton.click(); });
        root.querySelector('[data-measure-toggle]')?.addEventListener('click', () => { picking = false; edgeMode=false; renderFrontage(); });
        let planTimer = null;
        const closePanel = () => { if (!panel.hidden) q('close').click(); };
        const api = {
            close: closePanel,
            setParcel(geometry, meta) {
                const next = JSON.stringify(geometry);
                const identity = data => ['city', 'district', 'neighborhood', 'block', 'parcel'].map(field => data[field] || '').join('|');
                const renamed = identity(metadata) !== identity(meta);
                metadata = { ...meta };
                q('basis').textContent = metadata.source || '';
                if (next === key) {
                    if (renamed && source) { clearTimeout(planTimer); planTimer = setTimeout(() => { if (source) plan?.setParcel(source, metadata); }, 700); }
                    return;
                }
                clear(); history = []; q('undo').disabled = true; elevationText='';elevationPanel.querySelector('output').textContent='Henüz hesaplanmadı.'; nearbyOutput.textContent='Henüz aranmadı.'; priceStatus.textContent=''; price.value=''; key = next;
                try { source = g.polygon(geometry); button.hidden = false; populateEdges(); populateZoningEdges(); updateSizeInfo(); valuePanel.querySelector('[data-price-category]').value=/tarla/i.test(metadata.quality||'')?'Tarla':'Arsa'; render(); if (!panel.hidden) loadElevation(); plan?.setParcel(source,metadata); message("Bölme şeklini seçip Böl'e basın."); }
                catch { source = null; closePanel(); }
            },
            reset() { clearTimeout(planTimer); plan?.reset(); closePanel(); source = null; metadata = {}; key = ''; history = []; q('undo').disabled = true; clear(); },
            pick(latlng) {
                if (edgeMode && source) {
                    const point=t.point([latlng.lng,latlng.lat]);
                    const nearest=g.edges(source).map((edge,index)=>({index,distance:t.pointToLineDistance(point,edge,{units:'meters'})})).sort((a,b)=>a.distance-b.distance)[0];
                    const pixels=map.distance(latlng,map.containerPointToLatLng(map.latLngToContainerPoint(latlng).add([24,0])));
                    if(nearest.distance<=pixels)toggleFront(nearest.index); else message('Yol cephesi için kenara daha yakın dokunun.');
                    return true;
                }
                if (!picking) return false;
                points.push([latlng.lng, latlng.lat]); addHandle(points.at(-1));
                if (points.length === 2) { picking = false; applyManual(); }
                else message('İkinci noktayı parselin karşı tarafında seçin.');
                return true;
            },
            destroy() { plan?.destroy(); shapes.remove(); handles.remove(); edgeLayer.remove(); zoningLayer.remove(); sizeEdgeLayer.remove(); panel.remove(); button.remove(); },
        };
        return api;
    };
})();
