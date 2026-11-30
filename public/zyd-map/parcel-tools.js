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
            <p class="parcel-tools__notice">Değerler bilgi amaçlıdır, resmi ölçüm yerine geçmez.</p>
            <div class="parcel-tools__actions"><button type="button" data-pt="split">Parseli Böl</button><button type="button" data-pt="clear">Temizle</button></div>
            <p data-pt="status" role="status" aria-live="polite">Bölme için haritada iki nokta seçin.</p><div data-pt="results"></div><div data-pt="extensions"></div>`;
        root.querySelector('.project-explorer__body').before(panel);
        const q = name => panel.querySelector(`[data-pt="${name}"]`);
        const format = n => Number(n).toLocaleString('tr-TR', { maximumFractionDigits: 2 });
        const message = s => { q('status').textContent = s; };
        const shapes = L.layerGroup().addTo(map), handles = L.layerGroup().addTo(map);
        let source = null, metadata = {}, key = '', parts = [], lines = [], picking = false, points = [];
        const colors = ['#15803d', '#ea580c', '#7c3aed', '#0284c7'];
        const extensions = [];
        const section = (title, html) => {
            const node = document.createElement('details');
            const summary = document.createElement('summary'); summary.textContent = title; node.append(summary);
            const content = document.createElement('div'); content.innerHTML = html; node.append(content); q('extensions').append(node); return content;
        };
        const valuePanel = section('Değer hesabı', `<label>Metrekare fiyatı (TL)<input type="number" min="0" max="1000000000000" step="0.01" inputmode="decimal" data-price></label><button type="button" data-average>Bölge ortalaması</button><output data-price-status></output><output data-values></output>`);
        const price = valuePanel.querySelector('[data-price]');
        const priceStatus = valuePanel.querySelector('[data-price-status]');
        extensions.push(() => {
            const amount = Number(price.value);
            valuePanel.querySelector('[data-values]').textContent = price.value !== '' && Number.isFinite(amount) && amount >= 0 && amount <= 1e12
                ? [['Parselin tamamı', source], ...parts.map((p, i) => [`${String.fromCharCode(65 + i)} parçası`, p])].map(([name, p]) => `${name}: ${(g.area(p) * amount).toLocaleString('tr-TR', { style: 'currency', currency: 'TRY', maximumFractionDigits: 2 })}`).join('\n') : 'Tahmini değer: veri yok';
        });
        price.addEventListener('input', renderValues);
        function renderValues() { extensions.forEach(fn => fn()); }
        valuePanel.querySelector('[data-average]').addEventListener('click', async event => {
            const snapshot = key;
            if (!metadata.city || !metadata.district || !metadata.neighborhood) { priceStatus.textContent = 'yeterli veri yok — il, ilçe ve mahalle gerekli'; return; }
            event.target.disabled = true; priceStatus.textContent = 'Hesaplanıyor…';
            try {
                const response = await fetch('/api/projeler/parsel-fiyat-ortalamasi?' + new URLSearchParams({ city: metadata.city, district: metadata.district, neighborhood: metadata.neighborhood }), { signal: AbortSignal.timeout(15000), headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error();
                const reply = await response.json();
                if (snapshot !== key) return;
                priceStatus.textContent = `${reply.message} (${reply.count} ilan)`;
                if (reply.count >= 5 && Number.isFinite(reply.price_per_m2) && reply.price_per_m2 > 0) { price.value = reply.price_per_m2; render(); }
            } catch { if (snapshot === key) priceStatus.textContent = 'veri yok — ortalama alınamadı'; }
            finally { event.target.disabled = false; }
        });
        const autoPanel = section('Otomatik bölme', `<label>A parçası (m²)<input type="number" min="0.01" step="0.01" inputmode="decimal" data-target></label><label>Bölme yönü<select data-direction><option value="ns">Kuzey-güney</option><option value="ew">Doğu-batı</option><option value="edge">Seçilen kenara paralel</option></select></label><label>Paralel kenar<select data-edge></select></label><div class="parcel-tools__actions"><button type="button" data-auto>Alanı böl</button><label>Eşit parça sayısı<select data-equal-count><option>2</option><option>3</option><option>4</option></select></label><button type="button" data-equal>Eşit parçalara böl</button></div><p>Çizginin yönü seçilir. A alanı ±1 m² doğrulukla hesaplanır. Karmaşık parsellerde başka yön gerekebilir.</p>`);
        const edgeChoice = autoPanel.querySelector('[data-edge]');
        const populateEdges = () => {
            const previous = edgeChoice.value; edgeChoice.replaceChildren();
            if (source) g.edges(source).forEach((edge,i) => { const option = document.createElement('option'); option.value=i; option.textContent=`Kenar ${i+1} (${format(t.length(edge,{units:'meters'}))} m)`; edgeChoice.append(option); });
            if ([...edgeChoice.options].some(o=>o.value===previous)) edgeChoice.value=previous;
        };
        const autoSplit = equal => {
            onStart(); picking = false; handles.clearLayers();
            try {
                const direction = autoPanel.querySelector('[data-direction]').value;
                const edge = Number(edgeChoice.value);
                let result;
                if (equal) result = g.equal(source, Number(autoPanel.querySelector('[data-equal-count]').value), direction, edge);
                else { const cut = g.automatic(source,Number(autoPanel.querySelector('[data-target]').value),direction,edge); result={parts:cut.parts,lines:[cut]}; }
                parts=result.parts; lines=result.lines; draw(); message('Otomatik bölme tamamlandı. Alan hassasiyeti ±1 m².');
            } catch(e) { message(e.message); }
        };
        autoPanel.querySelector('[data-auto]').addEventListener('click',()=>autoSplit(false));
        autoPanel.querySelector('[data-equal]').addEventListener('click',()=>autoSplit(true));
        const render = () => {
            q('results').replaceChildren();
            if (!source) return;
            const rows = [['Parselin tamamı', source], ...parts.map((p, i) => [`${String.fromCharCode(65 + i)} parçası`, p])];
            for (const [label, f] of rows) {
                const row = document.createElement('p'); row.textContent = `${label}: ${format(g.area(f))} m² · çevre ${format(g.perimeter(f))} m`;
                row.dataset.parcelResult = label; q('results').append(row);
            }
            for (const [i, line] of lines.entries()) {
                const row = document.createElement('p'); row.textContent = `Bölme çizgisi ${i + 1}: ${format(line.cutLength)} m`; q('results').append(row);
            }
            extensions.forEach(fn => fn());
        };
        const draw = () => {
            shapes.clearLayers();
            parts.forEach((p, i) => L.geoJSON(p, { interactive: false, style: { color: colors[i], fillColor: colors[i], fillOpacity: 0.3, weight: 3 } }).addTo(shapes));
            lines.forEach(line => L.polyline(line.endpoints.map(p => [p[1], p[0]]), { interactive: false, color: '#111827', dashArray: '8 5', weight: 3 }).addTo(shapes));
            render();
        };
        const clear = () => { picking = false; points = []; parts = []; lines = []; shapes.clearLayers(); handles.clearLayers(); render(); message('Parsel eski haline getirildi.'); };
        const applyManual = () => {
            try {
                const result = g.cut(source, points); parts = result.parts; lines = [result]; draw(); message('A yeşil, B turuncu. Uçları sürükleyerek çizgiyi değiştirebilirsiniz.');
            } catch (error) { parts = []; lines = []; draw(); message(error.message); }
        };
        const addHandle = coordinate => {
            const index = points.length - 1;
            const marker = L.marker([coordinate[1], coordinate[0]], { draggable: true, autoPan: true, title: `Bölme ucu ${index + 1}`, alt: `Bölme ucu ${index + 1}`, icon: L.divIcon({ className: 'parcel-tools__handle', html: `${index + 1}`, iconSize: [44, 44], iconAnchor: [22, 22] }) }).addTo(handles);
            marker.on('drag', () => { const p = marker.getLatLng(); points[index] = [p.lng, p.lat]; applyManual(); });
        };
        button.addEventListener('click', () => { panel.hidden = !panel.hidden; button.setAttribute('aria-expanded', String(!panel.hidden)); map.invalidateSize(); });
        q('close').addEventListener('click', () => { panel.hidden = true; picking = false; button.setAttribute('aria-expanded', 'false'); map.invalidateSize(); });
        q('clear').addEventListener('click', clear);
        q('split').addEventListener('click', () => { clear(); onStart(); picking = true; message('Parselin dışından başlayıp diğer tarafına uzanan iki nokta seçin.'); });
        root.querySelector('[data-measure-toggle]')?.addEventListener('click', () => { picking = false; });
        const api = {
            setParcel(geometry, meta) {
                const next = JSON.stringify(geometry);
                metadata = { ...meta };
                if (next === key) return;
                clear(); key = next;
                try { source = g.polygon(geometry); button.hidden = false; populateEdges(); render(); }
                catch { source = null; button.hidden = true; panel.hidden = true; }
            },
            reset() { source = null; metadata = {}; key = ''; clear(); panel.hidden = true; button.hidden = true; },
            pick(latlng) {
                if (!picking) return false;
                points.push([latlng.lng, latlng.lat]); addHandle(points.at(-1));
                if (points.length === 2) { picking = false; applyManual(); }
                else message('İkinci noktayı parselin karşı tarafında seçin.');
                return true;
            },
            destroy() { shapes.remove(); handles.remove(); panel.remove(); button.remove(); },
        };
        return api;
    };
})();
