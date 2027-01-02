(() => {
    'use strict';
    window.ZydParcelPlan=(map,panel)=>{
        const L=window.L,t=window.turf,admin=!!document.getElementById('parcel-plan-manager');
        const box=document.createElement('div');box.innerHTML='<h4>İmar planı</h4><label><input data-plan-visible type="checkbox" checked> İmar görselini göster</label><output data-plan-status>veri yok</output><p>Bilgi amaçlıdır, resmi imar durumu belediyeden teyit edilmelidir</p>'+(admin?'<label>Döndür (°)<input data-plan-angle type="range" min="-180" max="180" value="0"></label><label>Boyut (%)<input data-plan-scale type="range" min="10" max="400" value="100"></label><label>Saydamlık<input data-plan-opacity type="range" min="0" max="1" step="0.05" value="0.5"></label><p>Görseli aşağıdaki yönetici yükleme alanından ekleyin. Merkez: taşı · döndür tutamacı: çevir · boyut tutamacı: büyüt/küçült.</p>':'');box.hidden=!admin;panel.append(box);
        let feature=null,identity=null,parcelKey='',generation=0,placement=null,imageUrl='',overlay=null,base=null,editing=false;
        const markers=L.layerGroup().addTo(map),status=box.querySelector('[data-plan-status]');
        if(admin){const edit=document.createElement('button');edit.type='button';edit.textContent='Yerleşimi düzenle';edit.onclick=()=>{if(placement){editing=true;base=derive();redraw();}};box.append(edit);}
        const project=p=>{const q=L.CRS.EPSG3857.project(L.latLng(p));return [q.x,q.y];};
        const unproject=p=>{const q=L.CRS.EPSG3857.unproject(L.point(p));return [q.lat,q.lng];};
        const AffineImage=L.Layer.extend({
            onAdd(){this.image=L.DomUtil.create('img','parcel-tools__plan-image');this.image.src=imageUrl;this.image.alt='Bilgi amaçlı imar planı';Object.assign(this.image.style,{position:'absolute',width:'1000px',height:'1000px',maxWidth:'none',transformOrigin:'0 0',pointerEvents:'none'});map.getPane('overlayPane').append(this.image);map.on('zoom viewreset move',this.update,this);this.update();},
            onRemove(){map.off('zoom viewreset move',this.update,this);this.image.remove();},
            update(){if(!placement)return;const [a,b,c]=placement.corners.map(p=>map.latLngToLayerPoint(p));this.image.style.transform=`matrix(${(b.x-a.x)/1000},${(b.y-a.y)/1000},${(c.x-a.x)/1000},${(c.y-a.y)/1000},${a.x},${a.y})`;this.image.style.opacity=placement.opacity;},
        });
        function notify(){if(admin&&parcelKey&&placement){window.Livewire?.dispatch('parcel-plan-placement',{placement,parcelKey});status.textContent='Önizleme değişti; yerleşimi kaydedin.';}}
        function derive(){const [a,b,c]=placement.corners.map(project);return {center:[(b[0]+c[0])/2,(b[1]+c[1])/2],u:[(b[0]-a[0])/2,(b[1]-a[1])/2],v:[(c[0]-a[0])/2,(c[1]-a[1])/2]};}
        function corners(state){const {center:c,u,v}=state;return [[c[0]-u[0]-v[0],c[1]-u[1]-v[1]],[c[0]+u[0]-v[0],c[1]+u[1]-v[1]],[c[0]-u[0]+v[0],c[1]-u[1]+v[1]]].map(unproject);}
        function redraw(){
            if(overlay)overlay.remove();overlay=null;markers.clearLayers();if(!placement||!imageUrl||!box.querySelector('[data-plan-visible]').checked)return;
            overlay=new AffineImage().addTo(map);if(!admin||!editing)return;
            const state=derive(),controls=[['Taşı',unproject(state.center)],['Döndür',placement.corners[1]],['Boyut',placement.corners[2]]];
            controls.forEach(([label,latlng],i)=>{
                const mark=L.marker(latlng,{draggable:true,title:'İmar '+label,icon:L.divIcon({className:'parcel-tools__plan-handle',html:label,iconSize:[60,32],iconAnchor:[30,16]})}).addTo(markers);let initial;
                mark.on('dragstart',()=>{initial=derive();});
                mark.on('drag',()=>{
                    const p=project([mark.getLatLng().lat,mark.getLatLng().lng]);let next={center:[...initial.center],u:[...initial.u],v:[...initial.v]};
                    if(i===0)next.center=p;
                    else {
                        const original=project(i===1?corners(initial)[1]:corners(initial)[2]),a=[original[0]-initial.center[0],original[1]-initial.center[1]],b=[p[0]-initial.center[0],p[1]-initial.center[1]];
                        const angle=i===1?Math.atan2(b[1],b[0])-Math.atan2(a[1],a[0]):0,scale=i===2?Math.max(.05,Math.min(20,Math.hypot(...b)/Math.hypot(...a))):1;
                        const transform=v=>[scale*(v[0]*Math.cos(angle)-v[1]*Math.sin(angle)),scale*(v[0]*Math.sin(angle)+v[1]*Math.cos(angle))];next.u=transform(initial.u);next.v=transform(initial.v);
                    }
                    placement.corners=corners(next);overlay.update();
                });
                mark.on('dragend',()=>{base=derive();box.querySelector('[data-plan-angle]').value='0';box.querySelector('[data-plan-scale]').value='100';redraw();notify();});
            });
        }
        function sliders(){
            if(!base)return;const angle=Number(box.querySelector('[data-plan-angle]').value)*Math.PI/180,scale=Number(box.querySelector('[data-plan-scale]').value)/100;
            const transform=v=>[scale*(v[0]*Math.cos(angle)-v[1]*Math.sin(angle)),scale*(v[0]*Math.sin(angle)+v[1]*Math.cos(angle))];placement.corners=corners({center:base.center,u:transform(base.u),v:transform(base.v)});placement.opacity=Number(box.querySelector('[data-plan-opacity]').value);redraw();
        }
        box.querySelector('[data-plan-visible]').addEventListener('change',redraw);
        if(admin)for(const input of box.querySelectorAll('input[type=range]')){input.addEventListener('input',sliders);input.addEventListener('change',notify);}
        async function load(){
            const version=++generation;placement=null;imageUrl='';if(!admin)box.hidden=true;redraw();if(!identity){status.textContent='veri yok — il, ilçe, mahalle, ada ve parsel gerekli';return;}
            try{const response=await fetch('/projeler?'+new URLSearchParams({parcel_tools_plan:'1',...identity}),{signal:AbortSignal.timeout(10000),headers:{Accept:'application/json'}});if(!response.ok)throw new Error();const data=await response.json();if(version!==generation)return;parcelKey=data.parcel_key;
                if(data.available){box.hidden=false;placement=data.placement;imageUrl=data.image_url;base=derive();if(admin){box.querySelector('[data-plan-opacity]').value=placement.opacity;box.querySelector('[data-plan-angle]').value=0;box.querySelector('[data-plan-scale]').value=100;}redraw();status.textContent='Kayıtlı imar planı gösteriliyor.';}else status.textContent='veri yok';
                if(admin)window.Livewire?.dispatch('parcel-plan-selected',{identity});
            }catch{if(version===generation)status.textContent='veri yok';}
        }
        const preview=event=>{
            const data=event.detail;if(data.parcelKey!==parcelKey||!feature)return;const version=generation;const img=new Image();img.onload=()=>{
                if(version!==generation)return;const bbox=t.bbox(t.toMercator(feature)),center=[(bbox[0]+bbox[2])/2,(bbox[1]+bbox[3])/2],width=Math.max(bbox[2]-bbox[0],(bbox[3]-bbox[1])*img.naturalWidth/img.naturalHeight),height=width*img.naturalHeight/img.naturalWidth;
                placement={corners:corners({center,u:[width/2,0],v:[0,-height/2]}),opacity:.5};imageUrl=data.url;base=derive();editing=true;box.querySelector('[data-plan-angle]').value=0;box.querySelector('[data-plan-scale]').value=100;box.querySelector('[data-plan-opacity]').value=.5;redraw();notify();
            };img.onerror=()=>{status.textContent='Görsel yüklenemedi.';};img.src=data.url;
        };
        const saved=event=>{if(event.detail.parcelKey===parcelKey){editing=false;load();}};
        if(admin){window.addEventListener('parcel-plan-preview',preview);window.addEventListener('parcel-plan-saved',saved);}
        return {
            setParcel(source,meta){feature=source;identity=Object.fromEntries(['city','district','neighborhood','block','parcel'].map(k=>[k,String(meta[k]||'')]));if(Object.values(identity).some(v=>!v))identity=null;editing=admin;load();},
            reset(){generation++;feature=null;identity=null;parcelKey='';placement=null;imageUrl='';if(!admin)box.hidden=true;redraw();status.textContent='veri yok';},
            summary(){return placement?'Yönetici tarafından yerleştirilmiş imar planı. Bilgi amaçlıdır, resmi imar durumu belediyeden teyit edilmelidir':'veri yok';},
            destroy(){generation++;overlay?.remove();markers.remove();box.remove();window.removeEventListener('parcel-plan-preview',preview);window.removeEventListener('parcel-plan-saved',saved);},
        };
    };
    document.addEventListener('change',async event=>{
        if(!event.target.matches('[data-plan-upload]'))return;const element=event.target,file=element.files[0],component=element.closest('[wire\\:id]');if(!file||!component)return;
        const output=component.querySelector('[data-plan-upload-status]');output.textContent='Görsel hazırlanıyor…';element.disabled=true;
        try{
            let canvas=document.createElement('canvas');
            if(file.type==='application/pdf'){
                if(file.size>20*1024*1024)throw new Error('PDF en fazla 20 MB olmalı.');
                const pdfjs=await import('/vendor/pdfjs/pdf.min.js');pdfjs.GlobalWorkerOptions.workerSrc='/vendor/pdfjs/pdf.worker.min.js';
                const document=await pdfjs.getDocument({data:await file.arrayBuffer(),isEvalSupported:false}).promise;const page=await document.getPage(1),original=page.getViewport({scale:1}),viewport=page.getViewport({scale:Math.min(1600/original.width,1600/original.height)});canvas.width=Math.ceil(viewport.width);canvas.height=Math.ceil(viewport.height);await page.render({canvasContext:canvas.getContext('2d'),viewport,background:'#ffffff'}).promise;await document.destroy?.();
            }else{
                if(!['image/jpeg','image/png'].includes(file.type)||file.size>20*1024*1024)throw new Error('JPG, PNG veya PDF seçin (en fazla 20 MB).');
                const bitmap=await createImageBitmap(file);if(bitmap.width*bitmap.height>40000000){bitmap.close();throw new Error('Görsel en fazla 40 megapiksel olmalı.');}
                const scale=Math.min(1,1600/bitmap.width,1600/bitmap.height);canvas.width=Math.max(1,Math.round(bitmap.width*scale));canvas.height=Math.max(1,Math.round(bitmap.height*scale));const ctx=canvas.getContext('2d');ctx.fillStyle='#fff';ctx.fillRect(0,0,canvas.width,canvas.height);ctx.drawImage(bitmap,0,0,canvas.width,canvas.height);bitmap.close();
            }
            const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/jpeg',.9));if(!blob||blob.size>2048*1024)throw new Error('Hazırlanan görsel 2 MB sınırını aşıyor. Daha küçük görsel seçin.');
            await new Promise((resolve,reject)=>window.Livewire.find(component.getAttribute('wire:id')).upload('image',new File([blob],'imar-plan.jpg',{type:'image/jpeg'}),resolve,()=>reject(new Error('Yükleme başarısız. Oturumu ve dosya boyutunu kontrol edin.'))));output.textContent='Yüklendi. Haritada yerleştirip kaydedin.';
        }catch(error){output.textContent=error.message||'Görsel yüklenemedi.';}finally{element.disabled=false;element.value='';}
    });
})();
