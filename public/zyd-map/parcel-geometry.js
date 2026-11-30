/* Parcel calculations use Turf.js 7.3.0. All public coordinates are WGS84. */
(() => {
    'use strict';
    const t = globalThis.turf;
    const area = f => t.area(f);
    const perimeter = f => { let n = 0; t.segmentEach(f, s => { n += t.length(s, { units: 'meters' }); }); return n; };
    const polygon = geometry => {
        const f = t.feature(geometry);
        if (!['Polygon', 'MultiPolygon'].includes(geometry?.type) || !Number.isFinite(area(f)) || area(f) < 0.1 || t.kinks(f).features.length) throw new Error('Parsel geometrisi bu işlem için uygun değil.');
        return f;
    };
    // Intersect with two finite half planes in Web Mercator. The masks extend
    // beyond every parcel vertex. Convert back before geodesic measurement.
    const cut = (f, endpoints, validate = true) => {
        const line = t.lineString(endpoints);
        if (t.length(line, { units: 'meters' }) < 0.1) throw new Error('İki farklı nokta seçin.');
        if (validate) {
            const crossings = t.lineIntersect(f, line).features;
            const unique = new Set(crossings.map(p => p.geometry.coordinates.map(v => v.toFixed(9)).join(',')));
            if (unique.size !== 2 || endpoints.some(p => t.booleanPointInPolygon(p, f, { ignoreBoundary: true }))) throw new Error('Çizgi parseli tamamen kesmeli');
        }
        const projected = t.toMercator(f);
        const [a, b] = endpoints.map(p => t.toMercator(t.point(p)).geometry.coordinates);
        const dx = b[0] - a[0], dy = b[1] - a[1], len = Math.hypot(dx, dy);
        const u = [dx / len, dy / len], v = [-u[1], u[0]];
        let radius = len + 10;
        t.coordEach(projected, p => { radius = Math.max(radius, Math.hypot(p[0] - a[0], p[1] - a[1]) * 4 + 10); });
        const p = (x, y) => [a[0] + u[0] * x + v[0] * y, a[1] + u[1] * x + v[1] * y];
        const parts = [1, -1].map(sign => {
            const ring = [p(-radius, 0), p(radius, 0), p(radius, sign * radius), p(-radius, sign * radius), p(-radius, 0)];
            const result = t.intersect(t.featureCollection([projected, t.polygon([ring])]));
            return result ? t.toWgs84(result) : null;
        });
        if (parts.some(p => !p || p.geometry.type !== 'Polygon' || area(p) < 0.01)) throw new Error('Bu çizgi iki tek parça oluşturmuyor. Farklı bir çizgi seçin.');
        if (Math.abs(parts.reduce((sum, p) => sum + area(p), 0) - area(f)) > Math.max(0.05, area(f) * 0.00001)) throw new Error('Alan kontrolü başarısız. Farklı bir çizgi seçin.');
        const points = t.lineIntersect(f, line).features;
        let cutLength = 0;
        if (points.length === 2) cutLength = t.distance(points[0], points[1], { units: 'meters' });
        return { parts, endpoints, cutLength };
    };
    const edges = f => {
        const result = [];
        t.flattenEach(f, p => p.geometry.coordinates[0].slice(0, -1).forEach((a, i, ring) => result.push(t.lineString([a, ring[(i + 1) % ring.length]]))));
        return result;
    };
    const automatic = (f, target, direction = 'ns', edge = 0, reference = f) => {
        if (!Number.isFinite(target) || target <= 0 || target >= area(f)) throw new Error('A alanı sıfırdan büyük ve toplam alandan küçük olmalı.');
        let u = direction === 'ew' ? [1,0] : [0,1];
        if (direction === 'edge') {
            const chosen = edges(reference)[edge];
            if (!chosen) throw new Error('Paralel yön için kenar seçin.');
            const [a,b] = chosen.geometry.coordinates.map(p => t.toMercator(t.point(p)).geometry.coordinates);
            const len = Math.hypot(b[0]-a[0], b[1]-a[1]); u = [(b[0]-a[0])/len, (b[1]-a[1])/len];
        }
        const n = [-u[1], u[0]], projected = t.toMercator(f), values = [];
        t.coordEach(projected, p => values.push([p[0]*n[0]+p[1]*n[1], p[0]*u[0]+p[1]*u[1]]));
        let lo = Math.min(...values.map(v=>v[0])), hi = Math.max(...values.map(v=>v[0]));
        const midU = (Math.min(...values.map(v=>v[1]))+Math.max(...values.map(v=>v[1])))/2;
        const span = Math.max(hi-lo, Math.max(...values.map(v=>v[1]))-Math.min(...values.map(v=>v[1])), 10)*4;
        let lastError = 'Bu yönde iki tek parça üretilemedi. Başka yön seçin.';
        for (let i=0; i<75; i++) {
            const at = (lo+hi)/2;
            const ends = [-span,span].map(d => t.toWgs84(t.point([n[0]*at+u[0]*(midU+d), n[1]*at+u[1]*(midU+d)])).geometry.coordinates);
            const a = t.toMercator(t.point(ends[0])).geometry.coordinates;
            const p = (x,y) => [a[0]+u[0]*x+n[0]*y,a[1]+u[1]*x+n[1]*y];
            const mask = t.polygon([[p(-span,0),p(span*3,0),p(span*3,span*3),p(-span,span*3),p(-span,0)]]);
            const half = t.intersect(t.featureCollection([projected,mask]));
            const actual = half ? area(t.toWgs84(half)) : 0;
            if (Math.abs(actual-target) <= 0.2) {
                try { return cut(f, ends, false); } catch (e) { lastError=e.message; }
            }
            if (actual > target) lo = at; else hi = at;
        }
        throw new Error(lastError);
    };
    const equal = (f, count, direction = 'ns', edge = 0) => {
        if (![2,3,4].includes(count)) throw new Error('2, 3 veya 4 parça seçin.');
        const target = area(f)/count, parts = [], lines = [];
        let remaining = f;
        for (let i=0;i<count-1;i++) {
            const result = automatic(remaining,target,direction,edge,f);
            parts.push(result.parts[0]); remaining=result.parts[1]; lines.push(result);
        }
        parts.push(remaining);
        if (parts.some(p=>Math.abs(area(p)-target)>1)) throw new Error('±1 m² doğruluğu sağlanamadı.');
        return { parts, lines };
    };
    const frontage = (f, roads) => edges(f).map((edge,index) => {
        const length = t.length(edge,{units:'meters'}), steps = Math.min(500,Math.max(4,Math.ceil(length/2)));
        const bearing = t.bearing(...edge.geometry.coordinates);
        let matching = 0;
        for (let i=0;i<steps;i++) {
            const sample = t.along(edge,length*(i+0.5)/steps,{units:'meters'});
            if (roads.some(road => {
                const near = t.nearestPointOnLine(road,sample,{units:'meters'});
                if (near.properties.dist>12) return false;
                const coords=road.geometry.coordinates, idx=Math.min(near.properties.index,coords.length-2);
                const angle=Math.abs(((t.bearing(coords[idx],coords[idx+1])-bearing)%180+180)%180);
                return Math.min(angle,180-angle)<=30;
            })) matching++;
        }
        return {index,length:matching/steps*length};
    }).filter(row=>row.length>0.5);
    const setback = (f, front, rear, distances) => {
        const boundary=edges(f);
        if (!boundary[front] || !boundary[rear] || front===rear) throw new Error('Farklı ön ve arka kenar seçin.');
        if (distances.some(n=>!Number.isFinite(n)||n<0||n>1000)) throw new Error('Çekme mesafeleri 0–1000 metre olmalı.');
        let result=t.clone(f);
        boundary.forEach((edge,i)=>{
            const distance=i===front?distances[0]:i===rear?distances[2]:distances[1];
            if(distance>0 && result) result=t.difference(t.featureCollection([result,t.buffer(edge,distance,{units:'meters',steps:16})]));
        });
        // Hole boundaries are also excluded by the side setback.
        t.flattenEach(f,p=>p.geometry.coordinates.slice(1).forEach(ring=>{
            if(result && distances[1]>0) result=t.difference(t.featureCollection([result,t.buffer(t.lineString(ring),distances[1],{units:'meters',steps:16})]));
        }));
        return result;
    };
    const capacity = (f, buildable, taks, kaks) => {
        if (![taks,kaks].every(n=>Number.isFinite(n)&&n>=0) || taks>1 || kaks>20) throw new Error('TAKS 0–1, KAKS 0–20 aralığında olmalı.');
        const footprint=Math.min(buildable?area(buildable):0,area(f)*taks);
        return {footprint,total:area(f)*kaks};
    };
    const distanceToParcel = (f, other) => {
        if(t.booleanIntersects(f,other))return 0;
        const segments=[];t.segmentEach(f,s=>segments.push(s));
        let distance=Infinity;
        t.coordEach(other,p=>segments.forEach(s=>{distance=Math.min(distance,t.pointToLineDistance(p,s,{units:'meters'}));}));
        if(other.geometry.type!=='Point'){
            const otherSegments=[];t.segmentEach(other,s=>otherSegments.push(s));
            t.coordEach(f,p=>otherSegments.forEach(s=>{distance=Math.min(distance,t.pointToLineDistance(p,s,{units:'meters'}));}));
        }
        return Number.isFinite(distance)?distance:null;
    };
    const osmFeature = record => {
        if(Number.isFinite(record.lon)&&Number.isFinite(record.lat))return t.point([record.lon,record.lat]);
        const paths=(record.geometry?[record.geometry]:(record.members||[]).map(m=>m.geometry)).filter(p=>p?.length>=2).map(p=>p.map(v=>[v.lon,v.lat]));
        if(paths.length===1){
            const ring=paths[0];
            if(ring.length>=4&&ring[0][0]===ring.at(-1)[0]&&ring[0][1]===ring.at(-1)[1])return t.polygon([ring]);
            return t.lineString(ring);
        }
        if(paths.length)return t.multiLineString(paths);
        return null;
    };
    globalThis.ZydParcelGeometry = { polygon, area, perimeter, cut, edges, automatic, equal, frontage, setback, capacity, distanceToParcel, osmFeature };
})();
