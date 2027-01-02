/* Sınır dosyası okuyucu: KML, KMZ, GeoJSON, DXF. Dosya yalnızca tarayıcıda okunur, sunucuya gönderilmez. */
(() => {
    'use strict';
    const MAX_FILE = 5 * 1024 * 1024, MAX_TEXT = 15 * 1024 * 1024, MAX_POINTS = 500, MAX_AREAS = 200;
    const DEG = 180 / Math.PI;
    // TUREF / ITRF96 3° dilimleri (EPSG:5253-5259) ve WGS84 UTM 35-38. ED50 bilerek yoktur: datum farkı 100 m'yi aşar.
    const SYSTEMS = Object.fromEntries([
        ...[27, 30, 33, 36, 39, 42, 45].map((meridian, i) => [String(5253 + i), { label: `ITRF96 / TUREF 3° – DOM ${meridian}`, meridian, scale: 1 }]),
        ...[35, 36, 37, 38].map(zone => [String(32600 + zone), { label: `WGS84 / UTM ${zone}K`, meridian: zone * 6 - 183, scale: 0.9996 }]),
    ]);
    const GEOGRAPHIC = new Set(['4326', '4258', '5252', '4979', 'CRS84']);

    // Gauss-Krüger ters dönüşümü (GRS80 elipsoidi) → [boylam, enlem]
    const inverseTm = (easting, northing, { meridian, scale }) => {
        const a = 6378137, e2 = 0.00669438002290, ep = e2 / (1 - e2);
        const mu = northing / scale / (a * (1 - e2 / 4 - 3 * e2 ** 2 / 64 - 5 * e2 ** 3 / 256));
        const e1 = (1 - Math.sqrt(1 - e2)) / (1 + Math.sqrt(1 - e2));
        const phi = mu + (3 * e1 / 2 - 27 * e1 ** 3 / 32) * Math.sin(2 * mu) + (21 * e1 ** 2 / 16 - 55 * e1 ** 4 / 32) * Math.sin(4 * mu)
            + 151 * e1 ** 3 / 96 * Math.sin(6 * mu) + 1097 * e1 ** 4 / 512 * Math.sin(8 * mu);
        const sin = Math.sin(phi), cos = Math.cos(phi), T = Math.tan(phi) ** 2, C = ep * cos ** 2;
        const N = a / Math.sqrt(1 - e2 * sin ** 2), R = a * (1 - e2) / (1 - e2 * sin ** 2) ** 1.5, D = (easting - 500000) / (N * scale);
        const lat = phi - N * Math.tan(phi) / R * (D ** 2 / 2 - (5 + 3 * T + 10 * C - 4 * C ** 2 - 9 * ep) * D ** 4 / 24
            + (61 + 90 * T + 298 * C + 45 * T ** 2 - 252 * ep - 3 * C ** 2) * D ** 6 / 720);
        const lon = (D - (1 + 2 * T + C) * D ** 3 / 6 + (5 - 2 * C + 28 * T - 3 * C ** 2 + 8 * ep + 24 * T ** 2) * D ** 5 / 120) / cos;
        return [meridian + lon * DEG, lat * DEG];
    };
    const needSystem = () => Object.assign(new Error('Dosyadaki koordinatlar metre cinsinden. Aşağıdan koordinat sistemini (dilim orta meridyeni) seçin.'), { needsSystem: true });
    const converter = code => {
        if (!code || GEOGRAPHIC.has(code)) return point => point;
        if (!SYSTEMS[code]) throw new Error(`Bu koordinat sistemi desteklenmiyor (EPSG:${code}). Dosyayı WGS84 veya ITRF96 olarak kaydedin. ED50 koordinatlar haritada yanlış yere düşer.`);
        return ([x, y]) => inverseTm(x, y, SYSTEMS[code]);
    };

    const normal = key => String(key).toLocaleLowerCase('tr').replace(/ı/g, 'i').replace(/ç/g, 'c').replace(/ş/g, 's').replace(/ğ/g, 'g').replace(/ü/g, 'u').replace(/ö/g, 'o').replace(/[^a-z0-9]/g, '');
    const FIELDS = {
        city: ['il', 'ilad', 'iladi', 'province'], district: ['ilce', 'ilcead', 'ilceadi', 'district'],
        neighborhood: ['mahalle', 'mahallead', 'mahalleadi', 'mahallekoy', 'koy', 'neighborhood'],
        block: ['ada', 'adano'], parcel: ['parsel', 'parselno'],
        deedArea: ['alan', 'tapualani', 'tapualan', 'yuzolcum', 'yuzolcumu', 'tapuyuzolcumu'], quality: ['nitelik', 'nitelig', 'tasinmaznitelik', 'tasinmazniteligi', 'cins'],
    };
    const readInfo = properties => {
        const found = {}, entries = Object.entries(properties || {}).map(([key, value]) => [normal(key), value]);
        for (const [field, names] of Object.entries(FIELDS)) {
            const match = entries.find(([key, value]) => names.includes(key) && ['string', 'number'].includes(typeof value) && String(value).trim());
            if (match) found[field] = String(match[1]).trim().slice(0, 120);
        }
        return found;
    };

    const cleanRing = (ring, convert) => {
        if (!Array.isArray(ring)) throw new Error('Dosyadaki sınır okunamadı.');
        if (ring.length > MAX_POINTS + 1) throw new Error(`Sınır çok ayrıntılı (${ring.length} köşe). En fazla ${MAX_POINTS} köşe açılabilir.`);
        const points = [];
        for (const raw of ring) {
            const x = Number(raw?.[0]), y = Number(raw?.[1]);
            if (!Number.isFinite(x) || !Number.isFinite(y)) throw new Error('Dosyada okunamayan bir koordinat var.');
            const point = convert([x, y]), last = points.at(-1);
            if (!last || Math.hypot(point[0] - last[0], point[1] - last[1]) > 1e-8) points.push(point);
        }
        if (points.length > 1 && Math.hypot(points[0][0] - points.at(-1)[0], points[0][1] - points.at(-1)[1]) <= 1e-8) points.pop();
        if (points.length < 3) throw new Error('Sınır için en az 3 farklı köşe gerekli.');
        if (points.some(([lon, lat]) => lon < 25 || lon > 45.5 || lat < 35 || lat > 43)) throw new Error('Koordinatlar Türkiye dışında görünüyor. Dosyanın koordinat sistemini kontrol edin.');
        return points;
    };
    const metric = rings => rings.some(ring => Array.isArray(ring) && ring.some(p => Math.abs(Number(p?.[0])) > 180 || Math.abs(Number(p?.[1])) > 180));
    // raw: [{ rings, name, properties }] → doğrulanmış alanlar
    const finish = (raw, code, chosen) => {
        if (!raw.length) throw new Error('Dosyada kapalı bir alan (poligon) bulunamadı.');
        if (raw.length > MAX_AREAS) throw new Error(`Dosyada ${raw.length} alan var. En fazla ${MAX_AREAS} alan açılabilir.`);
        let system = code;
        if (metric(raw.flatMap(item => item.rings)) && (!system || GEOGRAPHIC.has(system))) {
            if (!chosen) throw needSystem();
            system = chosen;
        }
        const convert = converter(system), areas = [], errors = [];
        for (const item of raw) {
            try {
                const [points, ...holes] = item.rings.map(ring => cleanRing(ring, convert));
                const geometry = { type: 'Polygon', coordinates: [points, ...holes].map(ring => [...ring, ring[0]]) };
                if (globalThis.turf.kinks(geometry).features.length) throw new Error('Sınır çizgileri birbirini kesiyor.');
                if (!(globalThis.ZydParcelGeometry.area(globalThis.turf.feature(geometry)) >= 1)) throw new Error('Alan 1 m²\'den küçük.');
                areas.push({ points, holes, name: String(item.name || '').trim().slice(0, 80), info: readInfo(item.properties) });
            } catch (error) { errors.push(error); }
        }
        if (!areas.length) throw errors[0];
        return { areas, skipped: errors.length, system: SYSTEMS[system]?.label || 'WGS84 (enlem / boylam)' };
    };

    const geojson = text => {
        let data;
        try { data = JSON.parse(text); } catch { throw new Error('GeoJSON dosyası bozuk veya eksik.'); }
        const name = data?.crs?.properties?.name;
        const code = name ? (/CRS84/i.test(name) ? 'CRS84' : String(name).match(/(\d{4,5})\s*$/)?.[1] || 'bilinmiyor') : null;
        const raw = [];
        const visit = (node, properties = {}, label = '', depth = 0) => {
            if (!node || typeof node !== 'object' || depth > 6) return;
            if (node.type === 'FeatureCollection') (node.features || []).forEach(item => visit(item, {}, '', depth + 1));
            else if (node.type === 'Feature') visit(node.geometry, node.properties || {}, node.properties?.name || node.properties?.Name || '', depth + 1);
            else if (node.type === 'GeometryCollection') (node.geometries || []).forEach(item => visit(item, properties, label, depth + 1));
            else if (node.type === 'Polygon') raw.push({ rings: node.coordinates || [], name: label, properties });
            else if (node.type === 'MultiPolygon') (node.coordinates || []).forEach(rings => raw.push({ rings, name: label, properties }));
            else if (node.type === 'LineString' && closed(node.coordinates)) raw.push({ rings: [node.coordinates], name: label, properties });
        };
        visit(data);
        return { raw: raw.filter(item => Array.isArray(item.rings) && item.rings.length), code };
    };
    const closed = ring => Array.isArray(ring) && ring.length >= 4 && Number(ring[0]?.[0]) === Number(ring.at(-1)?.[0]) && Number(ring[0]?.[1]) === Number(ring.at(-1)?.[1]);

    const kml = text => {
        if (/<!DOCTYPE|<!ENTITY/i.test(text)) throw new Error('Bu KML dosyası güvenlik nedeniyle açılmadı.');
        const doc = new DOMParser().parseFromString(text, 'application/xml');
        if (doc.getElementsByTagName('parsererror').length) throw new Error('KML dosyası bozuk veya eksik.');
        const all = (node, tag) => [...node.getElementsByTagNameNS('*', tag)];
        const ring = node => (all(node, 'coordinates')[0]?.textContent || '').trim().split(/\s+/).filter(Boolean).map(item => item.split(',').slice(0, 2).map(Number));
        const raw = [];
        for (const mark of all(doc, 'Placemark')) {
            const properties = {};
            for (const data of all(mark, 'Data')) properties[data.getAttribute('name')] = all(data, 'value')[0]?.textContent;
            for (const data of all(mark, 'SimpleData')) properties[data.getAttribute('name')] = data.textContent;
            // Açıklaması HTML tablo olan dosyalar: yalnızca metni okunur, HTML sayfaya eklenmez.
            const html = all(mark, 'description')[0]?.textContent || '';
            if (/<t[dr]/i.test(html)) for (const row of new DOMParser().parseFromString(html, 'text/html').querySelectorAll('tr')) {
                const cells = [...row.querySelectorAll('td,th')].map(cell => cell.textContent.trim());
                if (cells.length === 2 && cells[0]) properties[cells[0]] ??= cells[1];
            }
            const name = [...mark.children].find(node => node.localName === 'name')?.textContent || '';
            const polygons = all(mark, 'Polygon');
            for (const polygon of polygons) {
                const outer = all(polygon, 'outerBoundaryIs')[0];
                if (outer) raw.push({ rings: [ring(outer), ...all(polygon, 'innerBoundaryIs').map(ring)], name, properties });
            }
            if (!polygons.length) for (const line of [...all(mark, 'LineString'), ...all(mark, 'LinearRing')]) {
                const points = ring(line);
                if (line.localName === 'LinearRing' || closed(points)) raw.push({ rings: [points], name, properties });
            }
        }
        return { raw, code: '4326' };
    };

    const dxf = text => {
        if (text.startsWith('AutoCAD Binary DXF')) throw new Error('İkili (binary) DXF okunamıyor. Dosyayı ASCII DXF olarak kaydedin.');
        const lines = text.split(/\r\n|\r|\n/), pairs = [];
        for (let i = 0; i + 1 < lines.length; i += 2) pairs.push([Number(lines[i].trim()), lines[i + 1].trim()]);
        if (!pairs.some(([code, value]) => code === 0 && value === 'SECTION')) throw new Error('DXF dosyası bozuk veya eksik.');
        const raw = [];
        let section = '', current = null, arcs = 0;
        const close = () => {
            if (current && current.points.length >= 3 && (current.closed || closed(current.points))) {
                if (current.arc) arcs++; else raw.push({ rings: [current.points], name: current.layer, properties: {} });
            }
            current = null;
        };
        for (let i = 0; i < pairs.length; i++) {
            const [code, value] = pairs[i];
            if (code === 0) {
                if (value === 'SECTION') { section = pairs[i + 1]?.[1] || ''; continue; }
                if (section !== 'ENTITIES') continue;
                if (value === 'VERTEX' && current?.old) { current.vertex = true; current.points.push([NaN, NaN]); continue; }
                close();
                if (value === 'LWPOLYLINE') current = { points: [], layer: '', vertex: true };
                if (value === 'POLYLINE') current = { points: [], layer: '', old: true, vertex: false };
                continue;
            }
            if (!current || section !== 'ENTITIES') continue;
            if (code === 8 && !current.layer) current.layer = value;
            if (code === 70 && !(current.old && current.vertex)) current.closed = (Number(value) & 1) === 1;
            if (!current.vertex) continue;
            if (code === 10) { if (current.old) current.points.at(-1)[0] = Number(value); else current.points.push([Number(value), NaN]); }
            if (code === 20 && current.points.length) current.points.at(-1)[1] = Number(value);
            if (code === 42 && Math.abs(Number(value)) > 1e-9) current.arc = true;
        }
        close();
        if (!raw.length && arcs) throw new Error('DXF içindeki alan yay (kavisli kenar) içeriyor. Kavisleri kısa düz parçalara çevirip yeniden kaydedin.');
        return { raw, code: null };
    };

    // KMZ = ZIP içinde KML. Açılan boyut sınırlıdır.
    const unzipKml = async buffer => {
        const view = new DataView(buffer), bytes = new Uint8Array(buffer), broken = () => new Error('KMZ dosyası bozuk veya eksik.');
        let end = buffer.byteLength - 22;
        while (end >= 0 && view.getUint32(end, true) !== 0x06054b50) end--;
        if (end < 0) throw broken();
        let at = view.getUint32(end + 16, true);
        const entries = [];
        for (let i = 0; i < Math.min(view.getUint16(end + 10, true), 1000); i++) {
            if (at + 46 > buffer.byteLength || view.getUint32(at, true) !== 0x02014b50) throw broken();
            const nameLength = view.getUint16(at + 28, true);
            entries.push({ method: view.getUint16(at + 10, true), size: view.getUint32(at + 20, true), offset: view.getUint32(at + 42, true),
                name: new TextDecoder().decode(bytes.subarray(at + 46, at + 46 + nameLength)) });
            at += 46 + nameLength + view.getUint16(at + 30, true) + view.getUint16(at + 32, true);
        }
        const entry = entries.find(item => /(^|\/)doc\.kml$/i.test(item.name)) || entries.find(item => /\.kml$/i.test(item.name));
        if (!entry) throw new Error('KMZ içinde KML bulunamadı.');
        if (entry.offset + 30 > buffer.byteLength) throw broken();
        const start = entry.offset + 30 + view.getUint16(entry.offset + 26, true) + view.getUint16(entry.offset + 28, true);
        const data = bytes.subarray(start, start + entry.size);
        if (entry.method === 0) return data;
        if (entry.method !== 8 || !window.DecompressionStream) throw new Error('KMZ bu tarayıcıda açılamadı. Dosyayı KML olarak yükleyin.');
        const reader = new Blob([data]).stream().pipeThrough(new DecompressionStream('deflate-raw')).getReader(), chunks = [];
        let total = 0;
        try {
            for (;;) {
                const { done, value } = await reader.read();
                if (done) break;
                total += value.length;
                if (total > MAX_TEXT) { await reader.cancel(); throw new Error('KMZ içeriği çok büyük.'); }
                chunks.push(value);
            }
        } catch (error) { throw error.message.startsWith('KMZ') ? error : broken(); }
        return new Uint8Array(await new Blob(chunks).arrayBuffer());
    };
    const decode = bytes => {
        try { return new TextDecoder('utf-8', { fatal: true }).decode(bytes); } catch { return new TextDecoder('windows-1254').decode(bytes); }
    };
    const read = async (file, chosen = null) => {
        const type = file.name.split('.').pop().toLowerCase();
        if (!['kml', 'kmz', 'geojson', 'json', 'dxf'].includes(type)) throw new Error('Bu dosya türü açılamıyor. KML, KMZ, GeoJSON veya DXF seçin.');
        if (!file.size) throw new Error('Dosya boş.');
        if (file.size > MAX_FILE) throw new Error('Dosya en fazla 5 MB olabilir.');
        const buffer = await file.arrayBuffer();
        const text = decode(type === 'kmz' ? await unzipKml(buffer) : new Uint8Array(buffer));
        const { raw, code } = type === 'dxf' ? dxf(text) : ['kml', 'kmz'].includes(type) ? kml(text) : geojson(text);
        return finish(raw, code, chosen);
    };
    globalThis.ZydAreaFiles = { read, inverseTm, SYSTEMS };
})();
