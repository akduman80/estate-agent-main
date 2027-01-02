/* Alan / çevre ölçümü: haritada çizim, köşe düzenleme, dosyadan sınır ve sonuç kartı. */
(() => {
    'use strict';
    const MAX_EDIT = 100, LABELS = 60;
    const FIELDS = { city: 'İl', district: 'İlçe', neighborhood: 'Mahalle', block: 'Ada', parcel: 'Parsel', deedArea: 'Tapuda yazan yüzölçümü (m²)', quality: 'Taşınmaz niteliği' };
    window.ZydAreaTools = (map, root, { onStart = () => {}, onChange = () => {}, onPanel = () => {}, onOpen = () => {}, status = () => {} } = {}) => {
        const g = window.ZydParcelGeometry, t = window.turf, L = window.L, card = root.querySelector('[data-area-details]');
        if (!g || !t || !card) return null;
        const find = selector => root.querySelector(selector);
        const bar = find('[data-area-bar]'), barStatus = find('[data-area-status]'), filePanel = find('[data-file-panel]');
        const fileInput = find('[data-area-file]'), fileStatus = find('[data-file-status]'), systemSelect = find('[data-file-system]');
        const act = name => bar.querySelector(`[data-area="${name}"]`);
        const inputs = Object.fromEntries([...card.querySelectorAll('[data-declare]')].map(input => [input.dataset.declare, input]));
        const number = (value, digits = 2) => Number(value).toLocaleString('tr-TR', { minimumFractionDigits: digits, maximumFractionDigits: digits });
        const shape = L.layerGroup().addTo(map), handles = L.layerGroup().addTo(map);

        // points: [boylam, enlem]; kapanış noktası tekrar edilmez.
        let points = [], holes = [], closed = false, active = false, chosen = null, undo = [], redo = [];
        let source = { kind: 'draw' }, result = null, areas = [], address = null, infoKind = 'user', pendingFile = null;

        const sourceText = () => source.kind === 'file'
            ? `Dosyadan alındı (${source.name})${source.edited ? ', kullanıcı tarafından değiştirildi' : ''} – resmî veya güncel olduğu doğrulanmadı`
            : source.kind === 'shared' ? `Paylaşılan kullanıcı çizimi${source.edited ? ' (değiştirildi)' : ''} – yaklaşık ölçüm` : 'Kullanıcı çizimi – yaklaşık ölçüm';
        const infoText = () => infoKind === 'file' ? 'Dosyadan alındı – doğrulanmadı'
            : infoKind === 'mixed' ? 'Dosyadan alındı, kullanıcı tarafından değiştirildi – doğrulanmadı' : 'Kullanıcı tarafından girildi – doğrulanmadı';
        const declared = () => Object.fromEntries(Object.entries(inputs).map(([key, input]) => [key, input.value.trim()]).filter(([, value]) => value));
        const ringOf = list => [...list, list[0]];
        const geometry = () => ({ type: 'Polygon', coordinates: [points, ...holes].map(ringOf) });
        const edgesOf = (list, close) => list.slice(0, close ? undefined : -1).map((a, i) => ({ a, b: list[(i + 1) % list.length], length: g.distance(a, list[(i + 1) % list.length]) }));
        const crossing = () => points.length > 3 && t.kinks(geometry()).features.length > 0;
        const measure = () => {
            if (points.length < 3) return { error: 'Alan için en az 3 köşe gerekli.' };
            if (crossing()) return { error: 'Kenarlar birbirini kesiyor. Köşeleri sırayla yerleştirin.' };
            const feature = t.feature(geometry()), area = g.area(feature);
            if (!(area >= 1)) return { error: 'Çizilen alan çok küçük.' };
            const edges = edgesOf(points, true), center = t.centerOfMass(feature).geometry.coordinates;
            return { area, edges, center, geometry: feature.geometry, perimeter: edges.reduce((sum, edge) => sum + edge.length, 0) };
        };

        const label = (point, text, kind, shift = null) => {
            const node = document.createElement('span'); node.textContent = text;
            if (shift) node.style.transform = `translate(calc(-50% + ${shift[0]}px), calc(-50% + ${shift[1]}px))`;
            L.marker([point[1], point[0]], { interactive: false, keyboard: false, icon: L.divIcon({ className: `zyd-area-label zyd-area-label--${kind}`, html: node, iconSize: [0, 0] }) }).addTo(shape);
        };
        const pixels = (a, b) => map.latLngToContainerPoint([a[1], a[0]]).distanceTo(map.latLngToContainerPoint([b[1], b[0]]));
        const drawShape = () => {
            shape.clearLayers();
            if (!points.length) return;
            const style = { interactive: false, color: '#db8b19', weight: 3, fillOpacity: 0.16 }, latlngs = [points, ...holes].map(ring => ring.map(([lon, lat]) => [lat, lon]));
            if (closed) L.polygon(latlngs, style).addTo(shape);
            else {
                if (points.length > 2) L.polygon(latlngs[0], { ...style, stroke: false, fillOpacity: 0.1 }).addTo(shape);
                L.polyline(latlngs[0], style).addTo(shape);
            }
            const edges = edgesOf(points, closed);
            // Uzunluklar kenarın dış tarafına yazılır; köşe ve alan etiketleriyle çakışmaz.
            const turn = Math.sign(points.reduce((sum, a, i) => { const b = points[(i + 1) % points.length]; return sum + (a[0] - points[0][0]) * (b[1] - points[0][1]) - (b[0] - points[0][0]) * (a[1] - points[0][1]); }, 0)) || 1;
            if (edges.length <= LABELS) for (const { a, b, length } of edges) {
                if (pixels(a, b) < 50) continue;
                const p = map.latLngToContainerPoint([a[1], a[0]]), q = map.latLngToContainerPoint([b[1], b[0]]), size = p.distanceTo(q);
                label([(a[0] + b[0]) / 2, (a[1] + b[1]) / 2], `${number(length, length < 100 ? 2 : 1)} m`, 'edge', [Math.round(-(q.y - p.y) / size * turn * 44), Math.round((q.x - p.x) / size * turn * 24)]);
            }
            const xs = points.map(([lon, lat]) => map.latLngToContainerPoint([lat, lon]).x);
            if (closed && result?.area && Math.max(...xs) - Math.min(...xs) > 110) label(t.pointOnFeature(t.feature(geometry())).geometry.coordinates, `${number(result.area, result.area < 10000 ? 2 : 0)} m²`, 'total');
        };
        const drawHandles = () => {
            handles.clearLayers();
            if (!active) return;
            points.forEach((point, index) => {
                const first = !closed && index === 0 && points.length > 2;
                const title = first ? 'İlk köşe: alanı kapatmak için dokunun' : `Köşe ${index + 1}: sürükleyin veya seçin`;
                const marker = L.marker([point[1], point[0]], { draggable: true, autoPan: true, title, alt: title, zIndexOffset: 1000,
                    icon: L.divIcon({ className: `zyd-vertex${chosen === index ? ' zyd-vertex--chosen' : ''}${first ? ' zyd-vertex--first' : ''}`, html: `<span>${index + 1}</span>`, iconSize: [40, 40], iconAnchor: [20, 20] }) }).addTo(handles);
                marker.on('dragstart', () => remember());
                marker.on('drag', () => { const p = marker.getLatLng(); points[index] = [p.lng, p.lat]; result = closed ? measure() : null; drawShape(); showStatus(); });
                marker.on('dragend', () => { edited(); chosen = index; update(); });
                marker.on('click', () => { if (first) return finish(); chosen = chosen === index ? null : index; drawHandles(); showStatus(); });
            });
            if (closed && points.length < MAX_EDIT) edgesOf(points, true).forEach(({ a, b }, index) => {
                if (pixels(a, b) < 84) return;
                const marker = L.marker([(a[1] + b[1]) / 2, (a[0] + b[0]) / 2], { title: 'Yeni köşe ekle', alt: 'Yeni köşe ekle', draggable: true, zIndexOffset: 500,
                    icon: L.divIcon({ className: 'zyd-midpoint', html: '<span>+</span>', iconSize: [34, 34], iconAnchor: [17, 17] }) }).addTo(handles);
                const insert = () => { const p = marker.getLatLng(); remember(); points.splice(index + 1, 0, [p.lng, p.lat]); edited(); chosen = index + 1; update(); };
                marker.on('click', insert); marker.on('dragend', insert);
            });
        };
        const showStatus = () => {
            act('undo').disabled = !undo.length; act('redo').disabled = !redo.length;
            act('delete').hidden = chosen === null; act('finish').hidden = closed; act('finish').disabled = points.length < 3;
            act('redraw').hidden = !closed; act('clear').disabled = !points.length; act('close').textContent = closed ? 'Bitti' : 'Vazgeç';
            const open = edgesOf(points, false).reduce((sum, edge) => sum + edge.length, 0);
            if (closed) barStatus.textContent = result?.error || `${number(result.area)} m² · çevre ${number(result.perimeter)} m. Köşeleri sürükleyin, + ile köşe ekleyin.`;
            else if (!points.length) barStatus.textContent = 'Alanın köşelerine sırayla dokunun.';
            else if (points.length < 3) barStatus.textContent = `${points.length} köşe${open ? ` · ${number(open)} m` : ''}. Sıradaki köşeye dokunun.`;
            else { const draft = measure(); barStatus.textContent = draft.error || `${points.length} köşe · ${number(draft.area)} m² · çevre ${number(draft.perimeter)} m. Bitince Tamamla'ya basın.`; }
        };
        const remember = () => { undo.push(JSON.stringify({ points, closed })); if (undo.length > 100) undo.shift(); redo = []; };
        const edited = () => { if (source.kind !== 'draw') source.edited = true; };
        const metadata = () => {
            const info = declared();
            return { city: info.city || address?.city, district: info.district || address?.district, neighborhood: info.neighborhood || address?.neighborhood,
                block: info.block, parcel: info.parcel, quality: info.quality, deedArea: info.deedArea, declared: Object.keys(info).length > 0, declaredLabel: infoText(),
                latitude: result.center[1], longitude: result.center[0], source: sourceText() };
        };
        const emit = located => onChange(result?.area ? { geometry: result.geometry, center: result.center, metadata: metadata(), located } : null);
        const fill = (selector, rows) => find(selector).replaceChildren(...rows.map(text => { const node = document.createElement('li'); node.textContent = text; return node; }));
        const renderCard = () => {
            const ready = Boolean(result?.area);
            find('[data-area-ready]').hidden = !ready;
            find('[data-area-error]').hidden = ready; find('[data-area-error]').textContent = result?.error || '';
            const badge = find('[data-area-source]'); badge.textContent = sourceText(); badge.dataset.kind = source.kind;
            find('[data-area-edit]').hidden = active || holes.length > 0 || points.length > MAX_EDIT;
            if (!ready) return;
            find('[data-area-m2]').textContent = `${number(result.area)} m²`;
            find('[data-area-donum]').textContent = `${number(result.area / 1000, 3)} dönüm`;
            find('[data-area-hectare]').textContent = `${number(result.area / 10000, 4)} hektar`;
            find('[data-area-perimeter]').textContent = `${number(result.perimeter)} m`;
            find('[data-area-holes]').hidden = !holes.length;
            find('[data-area-center]').textContent = `${result.center[1].toFixed(6)}, ${result.center[0].toFixed(6)}`;
            find('[data-area-address-row]').hidden = !address?.address; find('[data-area-address]').textContent = address?.address || '';
            find('[data-area-edge-title]').textContent = `Kenar uzunlukları (${result.edges.length})`;
            fill('[data-area-edges]', result.edges.map(({ length }, i) => `${i + 1} → ${(i + 1) % points.length + 1}: ${number(length)} m`));
            fill('[data-area-corners]', points.map(([lon, lat]) => `${lat.toFixed(7)}, ${lon.toFixed(7)}`));
            find('[data-declare-badge]').textContent = infoText(); find('[data-declare-badge]').hidden = !Object.keys(declared()).length;
            const place = encodeURIComponent(`${result.center[1].toFixed(6)},${result.center[0].toFixed(6)}`);
            find('[data-area-google]').href = `https://www.google.com/maps/search/?api=1&query=${place}`;
            find('[data-area-directions]').href = `https://www.google.com/maps/dir/?api=1&destination=${place}&dir_action=navigate`;
        };
        const update = () => {
            result = closed ? measure() : null;
            drawShape(); drawHandles(); showStatus(); renderCard(); emit(false);
        };
        const open = () => { active = true; bar.hidden = false; root.classList.add('project-explorer--drawing'); map.doubleClickZoom.disable(); document.body.classList.add('zyd-map-drawing'); find('[data-area-start]').setAttribute('aria-pressed', 'true'); onOpen(bar); };
        const stop = () => {
            if (!active) return;
            active = false; chosen = null; bar.hidden = true; root.classList.remove('project-explorer--drawing'); document.body.classList.remove('zyd-map-drawing'); map.doubleClickZoom.enable();
            find('[data-area-start]').setAttribute('aria-pressed', 'false');
            if (!closed) { points = []; undo = []; redo = []; }
            drawShape(); drawHandles(); renderCard();
        };
        const wipe = () => {
            points = []; holes = []; closed = false; chosen = null; undo = []; redo = []; areas = []; address = null; infoKind = 'user'; source = { kind: 'draw' };
            Object.values(inputs).forEach(input => { input.value = ''; });
            find('[data-area-picker-label]').hidden = true; find('[data-area-share-fallback]').hidden = true;
            update();
        };
        const clear = () => { wipe(); stop(); onPanel(null); find('[data-area-show]').hidden = true; status('Ölçüm temizlendi.'); };
        const start = () => {
            if (active) return;
            if (closed && (holes.length || points.length > MAX_EDIT)) { onPanel('area'); status('Bu alan elle düzenlenemeyecek kadar ayrıntılı. Yeni çizim için önce Temizle\'ye basın.'); return; }
            onStart(); onPanel(closed ? 'area' : null); open(); drawHandles(); showStatus(); renderCard();
            status(closed ? 'Köşeleri düzenleyebilirsiniz.' : 'Alan çizimi açık. Uydu görünümü köşeleri seçmeyi kolaylaştırır.');
        };
        const redraw = () => { wipe(); onPanel(null); find('[data-area-show]').hidden = true; open(); showStatus(); };
        const finish = () => {
            const draft = measure();
            if (draft.error) { barStatus.textContent = draft.error; return; }
            remember(); closed = true; chosen = null; update(); emit(true);
            find('[data-area-show]').hidden = false; onPanel('area'); status('Ölçüm hazır. Sonuçlar yaklaşık değerdir.');
        };
        const removeVertex = () => {
            if (chosen === null) return;
            if (closed && points.length <= 3) { barStatus.textContent = 'Alanda en az 3 köşe kalmalı.'; return; }
            remember(); points.splice(chosen, 1); chosen = null; edited(); update();
        };
        const travel = (from, to) => {
            if (!from.length) return;
            to.push(JSON.stringify({ points, closed })); ({ points, closed } = JSON.parse(from.pop())); chosen = null; update();
            if (!closed) onPanel(null);
        };
        const load = (area, next) => {
            onStart(); undo = []; redo = []; chosen = null; address = null;
            points = area.points.map(point => [...point]); holes = area.holes || []; closed = true; source = next;
            infoKind = next.kind === 'file' && Object.keys(area.info || {}).length ? 'file' : 'user';
            for (const [key, input] of Object.entries(inputs)) input.value = area.info?.[key] || '';
            find('[data-declare-box]').open = infoKind === 'file';
            stop(); update(); emit(true);
            find('[data-area-show]').hidden = false; onPanel('area');
            map.fitBounds(L.latLngBounds(points.map(([lon, lat]) => [lat, lon])), { padding: [60, 60], maxZoom: 20, animate: false });
        };
        const openFile = async (file, system = null) => {
            fileStatus.textContent = 'Dosya okunuyor…';
            try {
                const reply = await window.ZydAreaFiles.read(file, system);
                areas = reply.areas; pendingFile = null; find('[data-file-system-label]').hidden = true;
                const next = { kind: 'file', name: file.name.slice(0, 60) };
                load(areas[0], next);
                const picker = find('[data-area-picker]');
                picker.replaceChildren(...areas.map((area, i) => new Option([area.name || `Alan ${i + 1}`, area.info.block && `Ada ${area.info.block}`, area.info.parcel && `Parsel ${area.info.parcel}`].filter(Boolean).join(' · '), String(i))));
                find('[data-area-picker-label]').hidden = areas.length < 2;
                const text = `${areas.length > 1 ? `${areas.length} alan bulundu; ilki açıldı.` : 'Dosyadaki alan açıldı.'}${reply.skipped ? ` ${reply.skipped} alan hatalı olduğu için atlandı.` : ''} Koordinat sistemi: ${reply.system}.`;
                fileStatus.textContent = text; status(text);
            } catch (error) {
                pendingFile = error.needsSystem ? file : null;
                find('[data-file-system-label]').hidden = !error.needsSystem;
                fileStatus.textContent = error.message || 'Dosya açılamadı.'; status(fileStatus.textContent);
            }
        };

        const shareUrl = () => holes.length || points.length > MAX_EDIT ? null
            : `${location.origin}/projeler#alan=${points.map(([lon, lat]) => `${lat.toFixed(7)},${lon.toFixed(7)}`).join(';')}`;
        const report = () => {
            const info = Object.entries(declared()).map(([key, value]) => `${FIELDS[key]}: ${value}`);
            return ['ZYDEMLAK – Ölçüm sonucu', `Kaynak: ${sourceText()}`, '',
                `Alan: ${number(result.area)} m² (${number(result.area / 1000, 3)} dönüm / ${number(result.area / 10000, 4)} hektar)`, `Çevre: ${number(result.perimeter)} m`,
                `Merkez: ${result.center[1].toFixed(6)}, ${result.center[0].toFixed(6)}`, ...(address?.address ? [`Adres (OpenStreetMap): ${address.address}`] : []), '',
                'Kenar uzunlukları:', ...result.edges.map(({ length }, i) => `${i + 1} → ${(i + 1) % points.length + 1}: ${number(length)} m`), '',
                'Köşe koordinatları (enlem, boylam):', ...points.map(([lon, lat], i) => `${i + 1}: ${lat.toFixed(7)}, ${lon.toFixed(7)}`),
                ...(info.length ? ['', `${infoText()}:`, ...info] : []), '', 'Resmî kadastro verisi değildir; resmî işlemlerde kullanılamaz.'].join('\n');
        };
        const copy = async (text, message) => {
            try { await navigator.clipboard.writeText(text); status(message); }
            catch { const box = find('[data-area-share-text]'); box.value = text; find('[data-area-share-fallback]').hidden = false; box.focus(); box.select(); status('Otomatik kopyalanamadı. Aşağıdaki metni kopyalayabilirsiniz.'); }
        };
        const share = async () => {
            const url = shareUrl(), text = `Alan: ${number(result.area)} m² · Çevre: ${number(result.perimeter)} m\n${sourceText()}. Resmî kadastro verisi değildir.`;
            if (navigator.share) {
                try { await navigator.share({ title: 'ZYDEMLAK – Ölçüm sonucu', text, ...(url ? { url } : {}) }); status('Ölçüm paylaşıldı.'); return; }
                catch (error) { if (error.name === 'AbortError') { status('Paylaşım iptal edildi.'); return; } }
            }
            await copy(url ? `${text}\n${url}` : report(), url ? 'Ölçüm özeti ve harita bağlantısı kopyalandı.' : 'Ölçüm sonucu kopyalandı.');
        };
        const openShared = () => {
            const match = location.hash.match(/^#alan=([-0-9.,;]{20,3000})$/);
            if (!match) return false;
            const list = match[1].split(';').map(pair => pair.split(',').map(Number)).map(([lat, lon]) => [lon, lat]);
            if (list.length < 3 || list.length > MAX_EDIT || list.some(([lon, lat]) => !(Math.abs(lon) <= 180 && Math.abs(lat) <= 85))) { status('Paylaşılan alan bağlantısı okunamadı.'); return false; }
            load({ points: list }, { kind: 'shared' });
            if (!result?.area) { clear(); status('Paylaşılan alan bağlantısı okunamadı.'); return false; }
            status('Paylaşılan alan açıldı. Sonuçlar yaklaşık değerdir.');
            return true;
        };

        for (const [name, run] of Object.entries({ undo: () => travel(undo, redo), redo: () => travel(redo, undo), delete: removeVertex, finish, redraw, clear,
            close: () => { const cancelled = !closed; stop(); if (cancelled) status('Çizimden vazgeçildi.'); } })) act(name).addEventListener('click', run);
        find('[data-area-start]').addEventListener('click', () => active ? stop() : start());
        find('[data-area-show]').addEventListener('click', () => { renderCard(); onPanel('area'); });
        find('[data-file-open]').addEventListener('click', () => { stop(); onPanel('file'); });
        find('[data-file-choose]').addEventListener('click', () => fileInput.click());
        fileInput.addEventListener('change', () => { const file = fileInput.files[0]; fileInput.value = ''; if (file) openFile(file); });
        systemSelect.append(...Object.entries(window.ZydAreaFiles.SYSTEMS).map(([code, { label: text }]) => new Option(text, code)));
        systemSelect.addEventListener('change', () => { if (systemSelect.value && pendingFile) openFile(pendingFile, systemSelect.value); });
        filePanel.addEventListener('dragover', event => event.preventDefault());
        filePanel.addEventListener('drop', event => { event.preventDefault(); const file = event.dataTransfer.files[0]; if (file) openFile(file); });
        find('[data-area-picker]').addEventListener('change', event => load(areas[Number(event.target.value)], { kind: 'file', name: source.name }));
        find('[data-area-edit]').addEventListener('click', start);
        find('[data-area-copy]').addEventListener('click', () => copy(report(), 'Ölçüm sonucu kopyalandı.'));
        find('[data-area-share]').addEventListener('click', share);
        find('[data-area-split]').addEventListener('click', () => find('[data-split-toggle]')?.click());
        find('[data-area-clear]').addEventListener('click', clear);
        card.addEventListener('input', event => { if (!event.target.matches('[data-declare]')) return; if (infoKind === 'file') infoKind = 'mixed'; renderCard(); emit(false); });
        const rescale = () => { drawShape(); drawHandles(); };
        map.on('zoomend', rescale);
        const keys = event => {
            if (!active || event.target.matches?.('input,select,textarea')) return;
            if (['Delete', 'Backspace'].includes(event.key) && chosen !== null) { event.preventDefault(); removeVertex(); }
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'z') { event.preventDefault(); if (event.shiftKey) travel(redo, undo); else travel(undo, redo); }
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'y') { event.preventDefault(); travel(redo, undo); }
        };
        document.addEventListener('keydown', keys);
        showStatus();
        return {
            start, stop, openShared,
            isActive: () => active,
            click(latlng) {
                if (!active) return false;
                if (closed) { chosen = null; drawHandles(); showStatus(); return true; }
                if (points.length >= MAX_EDIT) { barStatus.textContent = `En fazla ${MAX_EDIT} köşe eklenebilir.`; return true; }
                remember(); points.push([latlng.lng, latlng.lat]); chosen = null; update(); return true;
            },
            setAddress(value, center) { if (result?.area && center === result.center) { address = value; renderCard(); emit(false); } },
            destroy() { document.body.classList.remove('zyd-map-drawing'); map.off('zoomend', rescale); document.removeEventListener('keydown', keys); shape.remove(); handles.remove(); },
        };
    };
})();
