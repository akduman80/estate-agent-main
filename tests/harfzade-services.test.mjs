import test from 'node:test';
import assert from 'node:assert/strict';
import {SoundDesk} from '../public/games/harfzade/audio.js';
import {LocalProgress} from '../public/games/harfzade/persistence.js';

test('Mikrofon ve duraklatmada tüm müzik/efekt yolları sessiz; konuşmada müzik kısık',async()=>{
  let oscillators=0,buffers=0;
  class Context {
    constructor(){this.currentTime=0;this.state='running';this.destination={};this.sampleRate=8000;}
    createGain(){return {gain:{target:0,setTargetAtTime(v){this.target=v;},setValueAtTime(){},linearRampToValueAtTime(){},exponentialRampToValueAtTime(){}},connect(){},disconnect(){}};}
    createOscillator(){oscillators++;return {frequency:{value:0},connect(){},disconnect(){},start(){},stop(){this.onended?.();}};}
    createBuffer(){buffers++;return {getChannelData:()=>new Float32Array(1120)};}
    close(){return Promise.resolve();}
  }
  globalThis.window={AudioContext:Context};globalThis.document={hidden:false};
  const sound=new SoundDesk();await sound.unlock();sound.setGate('speaking');assert.ok(sound.musicBus.gain.target<sound.music);
  sound.setGate('listening');assert.equal(sound.musicBus.gain.target,0);assert.equal(sound.fxBus.gain.target,0);sound.effect('winner');assert.equal(oscillators,0);assert.equal(buffers,0);
  sound.setGate('paused');sound.effect('correct');assert.equal(oscillators,0);
  sound.setGate('idle');sound.effect('tile');assert.equal(oscillators,1);
  sound.enabled=false;sound.update();sound.effect('winner');assert.equal(buffers,0);assert.equal(sound.fxBus.gain.target,0);sound.dispose();
});

test('Yerel kayıt varsayılan kapalı; onayla yazılır, izin kaldırılınca silinir',()=>{
  const data=new Map();let writes=0;globalThis.localStorage={getItem:key=>data.get(key)||null,setItem:(key,value)=>{writes++;data.set(key,value);},removeItem:key=>data.delete(key)};
  const store=new LocalProgress();store.write({example:true});assert.equal(writes,0);store.consent(true);assert.ok(writes>0);store.write({schema:2});store.complete(500);const restored=new LocalProgress();assert.equal(restored.best,500);assert.equal(restored.saved,null);store.consent(false);assert.equal(data.size,0);
});

test('Bozuk veya kapalı depolama oyunu çökertmez',()=>{
  globalThis.localStorage={getItem(){throw Error('blocked');},setItem(){throw Error('blocked');},removeItem(){throw Error('blocked');}};
  const store=new LocalProgress();assert.equal(store.allowed,false);assert.ok(store.error);store.consent(true);assert.equal(store.write({}),false);store.clear();
});
