import * as THREE from './vendor/three.module.min.js';

// Original HARFZADE stage. The presenter is a deformed 2D portrait, not a rigged person.
const HOST = new URL('./host.webp', import.meta.url).href;
const COLORS = { navy: 0x071025, gold: 0xecc36b, lime: 0xc6ff77, blue: 0x3e8bdd };
const clamp = (x, a, b) => Math.max(a, Math.min(b, x));
const smooth = (a, b, x) => { const t = clamp((x-a)/(b-a), 0, 1); return t*t*(3-2*t); };
const gauss = (x, y, cx, cy, sx, sy) => Math.exp(-((x-cx)**2/(sx*sx)+(y-cy)**2/(sy*sy)));

export class Studio {
  constructor(container, { quality = 'auto' } = {}) {
    this.container = container;
    this.preference = quality;
    this.reduced = matchMedia('(prefers-reduced-motion: reduce)');
    this.state = { phase: 'setup', teams: [], activeTeam: 0, emotion: 'neutral', speaking: false, wordLength: 4, caption: '', final: false };
    this.disposed = false; this.ready = false; this.visible = true; this.time = 0; this.kick = 0; this.flash = 0; this.celebrate = 0; this.interval=1000/30;
    this.lastFrame = 0; this.windowStart = 0; this.windowFrames = 0; this.slowWindows = 0;
    this.resources = new Set(); this.podiums = []; this.beams = []; this.spots = [];
    this.metrics = { mode: 'initializing', quality: 'low', fps: 0, frames: 0, drawCalls: 0, triangles: 0, startupMs: 0, host: '2.5D portrait; approximate speech motion', reducedMotion: this.reduced.matches };
    this.onVisibility = () => this.syncLoop();
    this.onMotion = () => { this.metrics.reducedMotion = this.reduced.matches; this.applyQuality(); this.syncLoop(); };
    this.onResize = () => this.resize();
    this.onContextLost = event => { event.preventDefault(); this.fallback('WebGL bağlamı kapandı'); };
    document.addEventListener('visibilitychange', this.onVisibility);
    this.reduced.addEventListener?.('change', this.onMotion);
    this.observer = new ResizeObserver(this.onResize);
    this.intersection = new IntersectionObserver(entries => { this.visible = entries.some(e => e.isIntersecting); this.syncLoop(); }, { threshold: 0 });
    this.observeContainer();
  }

  own(resource) { this.resources.add(resource); return resource; }
  observeContainer() { this.observer.disconnect(); this.intersection.disconnect(); this.observer.observe(this.container); this.intersection.observe(this.container); }

  async init() {
    const started = performance.now();
    this.canvas = document.createElement('canvas');
    this.canvas.className = 'harfzade-studio-canvas';
    this.canvas.setAttribute('aria-hidden', 'true');
    Object.assign(this.canvas.style, { width: '100%', height: '100%', display: 'block', pointerEvents: 'none' });
    this.container.append(this.canvas);
    this.hostImage = new Image(); this.hostImage.decoding = 'async';
    this.hostImage.src = HOST;
    const imageReady = this.hostImage.decode().catch(() => { this.metrics.hostImageError = true; });
    try {
      this.renderer = new THREE.WebGLRenderer({ canvas: this.canvas, antialias: true, alpha: false, powerPreference: 'low-power' });
      this.renderer.outputColorSpace = THREE.SRGBColorSpace;
      this.renderer.toneMapping = THREE.ACESFilmicToneMapping;
      this.renderer.toneMappingExposure = 1.18;
      this.canvas.addEventListener('webglcontextlost', this.onContextLost, false);
      this.scene = new THREE.Scene();
      this.scene.background = new THREE.Color(COLORS.navy);
      this.scene.fog = new THREE.FogExp2(COLORS.navy, .04);
      this.camera = new THREE.PerspectiveCamera(40, 1, .1, 70);
      this.camera.position.set(.15, 3.0, 10.4);
      this.look = new THREE.Vector3(0, 2.0, -.8);
      this.targetPosition = this.camera.position.clone();
      this.scene.add(new THREE.HemisphereLight(0xcce8ff, 0x111425, 1.6));
      const key = new THREE.DirectionalLight(0xe8f1ff, 2.5); key.position.set(-4, 7, 6); this.scene.add(key);
      const rim = new THREE.DirectionalLight(COLORS.gold, 1.8); rim.position.set(5, 4, -2); this.scene.add(rim);
      this.buildSet();
      await imageReady;
      if (this.disposed) return this;
      this.buildHost(); this.buildConfetti();
      this.metrics.mode = 'webgl';
    } catch (error) {
      await imageReady;
      if (this.disposed) return this;
      this.fallback('WebGL kullanılamıyor');
    }
    this.metrics.startupMs = Math.round(performance.now()-started);
    this.applyQuality(); this.updateScreens(); this.resize(); this.ready=true; this.syncLoop();
    return this;
  }

  mesh(geometry, material, position, rotation) {
    const mesh = new THREE.Mesh(this.own(geometry), material);
    if (position) mesh.position.set(...position);
    if (rotation) mesh.rotation.set(...rotation);
    this.scene.add(mesh); return mesh;
  }

  buildSet() {
    const metal = this.own(new THREE.MeshStandardMaterial({ color: 0x111b31, metalness: .78, roughness: .25 }));
    const black = this.own(new THREE.MeshStandardMaterial({ color: 0x030711, metalness: .5, roughness: .3 }));
    const gold = this.own(new THREE.MeshStandardMaterial({ color: COLORS.gold, emissive: COLORS.gold, emissiveIntensity: .35, metalness: .8, roughness: .22 }));
    const lime = this.own(new THREE.MeshStandardMaterial({ color: COLORS.lime, emissive: COLORS.lime, emissiveIntensity: .9, metalness: .2, roughness: .25 }));
    const chrome = this.own(new THREE.MeshStandardMaterial({ color: 0x43526b, metalness: .9, roughness: .35 }));
    // Raised circular platform, concentric illuminated inlays and a physical glossy floor.
    this.mesh(new THREE.PlaneGeometry(40, 35), metal, [0,-.15,-4], [-Math.PI/2,0,0]);
    this.mesh(new THREE.CylinderGeometry(5.5,5.8,.23,64), black, [0,-.02,-.8]);
    for (const radius of [4.65,5.28]) this.mesh(new THREE.TorusGeometry(radius,.026,6,96), gold, [0,.105,-.8], [-Math.PI/2,0,0]);
    this.mesh(new THREE.TorusGeometry(3.95,.015,6,80), lime, [0,.115,-.8], [-Math.PI/2,0,0]);
    // Faceted architectural fins give a unique, recognizable stage silhouette.
    for (let i=0;i<9;i++) {
      const a = (i-4)*.19, x=Math.sin(a)*7.1, z=-Math.cos(a)*5.3;
      const fin=this.mesh(new THREE.BoxGeometry(.23,5.65,.55),i%2?metal:chrome,[x,2.6,z]); fin.rotation.y=-a;
      this.mesh(new THREE.BoxGeometry(.035,4.9,.025),i%2?gold:lime,[x-.09,2.7,z+.31]);
    }
    // Truss with individually lit practical fixtures.
    for (const y of [5.35,5.65]) this.mesh(new THREE.CylinderGeometry(.028,.028,12,6),chrome,[0,y,-1.8],[0,0,Math.PI/2]);
    for (let i=-5;i<=5;i++) {
      this.mesh(new THREE.CylinderGeometry(.018,.018,.57,5),chrome,[i,5.5,-1.8],[0,0,i%2?-.9:.9]);
    }
    for (let i=0;i<5;i++) {
      const x=(i-2)*2.15, hue=i%2?COLORS.gold:COLORS.blue;
      this.mesh(new THREE.CylinderGeometry(.14,.18,.4,12),black,[x,5.13,-1.8],[.35,0,0]);
      this.mesh(new THREE.CircleGeometry(.12,16),this.own(new THREE.MeshBasicMaterial({color:hue})),[x,4.94,-1.7],[Math.PI/2-.35,0,0]);
      const spot = new THREE.SpotLight(hue, 32, 15, .24, .7, 1.6);
      spot.position.set(x,5.0,-1.7);spot.target.position.set(x*.55,.12,1.2);this.scene.add(spot,spot.target);this.spots.push(spot);
      const beam=this.mesh(new THREE.ConeGeometry(1.15,5.25,16,1,true),this.own(new THREE.MeshBasicMaterial({color:hue,transparent:true,opacity:.027,side:THREE.DoubleSide,depthWrite:false,blending:THREE.AdditiveBlending})),[x*.8,2.6,-.4],[0,0,-x*.05]);
      beam.userData.origin=x;this.beams.push(beam);
    }
    // Recessed LED wall, driven by an original canvas texture.
    this.screenCanvas=document.createElement('canvas');this.screenCanvas.width=1024;this.screenCanvas.height=512;
    this.screenTexture=this.own(new THREE.CanvasTexture(this.screenCanvas));this.screenTexture.colorSpace=THREE.SRGBColorSpace;
    this.mesh(new THREE.BoxGeometry(6.9,3.3,.22),black,[0,3.0,-4.15]);
    this.mesh(new THREE.BoxGeometry(7.05,.045,.045),gold,[0,4.69,-3.99]);
    this.mesh(new THREE.BoxGeometry(7.05,.045,.045),gold,[0,1.31,-3.99]);
    this.mesh(new THREE.PlaneGeometry(6.65,3.05),this.own(new THREE.MeshBasicMaterial({map:this.screenTexture,toneMapped:false})),[0,3,-4.01]);
    this.waveBars=new THREE.InstancedMesh(this.own(new THREE.BoxGeometry(.045,.3,.02)),lime,15);this.waveBars.visible=false;this.waveBars.frustumCulled=false;this.waveDummy=new THREE.Object3D();this.scene.add(this.waveBars);
    for(const sign of [-1,1]) {
      const side=this.mesh(new THREE.PlaneGeometry(1.8,2.9),this.own(new THREE.MeshBasicMaterial({color:0x0b314b})),[sign*4.65,2.65,-3.42]);side.rotation.y=-sign*.4;
      for(let j=0;j<9;j++)this.mesh(new THREE.BoxGeometry(.9,.025,.035),j%3?gold:lime,[sign*4.7,1.5+j*.3,-3.31]);
    }
    // Podium labels are canvas textures, updated only when score/state changes.
    for(let index=0;index<3;index++) {
      const group=new THREE.Group();group.position.set((index-1)*2.8,.15,1.2);this.scene.add(group);
      const body=new THREE.Mesh(this.own(new THREE.CylinderGeometry(.75,.85,1.04,4,1,false,Math.PI/4)),metal);body.position.y=.52;group.add(body);
      const top=new THREE.Mesh(this.own(new THREE.BoxGeometry(1.4,.12,1.02)),black);top.position.y=1.1;group.add(top);
      const trim=new THREE.Mesh(this.own(new THREE.BoxGeometry(1.38,.045,.03)),gold);trim.position.set(0,1.03,.54);group.add(trim);
      const canvas=document.createElement('canvas');canvas.width=512;canvas.height=256;
      const texture=this.own(new THREE.CanvasTexture(canvas));texture.colorSpace=THREE.SRGBColorSpace;
      const face=new THREE.Mesh(this.own(new THREE.PlaneGeometry(1.22,.61)),this.own(new THREE.MeshBasicMaterial({map:texture,toneMapped:false})));
      face.position.set(0,.58,.586);group.add(face);
      const light=new THREE.PointLight(COLORS.lime,2,3,2);light.position.set(0,.7,.9);group.add(light);
      this.podiums.push({group,canvas,texture,trim,light});
    }
    this.successLight=new THREE.PointLight(COLORS.lime,0,14,1);this.successLight.position.set(0,3,2);this.scene.add(this.successLight);
  }

  buildHost() {
    if (!this.hostImage.complete || !this.hostImage.naturalWidth) return;
    const texture=this.own(new THREE.Texture(this.hostImage));texture.needsUpdate=true;texture.colorSpace=THREE.SRGBColorSpace;
    this.hostGeometry=this.own(new THREE.PlaneGeometry(3.05,4.575,48,128));
    this.hostBase=new Float32Array(this.hostGeometry.attributes.position.array);
    this.host=this.mesh(this.hostGeometry,this.own(new THREE.MeshBasicMaterial({map:texture,transparent:true,alphaTest:.018,depthWrite:false,toneMapped:false})),[1.35,2.42,-.08]);
    this.host.renderOrder=3;
    this.mouth=this.mesh(new THREE.CircleGeometry(1,24),this.own(new THREE.MeshBasicMaterial({color:0x271915,transparent:true,opacity:0,depthWrite:false})),[1.359,2.42+( .882-.5)*4.575,-.055]);
    this.mouth.scale.set(.052,.009,1);this.mouth.renderOrder=4;
    // Soft ellipse under the host grounds the transparent cutout on the physical stage.
    const shadowCanvas=document.createElement('canvas');shadowCanvas.width=128;shadowCanvas.height=128;
    const sx=shadowCanvas.getContext('2d'),gradient=sx.createRadialGradient(64,64,2,64,64,64);gradient.addColorStop(0,'rgba(0,0,0,.7)');gradient.addColorStop(1,'rgba(0,0,0,0)');sx.fillStyle=gradient;sx.fillRect(0,0,128,128);
    const shadowTexture=this.own(new THREE.CanvasTexture(shadowCanvas));
    this.mesh(new THREE.PlaneGeometry(2.3,1.15),this.own(new THREE.MeshBasicMaterial({map:shadowTexture,transparent:true,depthWrite:false})),[1.35,.135,.0],[-Math.PI/2,0,0]);
  }

  buildConfetti() {
    const count=96,geometry=this.own(new THREE.PlaneGeometry(.055,.12));
    const material=this.own(new THREE.MeshBasicMaterial({color:COLORS.gold,side:THREE.DoubleSide}));
    this.confetti=new THREE.InstancedMesh(geometry,material,count);this.confetti.frustumCulled=false;this.confetti.visible=false;
    this.confettiData=Array.from({length:count},(_,i)=>({x:Math.sin(i*13.19)*5.2,y:5.4+(i%8)*.3,z:Math.cos(i*9.2)*3-.3,speed:.5+(i%7)*.11,spin:i*1.91}));
    for(let i=0;i<count;i++)this.confetti.setColorAt(i,new THREE.Color([COLORS.gold,COLORS.lime,0xf4f5eb][i%3]));
    this.confettiDummy=new THREE.Object3D();this.scene.add(this.confetti);
  }

  setState(next={}) {
    const previous=this.state;
    this.state={...previous,...next};
    const changedEmotion=next.emotion && next.emotion!==previous.emotion;
    if(changedEmotion && ['correct','success','win','happy'].includes(next.emotion))this.flash=1.0;
    if((this.state.phase==='finished'||this.state.phase==='winner') && previous.phase!==this.state.phase)this.celebrate=12;
    if(next.final===true && !previous.final)this.flash=.65;
    this.updateScreens();
    if(this.camera)this.updateCameraTarget();
    this.syncLoop();
  }

  updateScreens() {
    if(this.screenCanvas) {
      const x=this.screenCanvas.getContext('2d'),w=1024,h=512;
      const gradient=x.createLinearGradient(0,0,w,h);gradient.addColorStop(0,'#071727');gradient.addColorStop(.55,'#10213f');gradient.addColorStop(1,'#07111e');x.fillStyle=gradient;x.fillRect(0,0,w,h);
      x.strokeStyle='#24354e';x.lineWidth=1;for(let i=0;i<w;i+=24){x.beginPath();x.moveTo(i,0);x.lineTo(i,h);x.stroke();}for(let i=0;i<h;i+=24){x.beginPath();x.moveTo(0,i);x.lineTo(w,i);x.stroke();}
      x.textAlign='left';x.fillStyle='#ecc36b';x.font='600 22px system-ui';x.fillText(this.state.final?'ZİRVE TURU · FİNAL':'DİNLE, DÜŞÜN, SÖYLE, KAZAN!',72,90,650);
      x.shadowColor='#c6ff77';x.shadowBlur=20;x.font='900 84px system-ui';x.fillStyle='#f8fbef';x.fillText('HARF',72,225);const titleWidth=x.measureText('HARF').width;x.fillStyle='#c6ff77';x.fillText('ZADE',72+titleWidth,225);x.shadowBlur=0;
      x.font='600 25px system-ui';x.fillStyle='#bbcade';
      const caption=this.state.phase==='setup'?'KELİMELERİN SAHNESİ SENİN':this.state.phase==='listening'?'MİKROFON AÇIK · SIRA SENDE':this.state.speaking?'SUNUCUNU DİNLE':`${this.state.wordLength||4} HARF · YENİ BİR İHTİMAL`;
      x.fillText(caption,72,315,560);
      x.strokeStyle='#ecc36b';x.lineWidth=3;x.strokeRect(38,36,w-76,h-72);
      x.fillStyle='#c6ff77';for(let i=0;i<17;i++){const bar=6+(Math.sin(i*.9)+1)*15;x.fillRect(72+i*21,410-bar,8,bar);}
      this.screenTexture.needsUpdate=true;
    }
    const teams=this.state.teams||[];
    this.podiums.forEach((podium,index)=>{
      const team=teams[index];
      podium.group.visible=teams.length?!!team:true;
      const count=teams.length||3;
      podium.group.position.x=count===1?0:count===2?(index-.5)*3.2:(index-1)*2.8;
      const active=teams.length?index===this.state.activeTeam:index===1;
      const x=podium.canvas.getContext('2d');x.fillStyle=active?'#15382e':'#0b1426';x.fillRect(0,0,512,256);x.strokeStyle=active?'#c6ff77':'#bb9246';x.lineWidth=8;x.strokeRect(5,5,502,246);x.fillStyle='#e8f1f9';x.textAlign='center';x.font='600 36px system-ui';x.fillText(String(team?.name||['KELİME','HARFZADE','USTASI'][index]).slice(0,22),256,85);x.fillStyle=active?'#c6ff77':'#ecc36b';x.font='800 85px system-ui';x.fillText(teams.length?String(team?.score||0):'✦',256,196);podium.texture.needsUpdate=true;podium.light.intensity=active?3:.4;
    });
  }

  boundary() { this.kick=1; }
  setQuality(quality='auto') { this.preference=['high','low','auto'].includes(quality)?quality:'auto';this.applyQuality();this.resize(); }
  applyQuality() {
    const lowHardware=(navigator.hardwareConcurrency||4)<=4 || (navigator.deviceMemory||8)<=4;
    this.quality=this.metrics.mode==='light'?'low':this.preference==='auto'?(lowHardware||this.slowWindows>=2?'low':'high'):this.preference;
    this.metrics.quality=this.quality;
    this.interval=1000/(this.reduced.matches?15:this.quality==='low'?30:45);
    this.renderer?.setPixelRatio(Math.min(devicePixelRatio||1,this.quality==='low'?1:1.5));
    this.beams.forEach((beam,i)=>{beam.visible=this.quality==='high'||i%2===0;});
  }
  updateCameraTarget() {
    if(!this.camera)return;
    const aspect=this.width/this.height,setup=this.state.phase==='setup';
    const closeup=aspect<1.1&&!setup&&!['finished','winner'].includes(this.state.phase);
    const distance=aspect<1?9.2:aspect<1.6?9.4:10.1;
    this.look.set(closeup?1.35:0,closeup?3.65:2.0,closeup?-.08:-.8);
    if(closeup)this.targetPosition.set(1.35,3.7,3.0);
    else this.targetPosition.set(setup?.25:.1,setup?3.0:2.7,distance-(setup?0:.9));
    if(this.reduced.matches){this.camera.position.copy(this.targetPosition);this.camera.lookAt(this.look);}
  }
  resize() {
    if(this.disposed||!this.canvas)return;
    this.width=Math.max(1,this.container.clientWidth);this.height=Math.max(1,this.container.clientHeight);
    if(this.renderer){this.renderer.setSize(this.width,this.height,false);this.camera.aspect=this.width/this.height;this.camera.updateProjectionMatrix();this.updateCameraTarget();}
    else {const ratio=Math.min(devicePixelRatio||1,1.5);this.canvas.width=Math.round(this.width*ratio);this.canvas.height=Math.round(this.height*ratio);this.context?.setTransform(ratio,0,0,ratio,0,0);}
  }

  animateHost(dt) {
    if(!this.hostGeometry)return;
    const attr=this.hostGeometry.attributes.position,uv=this.hostGeometry.attributes.uv,base=this.hostBase;
    const motion=this.reduced.matches?0:1,head=Math.sin(this.time*.72)*.007*motion;
    const friendly=['correct','success','win','happy'].includes(this.state.emotion)?1.6:1;
    const speech=this.state.speaking ? (.38+Math.sin(this.time*15.4)**2*.45+this.kick*.3) : 0;
    const blink=motion*Math.max(0,1-Math.abs((this.time%5.2)-4.1)/.09);
    for(let i=0;i<attr.count;i++) {
      const u=uv.getX(i),v=uv.getY(i),p=i*3;
      const headWeight=smooth(.82,.92,v),arm=gauss(u,v,.2,.68,.17,.13),mouth=gauss(u,v,.503,.882,.025,.012);
      const eyes=gauss(u,v,.467,.924,.022,.009)+gauss(u,v,.526,.924,.022,.009);
      attr.array[p]=base[p]+head*headWeight+Math.sin(this.time*.83)*.022*arm*motion;
      attr.array[p+1]=base[p+1]+Math.sin(this.time*1.25)*.006*motion+Math.sin(this.time*.9)*.028*arm*motion*friendly+(v>.882?1:-1)*mouth*speech*.014-eyes*(v-.924)*4.575*blink*.8;
      attr.array[p+2]=base[p+2]+headWeight*Math.sin(this.time*.63)*.008*motion;
    }
    attr.needsUpdate=true;
    if(this.mouth){this.mouth.material.opacity=speech*.7;this.mouth.scale.y=.004+speech*.015;this.mouth.position.x=1.359+head;this.mouth.position.y=2.42+(.882-.5)*4.575+Math.sin(this.time*1.25)*.006*motion;}
    this.kick=Math.max(0,this.kick-dt*5);
  }

  render3D(dt) {
    const motion=this.reduced.matches?0:1;
    this.camera.position.lerp(this.targetPosition,Math.min(1,dt*2.4));
    this.camera.lookAt(this.look.x+Math.sin(this.time*.12)*.025*motion,this.look.y,this.look.z);
    this.beams.forEach((beam,i)=>{beam.rotation.z=-beam.userData.origin*.05+Math.sin(this.time*.34+i)*.055*motion;});
    this.spots.forEach((spot,i)=>{spot.target.position.x=spot.position.x*.55+Math.sin(this.time*.3+i)*.4*motion;});
    this.animateHost(dt);
    this.waveBars.visible=this.state.phase==='listening';
    if(this.waveBars.visible){for(let i=0;i<15;i++){const wave=this.waveDummy;wave.position.set(-2.65+i*.13,1.84,-3.97);wave.scale.set(1,this.reduced.matches?.65:.4+Math.abs(Math.sin(this.time*6+i*.7))*1.4,1);wave.updateMatrix();this.waveBars.setMatrixAt(i,wave.matrix);}this.waveBars.instanceMatrix.needsUpdate=true;}
    this.flash=Math.max(0,this.flash-dt*.65);this.successLight.intensity=this.flash*10;
    const confettiActive=this.celebrate>0 && !this.reduced.matches;
    this.confetti.visible=confettiActive;
    if(confettiActive){
      this.celebrate=Math.max(0,this.celebrate-dt);
      this.confettiData.forEach((data,i)=>{const p=this.confettiDummy;p.position.set(data.x+Math.sin(this.time*1.2+i)*.3,((data.y-this.time*data.speed)%7+7)%7-.2,data.z);p.rotation.set(this.time+data.spin,this.time*.7+data.spin,data.spin+this.time*.2);p.scale.setScalar(this.quality==='low'&&i%2?0:1);p.updateMatrix();this.confetti.setMatrixAt(i,p.matrix);});this.confetti.instanceMatrix.needsUpdate=true;
    }
    this.renderer.render(this.scene,this.camera);
    this.metrics.drawCalls=this.renderer.info.render.calls;this.metrics.triangles=this.renderer.info.render.triangles;
  }

  fallback(reason) {
    if(this.disposed)return;
    this.stopLoop();
    const old=this.canvas;
    old?.removeEventListener('webglcontextlost',this.onContextLost);
    this.renderer?.dispose();this.renderer=null;
    if(old){this.canvas=old.cloneNode(false);old.replaceWith(this.canvas);}
    this.context=this.canvas.getContext('2d',{alpha:false});this.metrics.mode='light';this.metrics.reason=reason;this.metrics.quality='low';this.metrics.drawCalls=0;this.metrics.triangles=0;
    this.applyQuality();this.resize();this.syncLoop();
  }

  render2D() {
    const x=this.context,w=this.width,h=this.height;if(!x)return;
    const glow=x.createRadialGradient(w*.5,h*.35,0,w*.5,h*.35,w*.7);glow.addColorStop(0,'#1a3551');glow.addColorStop(.45,'#0c1c34');glow.addColorStop(1,'#030817');x.fillStyle=glow;x.fillRect(0,0,w,h);
    x.save();x.translate(w*.5,h*.75);x.scale(1,.24);x.beginPath();x.ellipse(0,0,w*.52,h*.65,0,0,Math.PI*2);x.fillStyle='#0b1424';x.fill();x.lineWidth=3;x.strokeStyle='#bd9850';x.stroke();x.beginPath();x.ellipse(0,0,w*.43,h*.54,0,0,Math.PI*2);x.strokeStyle='#93bd64';x.stroke();x.restore();
    // Architectural light bars and soft moving beams maintain a studio identity without WebGL.
    for(let i=0;i<7;i++){
      const xx=w*(.08+i*.14);x.fillStyle=i%2?'#c7a55b':'#77a5bb';x.globalAlpha=.45;x.fillRect(xx,h*.08,2,h*.58);x.globalAlpha=.025;x.beginPath();x.moveTo(xx,h*.05);x.lineTo(xx-w*.16,h*.8);x.lineTo(xx+w*.16,h*.8);x.closePath();x.fill();x.globalAlpha=1;
    }
    const ledX=w*.18,ledY=h*.12,ledW=w*.64,ledH=h*.4;
    x.fillStyle='#0a1c33';x.fillRect(ledX,ledY,ledW,ledH);x.lineWidth=1.5;x.strokeStyle='#c7a55b';x.strokeRect(ledX,ledY,ledW,ledH);
    x.textAlign='center';x.font=`900 ${Math.max(16,w*.065)}px system-ui`;x.fillStyle='#c6ff77';x.shadowColor='#c6ff77';x.shadowBlur=12;x.fillText('HARFZADE',w*.5,h*.27);x.shadowBlur=0;x.fillStyle='#c5ccd7';x.font=`600 ${Math.max(8,w*.016)}px system-ui`;x.fillText(this.state.final?'ZİRVE TURU':'DİNLE, DÜŞÜN, SÖYLE, KAZAN!',w*.5,h*.34);
    if(this.hostImage?.naturalWidth){
      const height=h*.84,width=height*2/3,sway=this.reduced.matches?0:Math.sin(this.time*.8)*w*.002,hx=w*.5-width*.5+sway,hy=h*.13;
      x.drawImage(this.hostImage,hx,hy,width,height);
      if(this.state.speaking){const opening=.3+Math.abs(Math.sin(this.time*13))*.6+this.kick*.1;x.fillStyle='rgba(45,25,20,.7)';x.beginPath();x.ellipse(hx+width*.503,hy+height*.118,width*.016,height*(.001+opening*.003),0,0,Math.PI*2);x.fill();}
      if(!this.reduced.matches&&Math.abs(this.time%5.2-4.1)<.075){x.strokeStyle='#c49a82';x.lineWidth=Math.max(1,height*.004);for(const eye of [.467,.526]){x.beginPath();x.moveTo(hx+width*(eye-.012),hy+height*.076);x.lineTo(hx+width*(eye+.012),hy+height*.076);x.stroke();}}
      this.kick=Math.max(0,this.kick-.15);
    }
    const teams=this.state.teams?.length?this.state.teams:[{name:'HARFZADE',score:'✦'}],count=teams.length;
    teams.forEach((team,i)=>{const pw=Math.min(w*.24,100),px=w*.5+(i-(count-1)/2)*(pw+8)-pw*.5,py=h*.76,active=i===this.state.activeTeam;x.fillStyle=active?'#163a30':'#0a1528';x.strokeStyle=active?'#c6ff77':'#b49755';x.lineWidth=1.5;x.fillRect(px,py,pw,h*.2);x.strokeRect(px,py,pw,h*.2);x.fillStyle='#e8eef8';x.font=`600 ${Math.max(7,w*.016)}px system-ui`;x.fillText(String(team.name).slice(0,16),px+pw*.5,py+h*.065);x.fillStyle=active?'#c6ff77':'#ecc36b';x.font=`800 ${Math.max(13,w*.033)}px system-ui`;x.fillText(String(team.score||'0'),px+pw*.5,py+h*.15);});
    if(this.state.phase==='listening'){x.fillStyle='#c6ff77';for(let i=0;i<7;i++){const size=3+Math.abs(Math.sin(this.time*6+i))*9;x.fillRect(w*.5-23+i*7,h*.97-size,3,size);}}
    if(this.flash>0){x.globalAlpha=this.flash*.08;x.fillStyle='#c6ff77';x.fillRect(0,0,w,h);x.globalAlpha=1;this.flash=Math.max(0,this.flash-.02);}
  }

  tick = now => {
    this.raf=null;
    if(this.disposed||document.hidden||!this.visible)return;
    this.raf=requestAnimationFrame(this.tick);
    const elapsed=now-this.lastFrame;
    if(elapsed<this.interval)return;
    const dt=Math.min(.08,elapsed/1000);this.lastFrame=now-(elapsed%this.interval);this.time+=dt;
    if(this.metrics.mode==='webgl')this.render3D(dt);else if(this.context)this.render2D();
    this.metrics.frames++;this.windowFrames++;
    if(!this.windowStart)this.windowStart=now;
    if(now-this.windowStart>=1500){this.metrics.fps=Math.round(this.windowFrames*1000/(now-this.windowStart));this.windowStart=now;this.windowFrames=0;if(this.preference==='auto'&&this.quality==='high'&&this.metrics.fps<23){this.slowWindows++;if(this.slowWindows>=2){this.applyQuality();this.resize();}}}
  };
  stopLoop() { if(this.raf!==null&&this.raf!==undefined)cancelAnimationFrame(this.raf);this.raf=null; }
  syncLoop() { if(this.disposed||!this.ready||document.hidden||!this.visible||!this.canvas){this.stopLoop();return;}if(this.raf==null){this.lastFrame=performance.now();this.raf=requestAnimationFrame(this.tick);} }
  moveTo(container) { if(this.disposed||!container)return;this.container=container;if(this.canvas)container.append(this.canvas);this.visible=true;this.observeContainer();this.resize();this.syncLoop(); }
  getMetrics() { return {...this.metrics,preference:this.preference,canvasWidth:this.canvas?.width||0,canvasHeight:this.canvas?.height||0}; }
  dispose() { if(this.disposed)return;this.disposed=true;this.stopLoop();this.observer.disconnect();this.intersection.disconnect();document.removeEventListener('visibilitychange',this.onVisibility);this.reduced.removeEventListener?.('change',this.onMotion);this.canvas?.removeEventListener('webglcontextlost',this.onContextLost);this.resources.forEach(resource=>resource.dispose?.());this.resources.clear();this.renderer?.dispose();this.canvas?.remove(); }
}
