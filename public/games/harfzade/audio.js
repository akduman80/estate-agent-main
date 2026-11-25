// Özgün, prosedürel HARFZADE bestesi ve efektleri. Harici kayıt/örnek kullanılmaz.
export class SoundDesk {
  constructor(){this.context=null;this.music=.12;this.effects=.4;this.voice=.9;this.enabled=true;this.gate='idle';this.beat=0;this.interval=null;this.nodes=new Set();}
  async unlock(){
    if(!this.context){const C=window.AudioContext||window.webkitAudioContext;if(!C)return;this.context=new C();this.musicBus=this.context.createGain();this.fxBus=this.context.createGain();this.musicBus.connect(this.context.destination);this.fxBus.connect(this.context.destination);}
    if(this.context.state==='suspended')await this.context.resume().catch(()=>{});
    this.update();if(this.interval===null)this.interval=setInterval(()=>this.playBed(),680);
  }
  update(){if(!this.context)return;const quiet=!this.enabled||document.hidden||this.gate==='listening'||this.gate==='paused';const at=this.context.currentTime;this.musicBus.gain.setTargetAtTime(quiet?0:this.music*(this.gate==='speaking'?.06:1),at,.08);this.fxBus.gain.setTargetAtTime(quiet?0:this.effects*(this.gate==='speaking'?.35:1),at,.03);}
  setGate(value){this.gate=value;this.update();}
  setVolumes({music,effects,voice}){if(music!==undefined)this.music=music;if(effects!==undefined)this.effects=effects;if(voice!==undefined)this.voice=voice;this.update();}
  tone(frequency,start=0,duration=.18,type='sine',level=.08,bus='effects'){
    if(!this.context||!this.enabled||document.hidden||this.gate==='listening'||this.gate==='paused')return;
    const ctx=this.context,osc=ctx.createOscillator(),gain=ctx.createGain(),t=ctx.currentTime+start;
    osc.type=type;osc.frequency.value=frequency;gain.gain.setValueAtTime(0,t);gain.gain.linearRampToValueAtTime(level,t+.015);gain.gain.exponentialRampToValueAtTime(.001,t+duration);osc.connect(gain);gain.connect(bus==='music'?this.musicBus:this.fxBus);this.nodes.add(osc);osc.onended=()=>{this.nodes.delete(osc);osc.disconnect();gain.disconnect();};osc.start(t);osc.stop(t+duration+.02);
  }
  playBed(){
    if(this.gate!=='idle'||!this.enabled||document.hidden)return;
    // H, A, R, F harflerinden türetilmiş özgün 16 vuruşluk arpej.
    const tune=[293.66,440,349.23,523.25,261.63,392,329.63,493.88,233.08,349.23,293.66,440,220,329.63,277.18,415.30];
    this.tone(tune[this.beat%tune.length],0,.6,'sine',.07,'music');if(this.beat%4===0)this.tone(tune[this.beat%tune.length]/2,0,1.1,'triangle',.035,'music');this.beat++;
  }
  effect(name){
    const notes={start:[293.66,349.23,440,587.33],tile:[660],correct:[392,493.88,587.33,783.99],wrong:[293.66,261.63],timeout:[220,196,146.83],transition:[349.23,440,523.25],final:[293.66,440,587.33,698.46,880],winner:[392,493.88,587.33,783.99,987.77],tick:[880]}[name]||[];
    notes.forEach((frequency,i)=>this.tone(frequency,i*.085,name==='tick'?.07:.24,'sine',.12));
    if(name==='winner')this.applause();
  }
  applause(){
    if(!this.context||!this.enabled||document.hidden||this.gate==='listening'||this.gate==='paused')return;
    const ctx=this.context,buffer=ctx.createBuffer(1,ctx.sampleRate*.14,ctx.sampleRate),data=buffer.getChannelData(0);
    for(let i=0;i<data.length;i++)data[i]=(Math.random()*2-1)*Math.exp(-i/(data.length*.2));
    for(let i=0;i<12;i++){const source=ctx.createBufferSource(),gain=ctx.createGain(),filter=ctx.createBiquadFilter();filter.type='highpass';filter.frequency.value=900;source.buffer=buffer;gain.gain.value=.08;source.connect(filter);filter.connect(gain);gain.connect(this.fxBus);source.onended=()=>{source.disconnect();filter.disconnect();gain.disconnect();};source.start(ctx.currentTime+i*.09+Math.random()*.025);}
  }
  dispose(){if(this.interval!==null)clearInterval(this.interval);this.interval=null;for(const node of this.nodes){try{node.stop();}catch{}}this.nodes.clear();void this.context?.close();}
}
