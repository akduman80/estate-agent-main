(() => {
    'use strict';
    window.ZydProjectsExplorer = (root, options = {}) => {
    if (!root || root.zydExplorer) return root?.zydExplorer;
    const find = selector => root.querySelector(selector);
    const status = message => { find('[data-status]').textContent = message; };
    // Keep the map toolbar below the site's sticky header when the page is opened at #projects-map-explorer.
    // The body's overflow setting makes browsers ignore scroll-margin here, so align with scrollTo as well.
    const stickyOffset = () => {
        const header = [...document.querySelectorAll('header')].find(h => ['sticky', 'fixed'].includes(getComputedStyle(h).position));
        return Math.ceil(header?.getBoundingClientRect().height || 0) + 12;
    };
    const applyOffset = () => { root.style.scrollMarginTop = `${stickyOffset()}px`; };
    const alignToHash = () => {
        if (!root.id || location.hash !== `#${root.id}`) return;
        const offset = stickyOffset(), top = root.getBoundingClientRect().top;
        // Only move a section left under the header by the anchor jump; never undo the visitor's own scrolling.
        if (top < offset - 1 && top > -root.offsetHeight) window.scrollTo(0, Math.max(0, top + window.scrollY - offset));
    };
    applyOffset();
    window.addEventListener('resize', applyOffset);
    window.addEventListener('hashchange', alignToHash);
    requestAnimationFrame(alignToHash);
    if (document.readyState !== 'complete') window.addEventListener('load', () => setTimeout(alignToHash, 0), { once: true });
    if (!window.L) {
        status('Harita yüklenemedi. Sayfayı yenileyin. Proje listesi aşağıda kullanılabilir.');
        return;
    }
    const L = window.L;
    // GeoJSON is [longitude, latitude]; Leaflet is [latitude, longitude].
    const parcelPerimeter = (geometry, L) => {
        const polygons = geometry?.type === 'Polygon' ? [geometry.coordinates]
            : geometry?.type === 'MultiPolygon' ? geometry.coordinates : null;
        if (!Array.isArray(polygons) || !polygons.length) return null;
        let total = 0;
        for (const polygon of polygons) {
            const ring = polygon?.[0]; // Exterior rings only, without joining separate parts.
            if (!Array.isArray(ring) || ring.length < 3) return null;
            if (!ring.every(p => Array.isArray(p) && p.length >= 2
                && Number.isFinite(p[0]) && Math.abs(p[0]) <= 180
                && Number.isFinite(p[1]) && Math.abs(p[1]) <= 90)) return null;
            if (new Set(ring.map(p => `${p[0]},${p[1]}`)).size < 3) return null;
            const points = ring.map(p => L.latLng(p[1], p[0]));
            // On a closed ring the last-to-first edge has zero length.
            for (let i = 0; i < points.length; i++) total += points[i].distanceTo(points[(i + 1) % points.length]);
        }
        return Number.isFinite(total) && total > 0 ? total : null;
    };
    const metresBetween = (a, b) => window.ZydParcelGeometry ? window.ZydParcelGeometry.distance([a.lng, a.lat], [b.lng, b.lat]) : a.distanceTo(b);
    const formatMeasurement = (value, digits = 2) => value.toLocaleString('tr-TR', { maximumFractionDigits: digits });

    const attachMeasurement = (map, root, L) => {
        if (!root.hasAttribute('data-map-measurements')) return null;
        const toggle = root.querySelector('[data-measure-toggle]');
        const panel = root.querySelector('[data-measure-panel]');
        const status = root.querySelector('[data-measure-status]');
        const clear = root.querySelector('[data-measure-clear]');
        const close = root.querySelector('[data-measure-close]');
        const layer = L.layerGroup();
        let active = false;
        let points = [];
        const reset = () => {
            layer.clearLayers();
            points = [];
            status.textContent = 'Başlangıç noktasını seçin';
        };
        const stop = () => {
            active = false;
            map.getContainer().classList.remove('zyd-map-measuring');
            reset();
            layer.remove();
            panel.hidden = true;
            toggle.setAttribute('aria-pressed', 'false');
        };
        const startOrStop = () => {
            if (active) return stop();
            active = true;
            map.getContainer().classList.add('zyd-map-measuring');
            reset();
            layer.addTo(map);
            panel.hidden = false;
            toggle.setAttribute('aria-pressed', 'true');
        };
        toggle.addEventListener('click', startOrStop);
        clear.addEventListener('click', reset);
        close.addEventListener('click', stop);
        return {
            close: stop,
            pick(latlng) {
                if (!active) return false;
                if (points.length === 2) return true;
                const point = L.latLng(latlng.lat, latlng.lng);
                points.push(point);
                L.marker(point, { interactive: false, keyboard: false,
                    icon: L.divIcon({ className: 'zyd-measure-point', html: points.length === 1 ? 'A' : 'B', iconSize: [28, 28], iconAnchor: [14, 14] }),
                }).addTo(layer);
                if (points.length === 1) status.textContent = 'Bitiş noktasını seçin';
                else {
                    L.polyline(points, { interactive: false, color: '#075fc5', weight: 4 }).addTo(layer);
                    const metres = metresBetween(points[0], points[1]);
                    status.textContent = `Kuş uçuşu mesafe: ${formatMeasurement(metres)} m · ${formatMeasurement(metres / 1000, 5)} km`;
                }
                return true;
            },
            destroy() {
                stop();
                toggle.removeEventListener('click', startOrStop);
                clear.removeEventListener('click', reset);
                close.removeEventListener('click', stop);
            },
        };
    };


    // Otomatik kadastro sorgusu yalnızca izinli sağlayıcı açıldığında (config/parcel_tools.php) çalışır.
    const { parcelUrl, addressUrl } = root.dataset;
    const records = JSON.parse(root.dataset.records || '[]');
    const map = L.map(find('.project-explorer__map')).setView([37.074, 36.246], 12);
    const measurement = attachMeasurement(map, root, L);
    const parcelTools = window.ZydParcelTools?.(map, root, {
        onStart: () => { measurement?.close(); areaTools?.stop(); },
        onMissing: () => { areaTools?.start(); status('Bölme için önce alanı çizin veya dosya yükleyin.'); },
    });
    // Alan / çevre ölçümü yalnızca Projeler haritasında yüklenir; ilan formundaki haritada yoktur.
    let areaController = null, areaAddress = null;
    const areaTools = window.ZydAreaTools?.(map, root, {
        onStart: () => { measurement?.close(); parcelTools?.close(); },
        onPanel: name => setPanel(name),
        // Telefonda çizim çubuğu ve harita birlikte görünsün.
        onOpen: bar => { if (window.innerWidth <= 640 && !root.classList.contains('project-explorer--expanded')) window.scrollTo(0, bar.getBoundingClientRect().top + window.scrollY - stickyOffset() + 8); },
        status,
        onChange: area => {
            if (!area) { areaController?.abort(); areaAddress = null; parcelTools?.reset(); return; }
            parcelTools?.setParcel(area.geometry, area.metadata);
            locateArea(area.center);
        },
    });
    // Ölçülen alanın adresi; merkez 5 metreden az oynadıysa yeniden sorulmaz.
    const locateArea = center => {
        const deliver = job => { if (job.value && job.delivered !== job.center) { job.delivered = job.center; areaTools.setAddress(job.value, job.center); } };
        if (areaAddress && map.distance(areaAddress.at, [center[1], center[0]]) < 5) { areaAddress.center = center; deliver(areaAddress); return; }
        areaController?.abort();
        const { signal } = areaController = new AbortController();
        const job = areaAddress = { at: [center[1], center[0]], center, value: null };
        setTimeout(async () => {
            if (signal.aborted) return;
            try {
                const reply = await geocode('reverse', { lat: center[1], lon: center[0], zoom: 18 }, signal);
                if (job === areaAddress) { job.value = parseAddress(reply); deliver(job); }
            } catch { if (job === areaAddress) areaAddress = null; /* Adres ölçüm için zorunlu değil. */ }
        }, 900);
    };
    const cleanupMeasurement = () => {
        measurement?.destroy();
        measurementObserver.disconnect();
        map.off('unload', cleanupMeasurement);
        window.removeEventListener('pagehide', onPageHide);
    };
    const onPageHide = event => event.persisted ? measurement?.close() : cleanupMeasurement();
    const measurementObserver = new MutationObserver(() => {
        if (!root.isConnected) root.zydExplorer ? root.zydExplorer.destroy() : cleanupMeasurement();
    });
    measurementObserver.observe(document.documentElement, { childList: true, subtree: true });
    map.on('unload', cleanupMeasurement);
    window.addEventListener('pagehide', onPageHide);
    const basemaps = {
        normal: L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxNativeZoom: 19, maxZoom: 21, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
        }),
        satellite: L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
            // Osmaniye ve çevresinde Esri görüntüsü 18. düzeyde biter; 19'da gri "Map data not yet available" karosu gelir.
            maxNativeZoom: 18, maxZoom: 21, attribution: 'Tiles &copy; Esri',
        }),
    };
    let basemap = basemaps.normal.addTo(map);
    const groups = { ilan: L.layerGroup().addTo(map), proje: L.layerGroup().addTo(map) };
    const addressLabels = L.layerGroup().addTo(map);
    let doorChoices = [];
    let choicesInParcel = false;
    let selected = null;
    let selectedMarker = null;
    let boundary = null;
    let generation = 0;
    let controller = null;
    let geolocationGeneration = 0;
    let lastGeocode = 0;
    let geocodeQueue = Promise.resolve();
    const panel = find('[data-panel]');
    const addressForm = find('[data-address-form]');
    const parcelForm = find('[data-parcel-form]');
    const controls = node => node.elements || Object.fromEntries([...node.querySelectorAll('[name]')].map(input => [input.name, input]));
    const addressInputs = controls(addressForm);
    const parcelInputs = controls(parcelForm);
    for (const group of [addressForm, parcelForm]) {
        if (group.tagName === 'FORM') continue;
        const submit = () => {
            const inputs = [...group.querySelectorAll('input,select')];
            if (inputs.some(input => input.hasAttribute('data-search-required') && !input.value.trim())) {
                status('Lütfen arama alanlarını doldurun.');
                return;
            }
            if (inputs.every(input => input.reportValidity())) group.dispatchEvent(new Event('submit', { cancelable: true }));
        };
        group.querySelector('[data-search-submit]').addEventListener('click', submit);
        group.addEventListener('keydown', event => { if (event.key === 'Enter' && event.target.matches('input')) { event.preventDefault(); event.stopPropagation(); submit(); } });
    }
    const results = find('[data-results]');
    const locationDetails = find('[data-location-details]');
    const recordDetails = find('[data-record-details]');

    const pin = (kind, label) => L.divIcon({
        className: `project-explorer__pin project-explorer__pin--${kind}`,
        html: label, iconSize: [30, 30], iconAnchor: [15, 15],
    });
    const validPoint = (lat, lon) => Number.isFinite(lat) && Number.isFinite(lon) && Math.abs(lat) <= 90 && Math.abs(lon) <= 180;
    const resize = () => requestAnimationFrame(() => map.invalidateSize());
    const resizeObserver = new ResizeObserver(resize);
    resizeObserver.observe(find('.project-explorer__map'));
    const setPanel = name => {
        panel.hidden = !name;
        addressForm.hidden = name !== 'address';
        parcelForm.hidden = name !== 'parcel';
        results.hidden = name !== 'results';
        locationDetails.hidden = name !== 'location';
        recordDetails.hidden = name !== 'record';
        for (const [part, selector] of [['area', '[data-area-details]'], ['file', '[data-file-panel]']]) {
            const node = find(selector); if (node) node.hidden = name !== part;
        }
        if (name) parcelTools?.close();
        for (const mode of ['address', 'parcel']) {
            find(`[data-action="${mode}"]`)?.setAttribute('aria-expanded', String(name === mode));
        }
        resize();
    };
    const beginRequest = () => {
        generation += 1;
        geolocationGeneration += 1;
        controller?.abort();
        controller = new AbortController();
        return { id: generation, signal: controller.signal };
    };
    const json = async (url, options = {}) => {
        const response = await fetch(url, { ...options, signal: options.signal || AbortSignal.timeout(15000), headers: { Accept: 'application/json', ...options.headers } });
        const body = await response.json().catch(() => null);
        if (!response.ok) {
            if (response.status === 401 || response.status === 419) throw new Error('Aktarmak için hesabınıza giriş yapın ve tekrar deneyin.');
            if (response.status === 403) throw new Error('Hesabınızın bu formu açma yetkisi bulunmuyor.');
            if (response.status === 429) throw new Error('Çok sık sorgu yapıldı. Biraz bekleyip tekrar deneyin.');
            throw new Error(body?.message || 'Servise ulaşılamıyor. Tekrar deneyin.');
        }
        if (!body) throw new Error('Servisten geçerli yanıt alınamadı.');
        return body;
    };
    const geocode = (path, params, signal) => {
        const request = geocodeQueue.catch(() => {}).then(async () => {
            const delay = Math.max(0, 1100 - (Date.now() - lastGeocode));
            if (delay) await new Promise(resolve => setTimeout(resolve, delay));
            signal.throwIfAborted();
            lastGeocode = Date.now();
            return json(`https://nominatim.openstreetmap.org/${path}?${new URLSearchParams({ format: 'jsonv2', addressdetails: '1', 'accept-language': 'tr', ...params })}`, { signal: AbortSignal.any([signal, AbortSignal.timeout(12000)]) });
        });
        geocodeQueue = request;
        return request;
    };
    const renderLocation = () => {
        if (!selected) return;
        const fields = { ...selected, coordinates: `${selected.latitude.toFixed(6)}, ${selected.longitude.toFixed(6)}` };
        root.querySelectorAll('[data-field]').forEach(node => {
            node.textContent = fields[node.dataset.field] ?? '';
            if (node.dataset.field === 'door' && !fields.door && choicesInParcel && doorChoices.length > 1) {
                node.textContent = `${doorChoices.length} kapı kaydı var. Aşağıdan seçin.`;
            }
            node.parentElement.hidden = !node.textContent.trim(); // Yalnızca var olan bilgi gösterilir.
        });
        const coordinates = encodeURIComponent(`${selected.latitude},${selected.longitude}`);
        find('[data-google]').href = `https://www.google.com/maps/search/?api=1&query=${coordinates}`;
        find('[data-directions]').href = `https://www.google.com/maps/dir/?api=1&destination=${coordinates}&dir_action=navigate`;
    };
    const createShareCard = async () => {
        const rows = [...locationDetails.querySelectorAll('[data-field]')].filter(node => node.textContent.trim()).map(node => ({
            label: node.parentElement.querySelector('dt')?.textContent.trim() || node.dataset.field,
            value: node.textContent.trim(),
        }));
        const canvas = document.createElement('canvas');
        const context = canvas.getContext('2d');
        if (!context) throw new Error('Konum kartı görseli bu tarayıcıda hazırlanamadı.');
        const wrap = (text, width) => {
            const lines = [];
            let line = '';
            for (const word of text.split(/\s+/)) {
                const candidate = line ? `${line} ${word}` : word;
                if (line && context.measureText(candidate).width > width) {
                    lines.push(line);
                    line = word;
                } else line = candidate;
            }
            if (line) lines.push(line);
            return lines;
        };
        context.font = '32px Inter, Arial, sans-serif';
        const layout = rows.map(row => {
            const lines = wrap(row.value, 674);
            return { ...row, lines, height: Math.max(94, lines.length * 42 + 38) };
        });
        const note = find('[data-address-source]').textContent.trim();
        context.font = '22px Inter, Arial, sans-serif';
        const notes = wrap(note, 984);
        canvas.width = 1080;
        canvas.height = 170 + layout.reduce((height, row) => height + row.height, 0) + 100 + notes.length * 32;
        context.fillStyle = '#fff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.fillStyle = '#172f65';
        context.fillRect(0, 0, canvas.width, 154);
        context.fillStyle = '#fff';
        context.font = '700 30px Inter, Arial, sans-serif';
        context.fillText('ZYDEMLAK', 48, 55);
        context.font = '700 44px Inter, Arial, sans-serif';
        context.fillText('Seçilen Konum', 48, 113);
        let y = 170;
        for (const row of layout) {
            context.fillStyle = '#172f65';
            context.font = '700 28px Inter, Arial, sans-serif';
            context.fillText(row.label, 48, y + 51);
            context.fillStyle = '#172f45';
            context.font = '32px Inter, Arial, sans-serif';
            row.lines.forEach((line, index) => context.fillText(line, 358, y + 51 + index * 42));
            context.fillStyle = '#d7e0ed';
            context.fillRect(48, y + row.height - 1, 984, 1);
            y += row.height;
        }
        context.fillStyle = '#f1f5fb';
        context.fillRect(0, y + 16, 1080, canvas.height - y - 16);
        context.fillStyle = '#52657a';
        context.font = '22px Inter, Arial, sans-serif';
        notes.forEach((line, index) => context.fillText(line, 48, y + 55 + index * 32));
        context.fillText('Konum bağlantısı paylaşım metnindedir.', 48, canvas.height - 25);
        const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
        if (!blob) throw new Error('Konum kartı görseli hazırlanamadı. Tekrar deneyin.');
        return { blob, text: rows.map(row => `${row.label}\n${row.value}`).join('\n\n') };
    };
    const parseAddress = result => {
        const address = result?.address || {};
        // Nominatim Türkiye'de mahalleyi bazen city_district alanında verir.
        const quarter = /mahalle|köy/i.test(address.city_district || '') ? address.city_district : null;
        return {
            address: result?.display_name || null,
            city: address.province || address.state || address.city || null,
            district: address.town || address.county || (quarter ? null : address.city_district) || address.city || null,
            neighborhood: quarter || address.neighbourhood || address.quarter || address.suburb || address.village || null,
            street: address.road || address.pedestrian || address.residential || address.footway || null, door: address.house_number || null,
        };
    };
    const useAddress = result => { Object.assign(selected, parseAddress(result)); };
    const pointInRing = (ring, lat, lon) => {
        let inside = false;
        for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
            const a = ring[i], b = ring[j];
            if ((a[1] > lat) !== (b[1] > lat) && lon < (b[0] - a[0]) * (lat - a[1]) / (b[1] - a[1]) + a[0]) inside = !inside;
        }
        return inside;
    };
    const inParcel = (geometry, lat, lon) => {
        const polygons = geometry?.type === 'Polygon' ? [geometry.coordinates] : geometry?.type === 'MultiPolygon' ? geometry.coordinates : [];
        return polygons.some(polygon => polygon.length && pointInRing(polygon[0], lat, lon)
            && !polygon.slice(1).some(hole => pointInRing(hole, lat, lon)));
    };
    const applyDoor = door => {
        selected.street = door.street;
        selected.door = door.door;
        selected.address = [door.street, `No ${door.door}`, selected.neighborhood, selected.district, selected.city].filter(Boolean).join(', ');
        find('[data-address-source]').textContent = 'Sokak ve kapı numarası TKGM MAKS numarataj kaydından alındı.';
        renderLocation();
    };
    const showOfficialAddresses = (reply, geometry) => {
        if (!reply) return;
        addressLabels.clearLayers();
        const candidates = reply.candidates || [];
        for (const street of reply.streets || []) {
            const label = document.createElement('span');
            label.textContent = street.name;
            L.marker([street.latitude, street.longitude], { interactive: false, keyboard: false,
                icon: L.divIcon({ className: 'project-explorer__street-label', html: label, iconSize: [0, 0] }) }).addTo(addressLabels);
        }
        for (const door of candidates) {
            const label = document.createElement('span');
            label.textContent = door.door;
            L.marker([door.latitude, door.longitude], { title: `${door.street} No ${door.door}`, alt: `${door.street} No ${door.door}`,
                icon: L.divIcon({ className: 'project-explorer__door-label', html: label, iconSize: [0, 0] }) }).addTo(addressLabels)
                .on('click', () => selectPoint(door.latitude, door.longitude));
        }
        const exact = candidates.filter(door => door.distance <= 3);
        const matching = candidates.filter(door => inParcel(geometry, door.latitude, door.longitude));
        choicesInParcel = matching.length > 0;
        const applicable = exact.length ? exact : matching;
        const unique = new Map();
        for (const door of applicable.length ? applicable : candidates) {
            const key = `${door.street}\n${door.door}`;
            if (!unique.has(key)) unique.set(key, door);
        }
        doorChoices = [...unique.values()];
        const choice = find('[data-door-choice]');
        choice.replaceChildren(new Option('Sokak ve kapı kaydı seçin', ''));
        doorChoices.forEach((door, index) => choice.add(new Option(`${door.street} · No ${door.door}`, String(index))));
        find('[data-door-choice-label]').hidden = doorChoices.length === 0 || (applicable.length > 0 && doorChoices.length === 1);
        find('[data-door-choice-label]').firstChild.textContent = choicesInParcel || exact.length ? 'Konumdaki kapı kaydını seçin' : 'Yakındaki kapı kaydını haritada açın';
        if (applicable.length && doorChoices.length === 1) {
            applyDoor(doorChoices[0]);
        } else {
            const streets = [...new Set(applicable.map(door => door.street))];
            if (streets.length === 1) selected.street = streets[0];
            else if (!selected.street && reply.street) selected.street = reply.street;
            find('[data-address-source]').textContent = applicable.length
                ? 'Bu konumda birden fazla numarataj kaydı var. Kapı kaydını seçin.'
                : candidates.length ? 'Yakındaki gerçek kapı numaraları haritada gösteriliyor. Adresi açmak için numaraya dokunun.'
                    : 'TKGM bu konum çevresinde kayıtlı kapı numarası döndürmedi.';
        }
        renderLocation();
    };
    find('[data-door-choice]').addEventListener('change', event => {
        if (event.target.value === '') return;
        const door = doorChoices[Number(event.target.value)];
        if (!door || !selected) return;
        if (choicesInParcel || door.distance <= 3) applyDoor(door);
        else selectPoint(door.latitude, door.longitude);
    });
    const useParcel = result => {
        if (!result?.found || !result.parcel) return;
        const perimeter = parcelPerimeter(result.geometry, L);
        selected.perimeter = perimeter === null ? null : `${formatMeasurement(perimeter)} m`;
        const parcel = result.parcel;
        for (const [field, value] of Object.entries({ city: parcel.province, district: parcel.district, neighborhood: parcel.neighborhood,
            block: parcel.block, parcel: parcel.parcel, area: parcel.area, quality: parcel.quality })) {
            if (value !== null && value !== undefined && value !== '') selected[field] = value;
        }
        if (result.geometry) {
            parcelTools?.setParcel(result.geometry, selected);
            try {
                boundary?.remove();
                boundary = L.geoJSON(result.geometry, { interactive: false, style: { color: '#db8b19', weight: 3, fillOpacity: 0.15 } });
                if (find('[data-boundary]')?.checked) boundary.addTo(map);
            } catch { status('Parsel sınırı görüntülenemedi. Konum bilgilerini kullanabilirsiniz.'); }
        }
    };
    const selectPoint = async (lat, lon, address = null, parcel = null) => {
        if (!validPoint(lat, lon)) return;
        const request = beginRequest();
        if (parcelUrl) parcelTools?.reset(); // Otomatik sorgu kapalıyken çizilen alan korunur.
        selected = { latitude: lat, longitude: lon };
        options.onPick?.(lat, lon);
        doorChoices = [];
        choicesInParcel = false;
        addressLabels.clearLayers();
        find('[data-door-choice-label]').hidden = true;
        find('[data-share-fallback]').hidden = true;
        find('[data-address-source]').textContent = '';
        selectedMarker?.remove();
        boundary?.remove();
        boundary = null;
        selectedMarker = L.marker([lat, lon], { icon: pin('selected', '●'), title: 'Seçilen konum', alt: 'Seçilen konum' }).addTo(map);
        selectedMarker.on('click', () => { setPanel('location'); renderLocation(); });
        map.setView([lat, lon], Math.max(18, map.getZoom()));
        find('[data-action="selected"]').hidden = false;
        setPanel('location');
        if (address) useAddress(address);
        if (parcel) useParcel(parcel);
        renderLocation();
        status('Konum bilgileri sorgulanıyor…');
        const addressRequest = (address ? Promise.resolve(address) : geocode('reverse', { lat, lon }, request.signal)).then(reply => {
            if (request.id === generation) { useAddress(reply); renderLocation(); }
            return reply;
        });
        if (!parcelUrl) {
            try { await addressRequest; }
            catch {
                if (request.id === generation) status('Konum seçildi. Adres servisine şu anda ulaşılamıyor.');
                return;
            }
            if (request.id !== generation) return;
            find('[data-address-source]').textContent = `Adres kaynağı: OpenStreetMap.${selected.door ? '' : ' Bu noktada kayıtlı kapı numarası yok.'}`;
            status('Seçilen konum bilgileri hazır.');
            return;
        }
        const parcelRequest = parcel ? Promise.resolve(parcel) : json(`${parcelUrl}?${new URLSearchParams({ lat: lat.toFixed(7), lon: lon.toFixed(7) })}`, { signal: AbortSignal.any([request.signal, AbortSignal.timeout(12000)]) });
        const progressiveParcel = parcelRequest.then(reply => {
            if (request.id === generation) { useParcel(reply); renderLocation(); }
            return reply;
        });
        const officialRequest = json(`${addressUrl}?${new URLSearchParams({ lat: lat.toFixed(7), lon: lon.toFixed(7) })}`, {
            signal: AbortSignal.any([request.signal, AbortSignal.timeout(45000)]),
        });
        const replies = await Promise.allSettled([addressRequest, progressiveParcel, officialRequest]);
        if (request.id !== generation) return;
        if (replies[0].status === 'fulfilled') useAddress(replies[0].value);
        if (replies[1].status === 'fulfilled') useParcel(replies[1].value);
        if (replies[2].status === 'fulfilled') showOfficialAddresses(replies[2].value, replies[1].status === 'fulfilled' ? replies[1].value.geometry : null);
        else find('[data-address-source]').textContent = 'TKGM sokak ve kapı servisine ulaşılamadı. Yeniden konum seçerek tekrar deneyin.';
        renderLocation();
        const messages = [];
        if (replies[0].status === 'rejected') messages.push('Adres servisine ulaşılamadı.');
        if (replies[1].status === 'rejected') messages.push(replies[1].reason.message || 'Kadastro servisine ulaşılamadı.');
        else if (!replies[1].value.found) messages.push(replies[1].value.message || 'Bu noktada parsel bulunamadı.');
        if (replies[2].status === 'rejected') messages.push('Sokak ve kapı numarası sorgusu tamamlanamadı.');
        if (replies[2].status === 'fulfilled' && replies[2].value.partial) messages.push('Bazı numarataj kayıtlarına ulaşılamadı. Tekrar deneyebilirsiniz.');
        status(messages.join(' ') || 'Seçilen konum bilgileri hazır.');
    };
    const showRecord = record => {
        beginRequest();
        recordDetails.replaceChildren();
        const title = document.createElement('h3');
        title.textContent = record.title;
        const locationText = document.createElement('p');
        locationText.textContent = record.location;
        recordDetails.append(title, locationText);
        const coordinates = encodeURIComponent(`${Number(record.latitude)},${Number(record.longitude)}`);
        const actions = document.createElement('div');
        actions.className = 'project-explorer__map-actions';
        for (const [label, href] of [
            ["Google Maps'te aç", `https://www.google.com/maps/search/?api=1&query=${coordinates}`],
            ['Yol tarifi al', `https://www.google.com/maps/dir/?api=1&destination=${coordinates}&dir_action=navigate`],
        ]) {
            const link = document.createElement('a');
            link.textContent = label;
            link.href = href;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            actions.append(link);
        }
        recordDetails.append(actions);
        const safeUrl = value => {
            try { const url = new URL(value, window.location.origin); return ['http:', 'https:'].includes(url.protocol) ? url.href : null; }
            catch { return null; }
        };
        for (const photo of record.photos || []) {
            const source = safeUrl(photo);
            if (!source) continue;
            const img = document.createElement('img');
            img.src = source; img.alt = record.title; img.loading = 'lazy';
            recordDetails.append(img);
        }
        for (const video of record.videos || []) {
            const source = safeUrl(video);
            if (!source) continue;
            const element = document.createElement('video');
            element.src = source; element.controls = true; element.preload = 'none';
            recordDetails.append(element);
        }
        if (/^[\w-]{11}$/.test(record.youtube_id || '')) {
            const iframe = document.createElement('iframe');
            iframe.src = `https://www.youtube-nocookie.com/embed/${record.youtube_id}`;
            iframe.title = record.title; iframe.loading = 'lazy'; iframe.allowFullscreen = true;
            recordDetails.append(iframe);
        }
        const url = safeUrl(record.url);
        if (url) {
            const link = document.createElement('a');
            link.href = url; link.textContent = record.kind === 'ilan' ? 'İlanı aç' : 'Projeyi aç';
            recordDetails.append(link);
        }
        setPanel('record');
        status(record.kind === 'ilan' ? 'İlan seçildi.' : 'Proje seçildi.');
    };
    const bounds = [];
    for (const record of records) {
        const lat = Number(record.latitude), lon = Number(record.longitude);
        if (!validPoint(lat, lon) || !groups[record.kind]) continue;
        L.marker([lat, lon], { icon: pin(record.kind, record.kind === 'ilan' ? 'İ' : 'P'), title: record.title, alt: record.title })
            .addTo(groups[record.kind]).on('click', () => showRecord(record));
        bounds.push([lat, lon]);
    }
    if (bounds.length) map.fitBounds(bounds, { padding: [30, 30], maxZoom: 14 });
    const updateCount = () => {
        const count = Object.values(groups).filter(group => map.hasLayer(group)).reduce((total, group) => total + group.getLayers().length, 0);
        find('[data-count]').textContent = `${count} kayıt haritada`;
    };
    updateCount();
    status('Konum seçmek için haritaya dokunun veya arama yapın.');
    map.on('click', event => {
        if (areaTools?.click(event.latlng)) return;
        if (parcelTools?.pick(event.latlng)) return;
        if (measurement?.pick(event.latlng)) return;
        selectPoint(event.latlng.lat, event.latlng.lng);
    });
    root.querySelectorAll('[data-layer]').forEach(input => input.addEventListener('change', () => {
        const group = groups[input.dataset.layer];
        if (input.checked) group.addTo(map); else group.remove();
        updateCount();
    }));
    root.querySelectorAll('[data-basemap]').forEach(button => button.addEventListener('click', () => {
        basemap.remove();
        basemap = basemaps[button.dataset.basemap].addTo(map);
        root.querySelectorAll('[data-basemap]').forEach(item => item.setAttribute('aria-pressed', String(item === button)));
    }));
    find('[data-boundary]')?.addEventListener('change', event => {
        if (boundary) { if (event.target.checked) boundary.addTo(map); else boundary.remove(); }
        else if (event.target.checked) status('Seçilen noktada gerçek parsel geometrisi bulunduğunda sınır gösterilir.');
    });
    addressForm.addEventListener('submit', async event => {
        event.preventDefault();
        const request = beginRequest();
        const query = addressInputs.q.value.trim();
        if (!query) return;
        results.replaceChildren();
        status('Adres aranıyor…');
        try {
            const matches = await geocode('search', { q: query, countrycodes: 'tr', limit: 8 }, request.signal);
            if (request.id !== generation) return;
            if (!matches.length) { status('Adres bulunamadı. İl, ilçe veya mahalle ekleyerek tekrar deneyin.'); return; }
            for (const match of matches) {
                const button = document.createElement('button');
                button.type = 'button'; button.textContent = match.display_name;
                button.addEventListener('click', () => selectPoint(Number(match.lat), Number(match.lon), match));
                results.append(button);
            }
            setPanel('results');
            status(`${matches.length} adres bulundu. Haritada açmak için bir sonuç seçin.`);
        } catch (error) { if (request.id === generation) status(error.message || 'Adres araması başarısız oldu.'); }
    });
    let regionsController = null;
    const resetSelect = (name, text) => {
        const select = parcelInputs[name];
        select.replaceChildren(new Option(text, '')); select.disabled = true;
    };
    const loadRegions = async (level, parent = '') => {
        regionsController?.abort();
        regionsController = new AbortController();
        const signal = regionsController.signal;
        const select = parcelInputs[level];
        resetSelect(level, 'Yükleniyor…');
        try {
            const reply = await json(`${root.dataset.regionsUrl}?${new URLSearchParams({ level, parent })}`, { signal: AbortSignal.any([signal, AbortSignal.timeout(15000)]) });
            if (signal.aborted) return;
            select.replaceChildren(new Option('Seçin', ''));
            reply.regions.forEach(region => select.add(new Option(region.name, region.id)));
            select.disabled = false;
        } catch (error) {
            if (!signal.aborted) { resetSelect(level, 'Yüklenemedi'); status(error.message); }
        }
    };
    parcelInputs.province.addEventListener('change', event => {
        regionsController?.abort();
        resetSelect('district', 'Önce il seçin'); resetSelect('neighborhood', 'Önce ilçe seçin');
        if (event.target.value) loadRegions('district', event.target.value);
    });
    parcelInputs.district.addEventListener('change', event => {
        regionsController?.abort(); resetSelect('neighborhood', 'Önce ilçe seçin');
        if (event.target.value) loadRegions('neighborhood', event.target.value);
    });
    parcelForm.addEventListener('submit', async event => {
        event.preventDefault();
        const request = beginRequest();
        if (!parcelUrl) {
            const name = level => parcelInputs[level].selectedOptions[0]?.textContent || '';
            const province = name('province'), district = name('district'), neighborhood = name('neighborhood');
            status('Mahalle aranıyor…');
            try {
                let match = null;
                for (const q of [[neighborhood, district === 'Merkez' ? '' : district, province], [`${neighborhood} Mahallesi`, district, province]]) {
                    const matches = await geocode('search', { q: q.filter(Boolean).join(', '), countrycodes: 'tr', limit: 5 }, request.signal);
                    if (request.id !== generation) return;
                    match = matches.find(item => Object.values(item.address || {}).includes(province) && (item.category === 'boundary' || item.category === 'place')) || null;
                    if (match) break;
                }
                if (!match) { status('Mahalle haritada bulunamadı. Adres sekmesinden arayabilirsiniz.'); return; }
                const [south, north, west, east] = (match.boundingbox || []).map(Number);
                if ([south, north, west, east].every(Number.isFinite) && match.category === 'boundary') map.fitBounds([[south, west], [north, east]]);
                else map.setView([Number(match.lat), Number(match.lon)], 15);
                status(`${neighborhood}, ${district}, ${province} açıldı. Yer seçmek için haritaya dokunun.`);
            } catch (error) { if (request.id === generation) status(error.message || 'Mahalle araması tamamlanamadı.'); }
            return;
        }
        const params = new URLSearchParams({ neighborhood_id: parcelInputs.neighborhood.value,
            block: parcelInputs.block.value, parcel: parcelInputs.parcel.value });
        status('Parsel aranıyor…');
        try {
            const parcel = await json(`${parcelUrl}?${params}`, { signal: AbortSignal.any([request.signal, AbortSignal.timeout(12000)]) });
            if (request.id !== generation) return;
            if (!parcel.found) { status(parcel.message || 'Parsel bulunamadı.'); return; }
            if (!parcel.geometry) { status('Parsel bilgisi bulundu ancak servis konum geometrisi vermedi. Haritada konumlandırılamadı.'); return; }
            const outline = L.geoJSON(parcel.geometry);
            const parcelBounds = outline.getBounds();
            if (!parcelBounds.isValid()) throw new Error('Parselin konum geometrisi okunamadı.');
            const center = parcelBounds.getCenter();
            await selectPoint(center.lat, center.lng, null, parcel);
            if (selected && selected.latitude === center.lat && selected.longitude === center.lng) map.fitBounds(parcelBounds, { padding: [30, 30], maxZoom: 19 });
        } catch (error) { if (request.id === generation) status(error.message); }
    });
    root.addEventListener('click', async event => {
        const button = event.target.closest('button');
        if (!button) return;
        const action = button.dataset.action;
        if (action === 'close') { beginRequest(); setPanel(null); }
        if (['address', 'parcel', 'location', 'selected'].includes(action)) areaTools?.stop();
        if (action === 'address') { beginRequest(); setPanel('address'); addressInputs.q.focus(); }
        if (action === 'parcel') {
            beginRequest(); setPanel('parcel');
            if (parcelInputs.province.options.length < 2) loadRegions('province');
        }
        if (action === 'selected' && selected) { setPanel('location'); renderLocation(); }
        if (action === 'expand') {
            const expanded = root.classList.toggle('project-explorer--expanded');
            button.setAttribute('aria-pressed', String(expanded)); button.textContent = expanded ? 'Küçült' : 'Tam ekran'; resize();
        }
        if (action === 'location') {
            if (!navigator.geolocation) { status('Tarayıcınız konum özelliğini desteklemiyor. Haritadan seçim yapabilirsiniz.'); return; }
            beginRequest();
            const id = ++geolocationGeneration;
            status('Konumunuz alınıyor…');
            navigator.geolocation.getCurrentPosition(position => {
                if (id === geolocationGeneration) selectPoint(position.coords.latitude, position.coords.longitude);
            }, () => { if (id === geolocationGeneration) status('Konum alınamadı. İzni kontrol edin veya haritadan seçim yapın.'); }, { enableHighAccuracy: true, timeout: 15000 });
        }
        if (action === 'voice') {
            const Speech = window.SpeechRecognition || window.webkitSpeechRecognition;
            if (!Speech) { status('Sesli arama bu tarayıcıda desteklenmiyor. Adresi yazarak arayabilirsiniz.'); return; }
            const recognition = new Speech();
            recognition.lang = 'tr-TR'; recognition.interimResults = false;
            let heard = false;
            recognition.onresult = reply => { heard = true; addressInputs.q.value = reply.results[0][0].transcript; status('Adres yazıldı. Aramak için Ara düğmesine basın.'); };
            recognition.onerror = () => { heard = true; status('Ses alınamadı veya mikrofon izni verilmedi. Adresi yazarak arayabilirsiniz.'); };
            recognition.onend = () => { button.disabled = false; if (!heard) status('Ses algılanmadı. Tekrar deneyin veya adresi yazın.'); };
            try { recognition.start(); button.disabled = true; status('Dinleniyor…'); }
            catch { button.disabled = false; status('Mikrofon başlatılamadı. Adresi yazarak arayabilirsiniz.'); }
        }
        if (action === 'share-location' && selected) {
            button.disabled = true;
            const location = selected;
            const url = `https://www.google.com/maps?q=${encodeURIComponent(`${location.latitude},${location.longitude}`)}`;
            try {
                const card = await createShareCard();
                const file = new File([card.blob], 'zydemlak-secilen-konum.png', { type: 'image/png' });
                const text = `${card.text}\n\n${url}`;
                if (navigator.share && navigator.canShare?.({ files: [file] })) {
                    try {
                        await navigator.share({ title: 'Seçilen konum kartı', text, files: [file] });
                        if (selected === location) status('Konum kartı tüm bilgileriyle paylaşıldı.');
                        return;
                    } catch (error) {
                        if (error.name === 'AbortError') {
                            if (selected === location) status('Paylaşım iptal edildi.');
                            return;
                        }
                    }
                }
                const download = document.createElement('a');
                const imageUrl = URL.createObjectURL(card.blob);
                download.href = imageUrl;
                download.download = file.name;
                document.body.append(download);
                download.click();
                download.remove();
                setTimeout(() => URL.revokeObjectURL(imageUrl), 30000);
                try {
                    await navigator.clipboard.writeText(text);
                    if (selected === location) status('Konum kartı PNG olarak indirildi. Kartın tüm bilgileri ve konum bağlantısı kopyalandı.');
                } catch {
                    if (selected === location) {
                        const input = find('[data-share-content]');
                        input.value = text;
                        find('[data-share-fallback]').hidden = false;
                        input.focus();
                        input.select();
                        status('Konum kartı PNG olarak indirildi. Tüm kart bilgilerini aşağıdan kopyalayabilirsiniz.');
                    }
                }
            } catch (error) { if (selected === location) status(error.message || 'Konum kartı paylaşılamadı.'); }
            finally { button.disabled = false; }
        }
    });
    // Katmanlar menüsü: dışarı tıklanınca, Esc ile veya bir seçim yapılınca kapanır.
    const layersMenu = find('[data-layers-menu]');
    const closeLayersOnOutside = event => { if (layersMenu?.open && !layersMenu.contains(event.target)) layersMenu.open = false; };
    document.addEventListener('pointerdown', closeLayersOnOutside);
    layersMenu?.querySelectorAll('[data-basemap]').forEach(button => button.addEventListener('click', () => { layersMenu.open = false; }));
    root.addEventListener('keydown', event => { if (event.key === 'Escape' && layersMenu?.open) { layersMenu.open = false; layersMenu.querySelector('summary')?.focus(); event.stopImmediatePropagation(); } });
    root.addEventListener('keydown', event => { if (event.key === 'Escape') {
        if (areaTools?.isActive()) { areaTools.stop(); return; }
        beginRequest(); setPanel(null);
        if (options.onPick && root.classList.contains('project-explorer--expanded')) {
            root.classList.remove('project-explorer--expanded');
            const button = find('[data-action="expand"]');
            button.setAttribute('aria-pressed', 'false'); button.textContent = 'Tam ekran'; resize();
        }
    } });
    let destroyed = false;
    const setLocation = (lat, lon) => {
        const present = value => value !== null && value !== undefined && value !== '';
        if (!present(lat) || !present(lon) || !validPoint(Number(lat), Number(lon))) {
            beginRequest(); addressLabels.clearLayers();
            selectedMarker?.remove(); selectedMarker = null;
            selected = null; boundary?.remove(); boundary = null;
            find('[data-action="selected"]').hidden = true;
            setPanel(null);
            status('Konum seçmek için haritaya dokunun veya arama yapın.');
            return;
        }
        lat = Number(lat); lon = Number(lon);
        if (selectedMarker && Math.abs(selectedMarker.getLatLng().lat - lat) < 1e-7 && Math.abs(selectedMarker.getLatLng().lng - lon) < 1e-7) return;
        selectedMarker?.remove();
        beginRequest(); boundary?.remove(); boundary = null;
        selected = { latitude: lat, longitude: lon };
        doorChoices = []; choicesInParcel = false; addressLabels.clearLayers();
        find('[data-door-choice-label]').hidden = true;
        find('[data-address-source]').textContent = '';
        find('[data-action="selected"]').hidden = false;
        renderLocation();
        selectedMarker = L.marker([lat, lon], { icon: pin('selected', '●'), title: 'Seçilen konum', alt: 'Seçilen konum' }).addTo(map);
        selectedMarker.on('click', () => { setPanel('location'); renderLocation(); });
        map.setView([lat, lon], 16);
    };
    const destroy = () => {
        if (destroyed) return;
        destroyed = true;
        beginRequest(); regionsController?.abort();
        resizeObserver.disconnect();
        areaController?.abort(); areaTools?.destroy();
        parcelTools?.destroy();
        document.removeEventListener('pointerdown', closeLayersOnOutside);
        map.remove();
        delete root.zydExplorer;
    };
    find('[data-measure-toggle]').addEventListener('click', () => areaTools?.stop());
    if (areaTools?.openShared()) requestAnimationFrame(() => root.scrollIntoView({ block: 'start' }));
    root.zydExplorer = { setLocation, destroy, invalidateSize: resize };
    if (options.initial) setLocation(options.initial.latitude, options.initial.longitude);
    return root.zydExplorer;
    };
    const root = document.getElementById('projects-map-explorer');
    if (root) window.ZydProjectsExplorer(root);
})();
