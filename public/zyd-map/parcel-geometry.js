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
    globalThis.ZydParcelGeometry = { polygon, area, perimeter, cut };
})();
