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
                try { source = g.polygon(geometry); button.hidden = false; render(); }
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
