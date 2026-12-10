(() => {
    'use strict';
    window.ZydParcelTools = (map, root, { onStart = () => {} } = {}) => {
        if (root.id !== 'projects-map-explorer' || !window.turf || !window.ZydParcelGeometry) return null;
        const L = window.L, g = window.ZydParcelGeometry, t = window.turf;
        const button = document.createElement('button');
        button.type = 'button'; button.textContent = 'Parsel Araçları'; button.hidden = true; button.setAttribute('aria-expanded', 'false');
        root.querySelector('.project-explorer__toolbar').append(button);
        const panel = document.createElement('section');
        panel.className = 'parcel-tools'; panel.hidden = true; panel.setAttribute('aria-label', 'Parsel Araçları');
        panel.innerHTML = `<div class="parcel-tools__heading"><h3>Parsel Araçları</h3><button type="button" data-pt="close">Kapat</button></div>
            <div data-pt="results" class="parcel-tools__results"></div>
            <div class="parcel-tools__quick">
                <label>Bölme şekli<select data-pt="quick-mode"><option value="equal">Eşit parçalara</option><option value="area">Metrekareye göre</option></select></label>
                <label><span data-pt="quick-label">Parça sayısı</span><input data-pt="quick-value" type="number" min="2" max="50" step="1" value="2" inputmode="decimal"></label>
                <button type="button" class="parcel-tools__primary" data-pt="quick-apply">Böl</button>
            </div>
            <div class="parcel-tools__actions"><button type="button" data-pt="split">Elle böl</button><button type="button" data-pt="pdf">PDF indir</button><button type="button" data-pt="clear">Temizle</button></div>
            <p data-pt="status" role="status" aria-live="polite">Bölme şeklini seçip Böl'e basın.</p>
            <div data-pt="main"></div>
            <details class="parcel-tools__advanced"><summary>Gelişmiş araçlar</summary><div data-pt="extensions"></div></details>
            <p class="parcel-tools__notice">Değerler bilgi amaçlıdır, resmi ölçüm yerine geçmez.</p>`;
        root.querySelector('.project-explorer__body').before(panel);
        const q = name => panel.querySelector(`[data-pt="${name}"]`);
        const format = n => Number(n).toLocaleString('tr-TR', { maximumFractionDigits: 2 });
        const message = s => { q('status').textContent = s; };
        const shapes = L.layerGroup().addTo(map), handles = L.layerGroup().addTo(map);
        let source = null, metadata = {}, key = '', parts = [], lines = [], picking = false, points = [];
        const colors = Array.from({length:500},(_,i)=>i<4?['#15803d','#ea580c','#7c3aed','#0284c7'][i]:'#'+[0,1,2].map(j=>Math.round(128+100*Math.cos((i*137.508+j*120)*Math.PI/180)).toString(16).padStart(2,'0')).join(''));
        let remainderPart=false, remainderSet=new Set();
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
                ? [['Parselin tamamı', source], ...parts.map((p, i) => [partName(i), p])].map(([name, p]) => `${name}: ${(g.area(p) * amount).toLocaleString('tr-TR', { style: 'currency', currency: 'TRY', maximumFractionDigits: 2 })}`).join('\n') : 'Tahmini değer: veri yok';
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
            if (source) g.edges(source).forEach((edge,i) => { const option = document.createElement('option'); option.value=i; option.textContent=`Kenar ${i+1} (${format(t.length(edge,{units:'meters'}))} m)`; edgeChoice.append(option); });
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
                remainderPart=!!result.remainder; remainderSet=new Set(); parts=result.parts; lines=result.lines; draw(); message('Otomatik bölme tamamlandı. Alan hassasiyeti ±1 m².');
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
            const lengths = g.edges(source).map(edge=>t.length(edge,{units:'meters'}));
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
        const gridSplit = (f, width, depth, direction, edgeIndex, fromEnd, partial) => {
            if (![width, depth].every(n => Number.isFinite(n) && n >= 0.5 && n <= 10000)) throw new Error('En ve boy 0,5 ile 10.000 m arasında olmalı.');
            const projected = t.toMercator(f);
            // Mercator ölçek düzeltmesi: toMercator 6378137 m, turf alan/uzunluk hesabı 6371008,8 m yarıçap kullanır.
            const k = (6378137 / 6371008.8) / Math.cos(t.centroid(f).geometry.coordinates[1] * Math.PI / 180);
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
                if (!source) throw new Error('Önce haritadan bir parsel seçin.');
                const [w, h] = sizeDims(), partial = sizeField('partial').checked;
                const result = gridSplit(source, w, h, sizeField('direction').value, Number(sizeEdge.value), sizeField('start').value === '1', partial);
                remainderPart = false; parts = result.parts; lines = [];
                remainderSet = new Set(parts.map((_, i) => i).filter(i => i >= result.full));
                draw(); showSizeEdge();
                let text = `${format(w)} × ${format(h)} m (${format(w * h)} m²) ölçüsünde ${result.full} tam parça çıktı.`;
                if (result.rest) text += ` Sığmayan artık alan: ${format(result.restArea)} m²${partial ? '' : ' (haritada gösterilmiyor)'}.`;
                sizeField('summary').textContent = text; message(text);
            } catch (e) { sizeField('summary').textContent = e.message; message(e.message); }
        });
        let edgeMode = false, frontEdges = new Set(), autoFrontage = null;
        const edgeLayer = L.layerGroup().addTo(map);
        const roadPanel = section('Yol cephesi', `<div class="parcel-tools__actions"><button type="button" data-roads>OSM yollarını bul</button><button type="button" data-manual-road>Kenar seç / yol cephesi işaretle</button><button type="button" data-road-clear>İşaretleri temizle</button></div><output data-frontage>veri yok</output><p>OSM tespiti yol eksenine 12 m yakınlık ve yön uyumuna dayanır; yaklaşık değerdir. Eksik yol verisinde kenarı elle işaretleyin. Numaralı kenara dokunarak seçimi açıp kapatın.</p>`);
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
            const rows=[...frontEdges].map(i=>({index:i,length:autoFrontage?.find(r=>r.index===i)?.length ?? t.length(edges[i],{units:'meters'})}));
            frontageOutput.textContent=rows.length ? rows.map(r=>`Kenar ${r.index+1}: ${format(r.length)} m`).join('\n')+`\nToplam yol cephesi: ${format(rows.reduce((n,r)=>n+r.length,0))} m (${autoFrontage?'OSM yaklaşık':'elle işaretlendi'})` : 'veri yok';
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
        let buildable=null, zoningText='veri yok';
        const zoningLayer=L.layerGroup().addTo(map);
        const zoningPanel=section('İmar çekme mesafeleri',`<label>Ön bahçe (m)<input data-front-distance type="number" min="0" max="1000" step="0.1" inputmode="decimal"></label><label>Yan bahçe (m)<input data-side-distance type="number" min="0" max="1000" step="0.1" inputmode="decimal"></label><label>Arka bahçe (m)<input data-rear-distance type="number" min="0" max="1000" step="0.1" inputmode="decimal"></label><label>Ön kenar<select data-front-edge></select></label><label>Arka kenar<select data-rear-edge></select></label><label>TAKS<input data-taks type="number" min="0" max="1" step="0.01" inputmode="decimal"></label><label>KAKS<input data-kaks type="number" min="0" max="20" step="0.01" inputmode="decimal"></label><button type="button" data-zoning>Yapılaşabilir alanı hesapla</button><output data-zoning-result>veri yok</output><p>Ön ve arka kenarı, otomatik bölmedeki kenar numaralarına göre seçin. Resmî imar durumu sorgulanmaz; girilen mesafelerin geometrik taslağı gösterilir. TAKS/KAKS brüt parsel alanına uygulanır; taban alanı çekmelerle sınırlanır.</p>`);
        const populateZoningEdges=()=>{
            for(const name of ['front','rear']){
                const select=zoningPanel.querySelector(`[data-${name}-edge]`);select.replaceChildren(new Option('Kenar seçin',''));
                g.edges(source).forEach((edge,i)=>select.append(new Option(`Kenar ${i+1}`,String(i))));
            }
        };
        const invalidateZoning=()=>{buildable=null;zoningLayer.clearLayers();zoningText='veri yok — hesaplamayı yenileyin';zoningPanel.querySelector('[data-zoning-result]').textContent=zoningText;};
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
            if(!source){quickCapacity.textContent='Önce haritadan bir parsel seçin.';return;}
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
        let elevationText='veri yok';
        const elevationPanel=section('Eğim ve yükseklik','<button type="button" data-elevation>Rakım ve eğimi hesapla</button><output data-elevation-result>veri yok</output><p>NASA/NGA SRTM GL1 · USGS / OpenTopography · 30 m · EGM96. Yaklaşık örnekleme; küçük parsellerde ayrıntılı arazi ölçümü değildir.</p>');
        const loadElevation=async()=>{
            const snapshot=key;const button=elevationPanel.querySelector('button');button.disabled=true;elevationPanel.querySelector('output').textContent='Hesaplanıyor…';
            try{const response=await fetch('/projeler?'+new URLSearchParams({parcel_tools_elevation:'1',geometry:JSON.stringify(source.geometry)}),{signal:AbortSignal.timeout(15000),headers:{Accept:'application/json'}});if(!response.ok)throw new Error();const data=await response.json();if(snapshot!==key)return;
                elevationText=data.available?'Ortalama rakım: '+format(data.mean)+' m · En yüksek nokta: '+format(data.max)+' m · En düşük nokta: '+format(data.min)+' m · Ortalama eğim: %'+format(data.slope_percent):'veri yok';
            }catch{if(snapshot===key)elevationText='veri yok';}finally{if(snapshot===key){elevationPanel.querySelector('output').textContent=elevationText;button.disabled=false;}}
        };
        elevationPanel.querySelector('button').addEventListener('click',loadElevation);
        const nearbyPanel=section('Yakın yerlere mesafe', '<button type="button" data-nearby>Yakın yerleri bul</button><output data-nearby-results>veri yok</output><p>Parsel sınırına kuş uçuşu mesafeler. OSM kayıtları içinde, parsel çevresinde en az 5 km arama yapılır; daha uzaktaki veya OSM’de kayıtlı olmayan yerler için veri yok gösterilir.</p>');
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
                ctx.fillStyle='#0f172a';ctx.font='bold 32px Arial';ctx.fillText('Ziyade Emlak · Parsel Raporu',330,70);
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
                shape(source,'#e2e8f0','#a16207');parts.forEach((p,i)=>shape(p,colors[i]+'70',colors[i]));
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
                    ...['city','district','neighborhood','block','parcel'].map((field,i)=>`${['İl','İlçe','Mahalle','Ada','Parsel'][i]}: ${metadata[field]||'veri yok'}`),
                    `Konum: ${metadata.latitude?.toFixed(6)||'veri yok'}, ${metadata.longitude?.toFixed(6)||'veri yok'}`,
                    ...[...q('results').children].filter(n=>n.dataset.parcelResult==='Parselin tamamı').map(n=>n.textContent),
                    `m² fiyatı: ${price.value!==''?format(Number(price.value))+' TL':'veri yok'}`,
                    valuePanel.querySelector('[data-values]').textContent.split('\n')[0],
                    priceStatus.textContent,
                    'Yol cephesi: '+frontageOutput.textContent,
                    'İmar hesabı: '+zoningPanel.querySelector('[data-zoning-result]').textContent,
                    elevationText,
                    'Yakın yerler: '+nearbyOutput.textContent,
                    'İmar planı katmanı: '+(plan?.summary()||'veri yok'),
                    'OSM tespitleri yaklaşık, çevre araması en az 5 km; yol eksenine 12 m yakınlık esas alınır.',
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
                ctx.font='17px Arial';ctx.fillText('Geometri: Turf.js · Parsel: mevcut TKGM sorgusu · Çevre ve yollar: © OpenStreetMap katkıcıları',55,1695);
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
            q('results').replaceChildren();
            if (!source) return;
            const rows = [['Parselin tamamı', source], ...parts.map((p, i) => [partName(i), p])];
            for (const [label, f] of rows) {
                const row = document.createElement('p'); row.textContent = `${label}: ${format(g.area(f))} m² · çevre ${format(g.perimeter(f))} m`;
                if(f!==source){const frontage=g.partFrontage(f,source,[...frontEdges]);row.textContent+=' · yol cephesi '+(frontage===null?'veri yok':format(frontage)+' m');}
                row.dataset.parcelResult = label; q('results').append(row);
            }
            for (const [i, line] of lines.entries()) {
                const row = document.createElement('p'); row.textContent = `Bölme çizgisi ${i + 1}: ${format(line.cutLength)} m`; q('results').append(row);
            }
            extensions.forEach(fn => fn());
        };
        const draw = () => {
            shapes.clearLayers();
            parts.forEach((p, i) => {
                L.geoJSON(p, { interactive: false, style: { color: colors[i], fillColor: colors[i], fillOpacity: 0.3, weight: 3 } }).addTo(shapes);
                const point=t.pointOnFeature(p).geometry.coordinates;L.marker([point[1],point[0]],{interactive:false,icon:L.divIcon({className:'parcel-tools__part-label',html:'P'+(i+1),iconSize:[40,24]})}).addTo(shapes);
            });
            lines.forEach(line => L.polyline(line.endpoints.map(p => [p[1], p[0]]), { interactive: false, color: '#111827', dashArray: '8 5', weight: 3 }).addTo(shapes));
            render();
        };
        const clear = () => { invalidateZoning(); picking = false; edgeMode=false; frontEdges.clear(); autoFrontage=null; edgeLayer.clearLayers(); frontageOutput.textContent='veri yok'; points = []; remainderPart=false; remainderSet=new Set(); parts = []; lines = []; shapes.clearLayers(); handles.clearLayers(); sizeEdgeLayer.clearLayers(); sizeField('summary').textContent=''; render(); message('Parsel eski haline getirildi.'); };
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
        button.addEventListener('click', () => { panel.hidden = !panel.hidden; button.setAttribute('aria-expanded', String(!panel.hidden)); map.invalidateSize(); if(!panel.hidden)focusParcel(); });
        q('close').addEventListener('click', () => { panel.hidden = true; picking = false; edgeMode=false; renderFrontage(); button.setAttribute('aria-expanded', 'false'); map.invalidateSize(); });
        q('clear').addEventListener('click', clear);
        q('split').addEventListener('click', () => { clear(); onStart(); picking = true; message('Parselin dışından başlayıp diğer tarafına uzanan iki nokta seçin.'); });
        // Hızlı bölme: eşit parça veya m² parça; yön otomatik (kesim çizgileri en kısa olan yön seçilir).
        const quickLabels = { equal: ['Parça sayısı', '2', '50', '1', 2], area: ['Parça alanı (m²)', '1', '', '0.01', 500] };
        q('quick-mode').addEventListener('change', () => {
            const [label, min, max, step, value] = quickLabels[q('quick-mode').value];
            const input = q('quick-value');
            q('quick-label').textContent = label; input.min = min; input.step = step; input.value = value;
            if (max) input.max = max; else input.removeAttribute('max');
        });
        const quickSplit = () => {
            onStart(); picking = false; edgeMode = false; renderFrontage(); handles.clearLayers();
            try {
                if (!source) throw new Error('Önce haritadan bir parsel seçin.');
                const mode = q('quick-mode').value, value = Number(q('quick-value').value);
                if (mode === 'equal' && (!Number.isInteger(value) || value < 2 || value > 50)) throw new Error('Parça sayısı 2 ile 50 arasında tam sayı olmalı.');
                if (mode === 'area') {
                    if (!Number.isFinite(value) || value <= 0) throw new Error('Parça alanını (m²) girin.');
                    if (value >= g.area(source) - 0.005) throw new Error('Parça alanı parselin tamamından küçük olmalı.');
                }
                const run = direction => mode === 'equal' ? g.equal(source, value, direction, 0, null) : g.mixed(source, [], 'area', value, direction, 0, null);
                let best = null, lastError = null;
                for (const direction of ['ns', 'ew']) {
                    try {
                        const result = run(direction), length = result.lines.reduce((sum, line) => sum + (line.cutLength || 0), 0);
                        if (!best || length < best.length) best = { result, length };
                    } catch (error) { lastError = error; }
                }
                if (!best) throw lastError || new Error('Bu parsel bu şekilde bölünemedi. Gelişmiş araçları deneyin.');
                const result = best.result;
                remainderPart = !!result.remainder; remainderSet = new Set(); parts = result.parts; lines = result.lines; draw();
                const full = remainderPart ? parts.length - 1 : parts.length;
                message(mode === 'equal'
                    ? `${parts.length} eşit parçaya bölündü (her biri yaklaşık ${format(g.area(source) / parts.length)} m²).`
                    : `${full} parça × ${format(value)} m²${remainderPart ? ` + artık parça ${format(g.area(parts.at(-1)))} m²` : ''}.`);
            } catch (e) { message(e.message); }
        };
        q('quick-apply').addEventListener('click', quickSplit);
        q('quick-value').addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); quickSplit(); } });
        // Hızlı PDF: Gelişmiş araçlardaki PDF düğmesini çalıştırır, durumu ana satıra yansıtır.
        const pdfButton = pdfPanel.querySelector('[data-pdf]'), pdfStatus = pdfPanel.querySelector('[data-pdf-status]');
        new MutationObserver(() => { if (pdfStatus.textContent) message(pdfStatus.textContent); }).observe(pdfStatus, { childList: true, characterData: true, subtree: true });
        q('pdf').addEventListener('click', () => { if (!pdfButton.disabled) pdfButton.click(); });
        root.querySelector('[data-measure-toggle]')?.addEventListener('click', () => { picking = false; edgeMode=false; renderFrontage(); });
        const api = {
            setParcel(geometry, meta) {
                const next = JSON.stringify(geometry);
                metadata = { ...meta };
                if (next === key) return;
                clear(); elevationText='veri yok';elevationPanel.querySelector('output').textContent=elevationText; nearbyOutput.textContent='veri yok'; priceStatus.textContent=''; price.value=''; key = next;
                try { source = g.polygon(geometry); button.hidden = false; populateEdges(); populateZoningEdges(); updateSizeInfo(); valuePanel.querySelector('[data-price-category]').value=/tarla/i.test(metadata.quality||'')?'Tarla':'Arsa'; render(); loadElevation(); plan?.setParcel(source,metadata); }
                catch { source = null; button.hidden = true; panel.hidden = true; }
            },
            reset() { plan?.reset(); source = null; metadata = {}; key = ''; clear(); panel.hidden = true; button.hidden = true; },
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
