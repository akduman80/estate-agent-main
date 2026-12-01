import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';
const context = vm.createContext({ console });
for (const file of ['public/vendor/turf/turf.min.js', 'public/zyd-map/parcel-geometry.js']) vm.runInContext(readFileSync(new URL('../' + file, import.meta.url), 'utf8'), context);
const g = context.ZydParcelGeometry;
const parcel = g.polygon({ type: 'Polygon', coordinates: [[[36,37],[36.001,37],[36.001,37.001],[36,37.001],[36,37]]] });
const result = g.cut(parcel, [[35.999,37.0005],[36.002,37.0005]]);
assert.equal(result.parts.length, 2);
assert.ok(Math.abs(result.parts.reduce((n,p)=> n + g.area(p), 0) - g.area(parcel)) < 0.1);
assert.ok(result.cutLength > 80 && result.cutLength < 100);
assert.ok(g.perimeter(result.parts[0]) > 280);
assert.throws(()=>g.cut(parcel, [[36.0002,37.0005],[36.0008,37.0005]]), /tamamen kesmeli/);
assert.throws(()=>g.cut(parcel, [[35.99,37.01],[36.01,37.01]]), /tamamen kesmeli/);
assert.throws(()=>g.cut(parcel, [[36,37],[36,37]]), /farklı/);
console.log('PASS: manual cut, area conservation, perimeter, cut length, invalid and internal lines');
for (const direction of ['ns','ew','edge']) {
    const result = g.automatic(parcel,300,direction,1);
    assert.ok(Math.abs(g.area(result.parts[0])-300)<1, direction);
    for (const n of [2,3,4]) {
        const result = g.equal(parcel,n,direction,1);
        assert.equal(result.parts.length,n);
        assert.ok(result.parts.every(p=>Math.abs(g.area(p)-g.area(parcel)/n)<1));
        assert.ok(Math.abs(result.parts.reduce((s,p)=>s+g.area(p),0)-g.area(parcel))<0.2);
    }
}
assert.throws(()=>g.automatic(parcel,0), /sıfırdan/);
assert.throws(()=>g.automatic(parcel,g.area(parcel)+1), /toplam/);
console.log('PASS: three automatic directions, 300 m² target, 2/3/4 equal shares, ±1 m² and invalid targets');
const road=context.turf.lineString([[35.999,36.99995],[36.002,36.99995]]);
const frontage=g.frontage(parcel,[road]);
assert.equal(frontage.length,1); assert.equal(frontage[0].index,0);
assert.ok(frontage[0].length>80 && frontage[0].length<100);
assert.equal(g.frontage(parcel,[]).length,0);
console.log('PASS: road frontage parallel edge detection and missing road data');
const inset=g.setback(parcel,0,2,[5,3,5]);
assert.ok(inset && g.area(inset)<g.area(parcel));
const theoretical=(context.turf.length(g.edges(parcel)[0],{units:'meters'})-6)*(context.turf.length(g.edges(parcel)[1],{units:'meters'})-10);
assert.ok(Math.abs(g.area(inset)-theoretical)<2);
assert.equal(g.setback(parcel,0,2,[500,500,500]),null);
assert.throws(()=>g.setback(parcel,0,0,[5,3,5]),/Farklı/);
assert.throws(()=>g.setback(parcel,0,2,[-1,3,5]),/mesafeleri/);
const capacity=g.capacity(parcel,inset,0.3,1.2);
assert.ok(Math.abs(capacity.footprint-g.area(parcel)*0.3)<0.1);
assert.ok(Math.abs(capacity.total-g.area(parcel)*1.2)<0.1);
assert.throws(()=>g.capacity(parcel,inset,3,1),/TAKS/);
console.log('PASS: setbacks, empty envelope, invalid input, TAKS and KAKS');
assert.equal(g.distanceToParcel(parcel,context.turf.point([36.0005,37.0005])),0);
const nearby=g.osmFeature({lon:36.002,lat:37.0005});
assert.ok(g.distanceToParcel(parcel,nearby)>80 && g.distanceToParcel(parcel,nearby)<100);
assert.equal(g.distanceToParcel(parcel,context.turf.lineString([[35.99,37.0005],[36.01,37.0005]])),0);
assert.equal(g.osmFeature({tags:{amenity:'school'}}),null);
console.log('PASS: OSM geometries, parcel boundary distances, intersections and absent coordinates');
// Exact 100 m² fixture (not production data): requested 50 + 5 × 10 scenario.
const small=context.turf.transformScale(parcel,Math.sqrt(100/g.area(parcel)));
assert.ok(Math.abs(g.area(small)-100)<0.001);
for(const direction of ['ns','ew','edge']) {
    for(const start of [0,1,2,3]) {
        const mixed=g.mixed(small,[50],'area',10,direction,0,start);
        assert.equal(mixed.parts.length,6);
        assert.ok(Math.abs(g.area(mixed.parts[0])-50)<1);
        assert.ok(mixed.parts.slice(1).every(p=>Math.abs(g.area(p)-10)<1));
        assert.ok(Math.abs(mixed.parts.reduce((sum,p)=>sum+g.area(p),0)-100)<0.01);
    }
    for(const n of [2,5,17,50]) {
        const result=g.equal(small,n,direction,0);
        assert.equal(result.parts.length,n);
        assert.ok(result.parts.every(p=>Math.abs(g.area(p)-100/n)<1));
    }
}
assert.throws(()=>g.mixed(small,[101],'area',10),/Toplam alan parselden büyük/);
assert.throws(()=>g.equal(small,51),/50/);
assert.throws(()=>g.equal(small,2.5),/tam sayı/);
const rest=g.mixed(small,[51],'area',10);assert.equal(rest.remainder,true);assert.equal(rest.parts.length,6);assert.ok(Math.abs(g.area(rest.parts.at(-1))-9)<0.01);
const byCount=g.mixed(small,[20,30],'count',5);assert.equal(byCount.parts.length,7);
const fromSouth=g.mixed(small,[50],'count',1,'ew',0,0),fromNorth=g.mixed(small,[50],'count',1,'ew',0,2);
assert.ok(context.turf.centroid(fromSouth.parts[0]).geometry.coordinates[1]<context.turf.centroid(fromNorth.parts[0]).geometry.coordinates[1]);
assert.equal(g.partFrontage(fromSouth.parts[0],small,[]),null);
assert.ok(g.partFrontage(fromSouth.parts[0],small,[0])>0);
console.log('PASS: 100 = 50 + 5×10, 2–50 equal pieces, mixed count, remainder, start edge, directions, frontage and over-allocation');
