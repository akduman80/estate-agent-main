const KEY='harfzade-studio-v2';
export class LocalProgress {
  constructor(){this.allowed=false;this.best=0;this.completed=0;this.saved=null;this.error='';try{const raw=localStorage.getItem(KEY);if(raw&&raw.length<150000){const value=JSON.parse(raw);if(value.version===2&&value.consent===true){this.allowed=true;this.best=Math.max(0,Math.min(10000000,Number(value.best)||0));this.completed=Math.max(0,Math.min(100000,Number(value.completed)||0));this.saved=value.game||null;}}}catch{this.error='Bu tarayıcıda yerel kayıt kullanılamıyor.';}}
  consent(value){this.allowed=!!value;if(!this.allowed){this.saved=null;try{localStorage.removeItem(KEY);}catch{}}else this.write();}
  write(game=this.saved){this.saved=game;if(!this.allowed)return false;try{localStorage.setItem(KEY,JSON.stringify({version:2,consent:true,best:this.best,completed:this.completed,game}));return true;}catch{this.error='Cihazda kayıt yapılamadı. Yarışma bu sekmede devam ediyor.';return false;}}
  complete(score){this.best=Math.max(this.best,score);this.completed++;this.write(null);}
  clear(){this.allowed=false;this.best=0;this.completed=0;this.saved=null;try{localStorage.removeItem(KEY);}catch{}}
}
