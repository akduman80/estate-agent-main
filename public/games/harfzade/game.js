import {normalize,evaluate,points,plan,transcriptWord,drawWord,award,validateGuess,MODES} from './core.js?v=2';
import {answerPools} from './answers.js?v=2';
import {acceptedWords} from './dictionary.js?v=2';
import {SoundDesk} from './audio.js?v=2';
import {LocalProgress} from './persistence.js?v=2';

const $=id=>document.getElementById(id),Speech=window.SpeechRecognition||window.webkitSpeechRecognition,synth=window.speechSynthesis;
const accepted=Object.fromEntries(Object.entries(acceptedWords).map(([length,words])=>[length,new Set(words)]));
const audio=new SoundDesk(),progress=new LocalProgress();
const g={phase:'setup',teams:[],schedule:[],step:0,answer:'',guesses:[],known:new Map(),used:new Set(),duration:30000,remaining:30000,input:'voice',competition:'classic',difficulty:'normal',paidHints:0,risk:false,roundOver:false,lastAward:null,completedWords:0};
let action=0,request=0,recognizer=null,uncertainMic=null,clock=null,deadline=0,autoRetries=0,spoken='',utterance=null,finishSpeech=null,voiceTimer=null,pendingGuess=null,pausedFrom=null,studio=null,voiceName='',sound=true,lastTick=0,finishing=false;
const errorText={'not-allowed':'Mikrofon izni verilmedi. Adres çubuğundaki site izinlerinden mikrofonu açın; sonra Mikrofonu aç’a dokunun.','service-not-allowed':'Tarayıcının tanıma hizmetine izin verilmiyor. Chrome/Safari veya klavyeyle devam edin.','audio-capture':'Mikrofona erişilemiyor. Başka uygulamalardaki mikrofon kullanımını kapatıp yeniden deneyin.','network':'Ses tanıma bağlantısı kurulamadı. İnternetinizi kontrol edin.','no-speech':'Ses duyulmadı. Tek bir kelimeyi net söyleyin.','language-not-supported':'Bu cihazda Türkçe ses tanıma kullanılamıyor. Klavyeyle devam edebilirsiniz.','aborted':'Dinleme durdu. Mikrofonu aç’a dokunarak devam edebilirsiniz.'};
const turn=()=>g.schedule[g.step],team=()=>g.teams[turn()?.team||0];
const pick=list=>list[Math.floor(Math.random()*list.length)];

function status(text,listening=false){$('mic-status').textContent=text;$('mic-status').classList.toggle('listening',listening);$('mic').classList.toggle('is-listening',listening);}
function message(text){spoken=text;$('message').textContent=text;}
function stage(emotion='neutral'){studio?.setState({phase:g.phase,teams:g.teams,activeTeam:turn()?.team||0,emotion,speaking:g.phase==='speaking',wordLength:g.answer.length,caption:g.roundOver?g.answer:'HARFZADE',final:!!turn()?.final});}
function timerDraw(){const value=g.competition==='practice'?'∞':String(Math.ceil(Math.max(0,g.remaining)/1000));$('timer').querySelector('strong').textContent=g.roundOver?'—':value;$('timer').style.setProperty('--progress',`${g.competition==='practice'?100:Math.min(100,Math.max(0,g.remaining/g.duration*100))}%`);$('timer').classList.toggle('urgent',g.remaining<=5000&&!g.roundOver&&g.competition!=='practice');$('timer').setAttribute('aria-label',`Kalan süre: ${g.competition==='practice'?'sınırsız':value+' saniye'}`);}
function pauseClock(){if(clock!==null){g.remaining=Math.max(0,deadline-performance.now());clearInterval(clock);clock=null;}timerDraw();}
function startClock(){if(clock!==null||g.roundOver||g.competition==='practice')return;deadline=performance.now()+g.remaining;clock=setInterval(()=>{g.remaining=Math.max(0,deadline-performance.now());timerDraw();const tick=Math.ceil(g.remaining/1000);if(tick>0&&tick<=3&&tick!==lastTick&&g.input==='keyboard'&&$('countdown-sound').checked){audio.effect('tick');lastTick=tick;}if(!g.remaining){pauseClock();void timedOut();}},100);}
function cancelPending(){clearTimeout(voiceTimer);voiceTimer=null;pendingGuess=null;$('recognized').hidden=true;}
async function stopMic(){
  request++;$('mic-status').classList.remove('listening');$('mic').classList.remove('is-listening');pauseClock();const active=recognizer||uncertainMic;recognizer=null;uncertainMic=null;
  if(!active)return true;
  return new Promise(resolve=>{let done=false;const finish=value=>{if(done)return;done=true;clearTimeout(timeout);active.onstart=active.onresult=active.onerror=active.onend=null;if(!value)uncertainMic=active;resolve(value);};const timeout=setTimeout(()=>finish(false),1600);active.onstart=active.onresult=active.onerror=null;active.onend=()=>finish(true);try{active.abort();}catch{finish(false);}});
}
function cancelSpeech(){synth?.cancel();finishSpeech?.(false);finishSpeech=null;utterance=null;}
function controls(){
  const can=!g.roundOver&&['listening','keyboard','waiting','correcting'].includes(g.phase);
  $('guess').disabled=!can;$('submit').disabled=!can;$('mic').disabled=g.roundOver||['speaking','checking','paused','arming','pending'].includes(g.phase);$('keyboard').disabled=$('mic').disabled;
  const canHint=can&&g.known.size<g.answer.length-1;
  $('hint').disabled=!canHint;$('treasure').disabled=!canHint||!(team()?.treasure>0);$('gold-letter').disabled=!canHint||!(team()?.gold>0);
  $('risk').disabled=!can||g.guesses.length>0||g.competition==='practice';$('risk').setAttribute('aria-pressed',String(g.risk));
  $('hint').querySelector('small').textContent=turn()?.final?'−200':'−100';$('treasure').querySelector('b').textContent=team()?.treasure||0;$('gold-letter').querySelector('b').textContent=team()?.gold||0;
  $('mic-label').textContent=g.phase==='listening'?'Seni dinliyor':'Mikrofonu aç';$('continue').disabled=['speaking','checking','arming'].includes(g.phase);$('repeat').disabled=['checking','paused','pending','arming'].includes(g.phase);
  $('host-state').textContent=g.phase==='speaking'?'Konuşuyor':g.phase==='listening'?'Dinliyor':g.phase==='paused'?'Duraklatıldı':'Hazır';$('pause').textContent=g.phase==='paused'?'Devam et':'Duraklat';$('pause').hidden=['setup','finished'].includes(g.phase);
  $('rights-info').textContent=`${Math.max(0,6-g.guesses.length)} tahmin hakkı${g.risk?' · Riskli Hamle seçili':''}`;$('streak-label').textContent=`Seri Zafer ${team()?.streak||0}`;
  const leader=Math.max(0,...g.teams.map(t=>t.score));$('target-label').textContent=turn()?.final?`Zirve hedefi: ${Math.max(1,leader-(team()?.score||0)+1)} puan`:'';stage();
}
async function speak(text,token,caption=text,emotion='neutral'){
  message(text);$('message').textContent=caption;g.phase='speaking';status('Sunucu konuşuyor. Mikrofon kapalı; süre duraklatıldı.');controls();stage(emotion);
  const stopped=await stopMic();if(token!==action||document.hidden)return false;cancelSpeech();audio.setGate('speaking');
  if(!stopped){g.phase='waiting';controls();audio.setGate('idle');status('Mikrofon kapanışı doğrulanamadı. Sunucu metinle devam ediyor; yeniden açmak için Mikrofonu aç’a dokunun.');return false;}
  if(!sound||audio.voice===0||!synth||!window.SpeechSynthesisUtterance){audio.setGate('idle');return true;}
  const ok=await new Promise(resolve=>{let done=false;const finish=value=>{if(done)return;done=true;clearTimeout(watchdog);finishSpeech=null;utterance=null;resolve(value);};finishSpeech=finish;
    utterance=new SpeechSynthesisUtterance(text);utterance.lang='tr-TR';utterance.rate=.99;utterance.pitch=1;utterance.volume=audio.voice;
    const voices=synth.getVoices().filter(v=>v.lang.toLowerCase().startsWith('tr'));
    const selected=voices.find(v=>v.name===voiceName)||voices.find(v=>/natural|online|google|emel/i.test(v.name))||voices[0];if(selected)utterance.voice=selected;
    utterance.onboundary=()=>studio?.boundary();utterance.onstart=()=>studio?.boundary();utterance.onend=()=>finish(true);utterance.onerror=()=>finish(false);
    const watchdog=setTimeout(()=>{synth.cancel();finish(false);},Math.max(16000,text.length*120));try{synth.resume();synth.speak(utterance);}catch{finish(false);}
  });
  await new Promise(resolve=>setTimeout(resolve,320));if(token!==action||document.hidden)return false;
  audio.setGate('idle');if(!ok&&sound)status('Sunucu sesi başlatılamadı. Metni okuyabilir veya Tekrar dinle’ye dokunabilirsiniz.');return true;
}
function renderScores(container){container.replaceChildren(...g.teams.map((t,i)=>{const element=document.createElement('div');element.className='score'+(container.id==='scores'&&turn()?.team===i?' active':'');const wrap=document.createElement('div'),name=document.createElement('span'),extra=document.createElement('small'),score=document.createElement('strong');name.className='score-name';name.textContent=t.name;extra.textContent=`${t.correct} kelime · seri ${t.streak}`;score.textContent=t.score;wrap.append(name,extra);element.append(wrap,score);return element;}));}
function renderBoard(preview='',animate=false){
  $('board').style.setProperty('--letters',g.answer.length);$('board').replaceChildren(...Array.from({length:6},(_,row)=>{const element=document.createElement('div');element.className='row'+(row===g.guesses.length&&!g.roundOver?' active':'')+(animate&&row===g.guesses.length-1?' revealed':'');const guess=g.guesses[row];for(let col=0;col<g.answer.length;col++){const tile=document.createElement('span');tile.className='tile';tile.style.setProperty('--column',col);const value=guess?.word[col]||(row===g.guesses.length?(preview[col]||g.known.get(col)||''):'');tile.textContent=value;if(guess){tile.classList.add(guess.marks[col]);const symbol=document.createElement('small');symbol.textContent={correct:'✓',present:'↔',absent:'×'}[guess.marks[col]];symbol.setAttribute('aria-hidden','true');tile.append(symbol);}else if(row===g.guesses.length&&g.known.has(col)&&!preview[col])tile.classList.add('ghost');tile.setAttribute('aria-label',`Tahmin ${row+1}, harf ${col+1}: ${value||'boş'}${guess?', '+({correct:'doğru yerde',present:'başka yerde',absent:'kelimede yok'})[guess.marks[col]]:''}`);element.append(tile);}return element;}));$('clues').textContent=[...g.answer].map((c,i)=>g.known.has(i)?c:'·').join(' ');
}
function save(){if(g.phase==='setup'||g.phase==='finished')return;progress.write({schema:2,teams:g.teams,scheduleMode:g.competition,difficulty:g.difficulty,step:g.step,answer:g.answer,guesses:g.guesses,known:[...g.known],used:[...g.used],duration:g.duration,remaining:g.remaining,input:g.input,paidHints:g.paidHints,risk:g.risk,roundOver:g.roundOver,completedWords:g.completedWords});}
async function primeVoice(token){
  if(!Speech||!isSecureContext||g.input!=='voice')return;
  g.phase='arming';controls();status('İlk mikrofon izni bekleniyor. İzin verin; süre başlamıyor.');audio.setGate('listening');
  await new Promise(resolve=>{const mic=new Speech();recognizer=mic;mic.lang='tr-TR';mic.continuous=false;let done=false;
    const finish=confirmed=>{if(done)return;done=true;clearTimeout(timeout);mic.onstart=mic.onend=mic.onerror=null;if(confirmed&&recognizer===mic)recognizer=null;resolve();};
    const abort=()=>{try{mic.abort();}catch{finish(false);}};
    const timeout=setTimeout(()=>{abort();setTimeout(()=>finish(false),400);},8000);
    mic.onstart=abort;mic.onend=()=>finish(true);mic.onerror=event=>{status(errorText[event.error]||'Mikrofon daha sonra tek dokunuşla açılabilir.');mic.onerror=null;abort();};
    try{mic.start();}catch{finish(false);}
  });
  if(token===action)audio.setGate('idle');
}
async function beginInput(token=action){if(token!==action||g.roundOver||document.hidden||g.phase==='paused')return;if(g.input==='keyboard'){g.phase='keyboard';audio.setGate('idle');controls();status(g.competition==='practice'?'Antrenman: süre sınırsız. Kelimeni yaz.':'Klavye hazır. Kelimeni yazıp Enter’a veya Gönder’e bas.');startClock();save();return;}await startMic(token);}
async function startMic(token=action){
  if(uncertainMic){const closed=await stopMic();if(!closed){g.phase='waiting';status('Önceki mikrofon kapanmadı. Klavyeye geçebilir veya yeniden deneyebilirsiniz.');controls();return;}}
  if(token!==action||g.roundOver||document.hidden||recognizer)return;pauseClock();
  if(synth?.speaking||synth?.pending){g.phase='waiting';controls();status('Sunucu bitince Mikrofonu aç’a dokunun.');return;}
  if(!isSecureContext||!Speech){g.phase='waiting';controls();status(!isSecureContext?'Mikrofon güvenli HTTPS adresinde çalışır. Klavyeyle devam edebilirsiniz.':'Tarayıcınız ses tanımayı desteklemiyor. Chrome/Safari veya klavyeyi kullanın.');return;}
  g.phase='waiting';audio.setGate('listening');controls();status('Mikrofon bekleniyor… Süre henüz başlamadı.');
  const mic=new Speech(),id=++request;recognizer=mic;mic.lang='tr-TR';mic.continuous=false;mic.interimResults=true;mic.maxAlternatives=1;
  let completed=false,error='',started=false;const current=()=>id===request&&token===action&&recognizer===mic&&!g.roundOver;
  const watchdog=setTimeout(()=>{if(!current()||started)return;void stopMic().then(()=>{if(token!==action)return;g.phase='waiting';audio.setGate('idle');status('Otomatik mikrofon açılamadı. Mikrofonu aç’a bir kez dokunun veya klavyeyi seçin.');controls();});},9000);
  mic.onstart=()=>{clearTimeout(watchdog);if(!current()){try{mic.abort();}catch{}return;}started=true;g.phase='listening';controls();status('Mikrofon açık. Tek bir kelime söyle.',true);audio.setGate('listening');startClock();};
  mic.onresult=event=>{if(!current()||completed||g.phase!=='listening')return;for(let i=event.resultIndex;i<event.results.length;i++){const result=event.results[i],text=String(result[0]?.transcript||''),candidate=transcriptWord(text,g.answer.length);$('guess').value=candidate||normalize(text).slice(0,g.answer.length);renderBoard($('guess').value);if(!result.isFinal)continue;if(!candidate){status(`${g.answer.length} harfli tek bir kelime söyleyin. Algılanan: ${text.slice(0,65)}`);return;}const valid=validateGuess(candidate,g.answer.length,accepted[g.answer.length]);if(!valid.valid){status(valid.reason);return;}if(g.guesses.some(x=>x.word===candidate)){status('Bu kelimeyi zaten denedin. Yeni bir tahmin söyle.');return;}completed=true;void queueVoice(candidate,token);return;}};
  mic.onerror=event=>{clearTimeout(watchdog);if(!current())return;error=event.error;pauseClock();g.phase='waiting';audio.setGate('paused');status(errorText[error]||'Ses tanıma durdu. Yeniden açabilir veya klavyeyle devam edebilirsiniz.');controls();save();};
  mic.onend=()=>{clearTimeout(watchdog);if(!current())return;recognizer=null;pauseClock();if(completed)return;g.phase='waiting';controls();audio.setGate('idle');if((!error||error==='no-speech'||error==='network')&&autoRetries<2){autoRetries++;status(`${error?errorText[error]+' ':''}Dinleme kontrollü yenileniyor; kalan süre korunuyor.`);setTimeout(()=>{if(token===action&&g.phase==='waiting'&&g.input==='voice')void startMic(token);},error==='network'?1100*autoRetries:350);}else if(!error)status('Dinleme sona erdi. Tek dokunuşla tekrar açabilirsiniz.');save();};
  try{mic.start();}catch{clearTimeout(watchdog);recognizer=null;g.phase='waiting';audio.setGate('idle');status('Mikrofon başlatılamadı. Mikrofonu aç’a dokunun veya klavyeyle devam edin.');controls();}
}
async function queueVoice(word,token){g.phase='pending';controls();const closed=await stopMic();if(token!==action)return;if(!closed){g.phase='waiting';controls();status('Mikrofon kapanışı doğrulanamadı. Klavyeyle düzeltebilir veya yeniden deneyebilirsiniz.');return;}pendingGuess=word;$('recognized').hidden=false;$('recognized-text').textContent=`Algılanan: ${word} · otomatik değerlendiriliyor`;$('guess').value=word;renderBoard(word);status('Yanlış algılandıysa Düzelt’e dokun.');voiceTimer=setTimeout(()=>{if(token!==action||pendingGuess!==word)return;pendingGuess=null;$('recognized').hidden=true;g.phase='waiting';void submitGuess(word);},950);}
async function submitGuess(raw){
  if(g.roundOver||!['listening','keyboard','waiting','correcting'].includes(g.phase))return;
  const valid=validateGuess(raw,g.answer.length,accepted[g.answer.length]);if(!valid.valid){status(valid.reason);return;}const word=valid.word;
  if(g.guesses.some(x=>x.word===word)){status('Bu kelimeyi zaten denedin. Başka bir tahmin kullan.');return;}
  g.phase='checking';const token=++action;cancelPending();controls();await stopMic();if(token!==action)return;
  const lastRemaining=g.remaining;const marks=evaluate(word,g.answer);g.guesses.push({word,marks});team().tries++;marks.forEach((mark,i)=>{if(mark==='correct')g.known.set(i,g.answer[i]);});$('guess').value='';autoRetries=0;lastTick=0;renderBoard('',true);
  if(word===g.answer){
    team().streak++;team().highestStreak=Math.max(team().highestStreak,team().streak);team().correct++;g.completedWords++;
    const earned=award({length:g.answer.length,attempts:g.guesses.length,hints:g.paidHints,final:turn().final,remaining:lastRemaining,duration:g.duration,streak:team().streak,risk:g.risk,practice:g.competition==='practice'});team().score+=earned.total;team().bonusTotal+=earned.time+earned.series+earned.risk;
    if(g.guesses.length<=3)team().treasure=Math.min(3,team().treasure+1);g.lastAward=earned;$('last-award').textContent=`+${earned.total} = temel ${earned.base}${earned.time?' + zaman '+earned.time:''}${earned.series?' + seri '+earned.series:''}${earned.risk?' + risk '+earned.risk:''}`;
    renderScores($('scores'));$('board').classList.add('word-correct');audio.setGate('idle');audio.effect('correct');stage('correct');
    await resolveRound(`${pick(['Harika bir cevap!','Kelimeyi yakaladın!','Sahne senin!'])} ${g.answer.toLocaleLowerCase('tr-TR')}. ${earned.total} puan. Toplamınız ${team().score}.`,token,'correct');return;
  }
  g.remaining=g.duration;if(g.guesses.length>=6){await loseRound(token);return;}
  audio.setGate('idle');audio.effect('wrong');save();
  const exact=marks.filter(x=>x==='correct').length,text=`${pick(['Güzel deneme, devam edelim.','Henüz bulamadık; ipuçlarına bakalım.','Bir kelime daha düşün.'])} ${exact} harf doğru yerde. ${6-g.guesses.length} hakkın var. Yeni tahminini söyle.`;
  if(await speak(text,token,text,'encourage'))await beginInput(token);
}
async function timedOut(){if(g.roundOver||!['listening','keyboard'].includes(g.phase))return;g.phase='checking';const token=++action;controls();await stopMic();if(token!==action)return;g.guesses.push({word:'—'.repeat(g.answer.length),marks:Array(g.answer.length).fill('absent')});team().tries++;$('guess').value='';g.remaining=g.duration;autoRetries=0;lastTick=0;renderBoard('',true);audio.setGate('idle');audio.effect('timeout');if(g.guesses.length>=6){await loseRound(token);return;}save();if(await speak(`Bu tahminin süresi doldu. ${6-g.guesses.length} hakkın kaldı. Yeni tahminle devam edelim.`,token,undefined,'encourage'))await beginInput(token);}
async function loseRound(token){team().streak=0;g.completedWords++;if(g.risk)team().score=Math.max(0,team().score-100);renderScores($('scores'));$('last-award').textContent=g.risk?'Riskli Hamle: −100 puan':'Bu kelime: 0 puan';await resolveRound(`Bu kelime ${g.answer.toLocaleLowerCase('tr-TR')} idi. ${g.risk?'Riskli Hamle için 100 puan kesildi. ':''}Bir sonraki kelimede yeniden deneyelim.`,token,'encourage');}
async function resolveRound(text,token,emotion){g.roundOver=true;pauseClock();$('continue').hidden=false;$('continue').textContent=g.step===g.schedule.length-1?'Sonuçları gör':'Sıradaki kelime';controls();save();await speak(text,token,text,emotion);if(token===action){g.phase='resolved';status('Bu kelime tamamlandı. Hazır olduğunda devam et.');controls();stage(emotion);save();}}
function roundLabels(){const t=turn();$('round-label').textContent=t.final?'ZİRVE TURU · ÇİFT TEMEL PUAN':`${t.round}. TUR · ${MODES[g.competition]}`;$('turn-label').textContent=team().name;$('progress-label').textContent=`${g.step+1} / ${g.schedule.length}`;$('word-info').textContent=`${g.answer.length} harf · ${g.difficulty==='easy'?'kolay':g.difficulty==='hard'?'zor':'orta'}`;$('guess').maxLength=g.answer.length;renderScores($('scores'));renderBoard();timerDraw();controls();}
async function nextWord(welcome=false,prime=false){
  const token=++action;cancelSpeech();cancelPending();await stopMic();if(token!==action)return;
  g.roundOver=false;g.guesses=[];g.known=new Map();g.paidHints=0;g.risk=false;g.remaining=g.duration;autoRetries=0;lastTick=0;g.answer=drawWord(answerPools[g.difficulty][turn().length],g.used);g.known.set(0,g.answer[0]);$('guess').value='';$('continue').hidden=true;$('board').classList.remove('word-correct');$('last-award').textContent=turn().final?'Zirve Turu: temel puanlar iki kat.':'İlk harf sunucudan.';roundLabels();
  if(prime)await primeVoice(token);if(token!==action)return;
  audio.setGate('idle');audio.effect(turn().final?'final':welcome?'start':'transition');
  const intro=welcome?'HARFZADE’ye hoş geldiniz! Altı tahmin hakkınız var. Yeşil doğru yer, altın başka yer. İlk harf benden, kelime sizden. ':'';
  const text=`${intro}${turn().final?'Zirve Turu başlıyor! ':''}${team().name}, sıra sende. ${g.answer.length} harf. İlk harf ${g.answer[0]}. ${pick(['Tahminini dinliyorum.','Sözü sana bırakıyorum.','Hadi, kelimeyi bulalım.'])}`;
  if(await speak(text,token,`${turn().final?'Zirve Turu · ':''}${team().name}: ${g.answer.length} harf, ilk harf ${g.answer[0]}. Tahminini söyle.`))await beginInput(token);
}
async function useHint(kind){
  if(g.roundOver||!['keyboard','listening','waiting','correcting'].includes(g.phase)||g.known.size>=g.answer.length-1)return;
  if(kind==='treasure'&&team().treasure<1||kind==='gold'&&team().gold<1)return;
  const token=++action;g.phase='checking';cancelPending();controls();await stopMic();if(token!==action)return;
  if(kind==='treasure')team().treasure--;else if(kind==='gold')team().gold--;else g.paidHints++;
  const i=[...g.answer].findIndex((_,index)=>!g.known.has(index));g.known.set(i,g.answer[i]);renderBoard($('guess').value);audio.setGate('idle');audio.effect('tile');save();
  const cost=kind==='paid'?`Bu ipucu ${turn().final?200:100} temel puan azaltır.`:'Bonus harfin kullanıldı; puanın korunuyor.';
  if(await speak(`${i+1}. harf ${g.answer[i]}. ${cost} Yeni tahminini bekliyorum.`,token))await beginInput(token);
}
async function finishGame(){
  if(finishing)return;finishing=true;const token=++action;g.roundOver=true;cancelPending();await stopMic();cancelSpeech();g.phase='finished';$('game').hidden=true;$('winner').hidden=false;$('pause').hidden=true;
  studio?.moveTo($('studio-winner'));
  const high=Math.max(...g.teams.map(t=>t.score)),winners=g.teams.filter(t=>t.score===high);renderScores($('final-scores'));
  const title=g.teams.length===1?'Kelime sahnesi senin!':winners.length>1?'Zirveyi paylaştınız!':`Tebrikler, ${winners[0].name}!`;
  $('winner-title').textContent=title;$('winner-copy').textContent=`${winners.map(t=>t.name).join(' ve ')} ${high} puan${winners.length>1?'la ortak birinci.':'la yarışmayı tamamladı.'}`;
  const correct=g.teams.reduce((s,t)=>s+t.correct,0),tries=g.teams.reduce((s,t)=>s+t.tries,0),bonus=g.teams.reduce((s,t)=>s+t.bonusTotal,0);
  $('final-stats').replaceChildren(...[[`${correct}/${g.schedule.length}`,'Bulunan kelime'],[String(tries),'Toplam tahmin'],[String(bonus),'Bonus puan']].map(([value,label])=>{const e=document.createElement('span'),b=document.createElement('b');b.textContent=value;e.append(b,document.createTextNode(label));return e;}));
  if(g.competition!=='practice')progress.complete(high);else progress.write(null);audio.setGate('idle');audio.effect('winner');stage('winner');
  await speak(`${title} ${$('winner-copy').textContent} ${correct} kelime buldunuz. Yeni bir yarışmada görüşmek üzere!`,token,undefined,'winner');if(token===action){g.phase='finished';audio.setGate('idle');stage('winner');}finishing=false;
}
async function pauseGame(reason='Yarışma duraklatıldı. Hazır olduğunda devam et.'){
  if(['setup','finished','paused'].includes(g.phase))return;pausedFrom=g.roundOver?'resolved':'playing';action++;g.phase='paused';cancelPending();cancelSpeech();audio.setGate('paused');controls();await stopMic();if(g.phase!=='paused')return;message(reason);status('Süreniz ve puanlarınız korunuyor.');$('continue').hidden=false;$('continue').textContent='Oyuna devam et';controls();save();
}
async function resumeGame(){if(g.phase!=='paused')return;const previous=pausedFrom;g.phase=previous==='resolved'?'resolved':'waiting';audio.setGate('idle');$('continue').hidden=previous!=='resolved';if(previous==='resolved'){$('continue').textContent=g.step===g.schedule.length-1?'Sonuçları gör':'Sıradaki kelime';controls();}else{message('Devam ediyoruz. Tahminini bekliyorum.');await beginInput();}}
function setupRecords(){$('personal-best').textContent=progress.best?`Kişisel rekor: ${progress.best} · Tamamlanan yarışma: ${progress.completed}`:'4 · 5 · 6 harfli turlar ve 7 harfli Zirve Turu';$('remember').checked=progress.allowed;$('resume-box').hidden=!(progress.allowed&&progress.saved);}
async function showSetup(){action++;cancelPending();cancelSpeech();await stopMic();g.phase='setup';g.roundOver=true;audio.setGate('idle');$('setup').hidden=false;$('game').hidden=true;$('winner').hidden=true;$('pause').hidden=true;$('continue').hidden=true;studio?.moveTo($('studio-setup'));setupRecords();stage();}
function updateNames(){const count=Number(new FormData($('settings')).get('teams'));[...$('team-names').children].forEach((label,i)=>{label.hidden=i>=count;if(i===0)label.firstChild.textContent=count===1?'Yarışmacı adı':'1. takım adı';});}
function voicesRefresh(){const previous=$('voice-choice').value;const voices=synth?.getVoices().filter(v=>v.lang.toLowerCase().startsWith('tr'))||[];$('voice-choice').replaceChildren(new Option('Cihazın Türkçe sesi',''),...voices.map(v=>new Option(v.name,v.name)));$('voice-choice').value=previous;}
function restore(saved){
  try{
    if(!saved||saved.schema!==2||!Array.isArray(saved.teams)||saved.teams.length<1||saved.teams.length>3||!MODES[saved.scheduleMode]||!answerPools[saved.difficulty])throw Error();
    const schedule=plan(saved.teams.length,saved.scheduleMode),step=Number(saved.step);if(!Number.isInteger(step)||step<0||step>=schedule.length||typeof saved.answer!=='string'||saved.answer.length!==schedule[step].length||!accepted[saved.answer.length].has(saved.answer))throw Error();
    const bounded=(v,max=10000000)=>Math.min(max,Math.max(0,Math.floor(Number(v)||0)));
    g.teams=saved.teams.map((t,i)=>({name:String(t.name||`${i+1}. takım`).slice(0,24),score:bounded(t.score),streak:bounded(t.streak,20),treasure:bounded(t.treasure,3),gold:bounded(t.gold,1),correct:bounded(t.correct,20),tries:bounded(t.tries,100),highestStreak:bounded(t.highestStreak,20),bonusTotal:bounded(t.bonusTotal)}));
    g.competition=saved.scheduleMode;g.difficulty=saved.difficulty;g.schedule=schedule;g.step=step;g.answer=saved.answer;g.guesses=(Array.isArray(saved.guesses)?saved.guesses:[]).slice(0,6).map(x=>({word:String(x.word).slice(0,g.answer.length),marks:evaluate(String(x.word),g.answer)}));
    g.known=new Map([[0,g.answer[0]]]);for(const [i,c]of Array.isArray(saved.known)?saved.known:[])if(Number.isInteger(i)&&g.answer[i]===c)g.known.set(i,c);
    g.used=new Set((Array.isArray(saved.used)?saved.used:[]).filter(w=>typeof w==='string'&&w.length>=4&&w.length<=7).slice(0,100));g.used.add(g.answer);g.duration=[20000,30000,45000,60000,90000].includes(saved.duration)?saved.duration:30000;g.remaining=Math.min(g.duration,bounded(saved.remaining,90000));g.input=saved.input==='keyboard'||!Speech?'keyboard':'voice';g.paidHints=bounded(saved.paidHints,6);g.risk=!!saved.risk;g.roundOver=!!saved.roundOver||g.guesses.length>=6;g.completedWords=bounded(saved.completedWords,20);g.phase='paused';pausedFrom=g.roundOver?'resolved':'playing';
    $('setup').hidden=true;$('game').hidden=false;$('winner').hidden=true;$('continue').hidden=false;$('continue').textContent='Oyuna devam et';studio?.moveTo($('studio-play'));roundLabels();message('Yarım kalan yarışman hazır. Puanlar ve süre bu cihazdan yüklendi.');status('Devam etmek için bir kez dokun.');controls();return true;
  }catch{progress.write(null);status('Yerel kayıt bu sürümle uyumlu değil. Yeni yarışma başlatabilirsiniz.');$('personal-best').textContent='Kayıt açılamadı; yeni yarışma başlatın.';return false;}
}

$('settings').addEventListener('change',updateNames);
$('competition').addEventListener('change',()=>{const value=$('competition').value;if(value==='family'){$('difficulty').value='easy';if(new FormData($('settings')).get('teams')==='1')document.querySelector('input[name=teams][value="2"]').checked=true;}if(value==='practice')document.querySelector('input[name=teams][value="1"]').checked=true;updateNames();});
$('settings').addEventListener('submit',event=>{event.preventDefault();const data=new FormData(event.currentTarget),count=Number(data.get('teams'));progress.consent($('remember').checked);g.teams=Array.from({length:count},(_,i)=>({name:String(data.get(`team${i+1}`)||'').trim().slice(0,24)||(count===1?'Kelime ustası':`${i+1}. takım`),score:0,streak:0,treasure:0,gold:1,correct:0,tries:0,highestStreak:0,bonusTotal:0}));g.competition=$('competition').value;g.difficulty=$('difficulty').value;g.schedule=plan(count,g.competition);g.step=0;g.used=new Set();g.duration=Number($('duration').value)*1000;g.input=$('input-mode').value;g.completedWords=0;finishing=false;$('setup').hidden=true;$('winner').hidden=true;$('game').hidden=false;studio?.moveTo($('studio-play'));void audio.unlock();void nextWord(true,true);});
$('guess').addEventListener('input',()=>{const value=normalize($('guess').value).slice(0,g.answer.length);$('guess').value=value;renderBoard(value);});
$('guess-form').addEventListener('submit',event=>{event.preventDefault();void submitGuess($('guess').value);});
$('mic').addEventListener('click',()=>{if($('mic').disabled)return;g.input='voice';autoRetries=0;void audio.unlock();void startMic();});
$('keyboard').addEventListener('click',async()=>{if($('keyboard').disabled)return;g.input='keyboard';const token=++action;cancelPending();await stopMic();if(token!==action)return;g.phase='keyboard';audio.setGate('idle');controls();status('Klavye hazır. Tahminini yaz.');$('guess').focus();startClock();});
$('correct-voice').addEventListener('click',()=>{if(!pendingGuess)return;const word=pendingGuess;action++;cancelPending();g.phase='correcting';audio.setGate('idle');controls();$('guess').value=word;renderBoard(word);$('guess').focus();$('guess').select();status('Algılanan kelimeyi düzelt; Enter’a veya Gönder’e bas. Kalan süren korunuyor.');startClock();});
$('hint').addEventListener('click',()=>void useHint('paid'));$('treasure').addEventListener('click',()=>void useHint('treasure'));$('gold-letter').addEventListener('click',()=>void useHint('gold'));
$('risk').addEventListener('click',()=>{if($('risk').disabled)return;g.risk=!g.risk;controls();save();status(g.risk?'Riskli Hamle açık: doğru kelimede +%50 temel puan, bulunamazsa −100.':'Riskli Hamle kapatıldı.');});
$('continue').addEventListener('click',()=>{if(g.phase==='paused'){void audio.unlock();void resumeGame();return;}if(!g.roundOver||$('continue').disabled)return;if(g.step+1>=g.schedule.length)void finishGame();else{g.step++;void nextWord();}});
$('pause').addEventListener('click',()=>{if(g.phase==='paused')void resumeGame();else void pauseGame();});
$('repeat').addEventListener('click',async()=>{if($('repeat').disabled||['setup','finished'].includes(g.phase))return;const token=++action,text=spoken;cancelSpeech();void audio.unlock();if(await speak(text,token)){if(!g.roundOver)await beginInput(token);else{g.phase='resolved';controls();}}});
$('restart').addEventListener('click',async()=>{await pauseGame('Yeni yarışma için onay bekleniyor.');if(window.confirm('Mevcut yarışma sonlandırılsın mı?')){progress.write(null);void showSetup();}});
$('play-again').addEventListener('click',()=>void showSetup());
$('sound').addEventListener('click',()=>{sound=!sound;audio.enabled=sound;audio.update();$('sound').textContent=sound?'Ses açık':'Ses kapalı';$('sound').setAttribute('aria-pressed',String(sound));if(!sound)cancelSpeech();else void audio.unlock();});
for(const name of ['voice','music','effects'])$(`${name}-volume`).addEventListener('input',event=>{const value=Number(event.target.value);$(`${name}-value`).textContent=`${value}%`;audio.setVolumes({[name]:value/100});if(name==='voice'&&utterance)utterance.volume=value/100;});
$('voice-choice').addEventListener('change',()=>voiceName=$('voice-choice').value);
function openDialog(id){if(!$('game').hidden)void pauseGame('Ayarlar açık. Kapatınca oyuna devam edebilirsin.');$(id).showModal();}
$('rules-open').addEventListener('click',()=>openDialog('rules'));$('audio-open').addEventListener('click',()=>{void audio.unlock();voicesRefresh();openDialog('audio-dialog');});$('graphics-open').addEventListener('click',()=>openDialog('graphics-dialog'));document.querySelectorAll('[data-close]').forEach(button=>button.addEventListener('click',()=>button.closest('dialog').close()));
$('graphics').addEventListener('change',()=>{studio?.setQuality($('graphics').value);updateMetrics();});
$('fullscreen').addEventListener('click',async()=>{try{if(document.fullscreenElement)await document.exitFullscreen();else if(document.documentElement.requestFullscreen)await document.documentElement.requestFullscreen();else document.body.classList.toggle('full-view');}catch{document.body.classList.toggle('full-view');}if(!document.fullscreenElement)$('fullscreen').textContent=document.body.classList.contains('full-view')?'Normal görünüm':'Tam ekran';});
document.addEventListener('fullscreenchange',()=>{document.body.classList.toggle('full-view',!!document.fullscreenElement);$('fullscreen').textContent=document.fullscreenElement?'Tam ekrandan çık':'Tam ekran';});
$('remember').addEventListener('change',()=>{progress.consent($('remember').checked);setupRecords();});$('resume-saved').addEventListener('click',()=>{void audio.unlock();restore(progress.saved);});$('clear-save').addEventListener('click',()=>{progress.clear();setupRecords();});
document.addEventListener('visibilitychange',()=>{if(document.hidden&&!$('game').hidden)void pauseGame('Sekme değiştiği için oyun duraklatıldı.');audio.update();});
window.addEventListener('offline',()=>{$('connection').hidden=false;});window.addEventListener('online',()=>{$('connection').hidden=true;});
window.addEventListener('beforeunload',event=>{if(!['setup','finished'].includes(g.phase)){pauseClock();save();event.preventDefault();event.returnValue='';}});
window.addEventListener('pagehide',()=>{action++;cancelPending();cancelSpeech();pauseClock();save();void stopMic();audio.dispose();studio?.dispose();});
function updateMetrics(){const metrics=studio?.getMetrics();if(!metrics)return;$('quality-badge').textContent=metrics.mode==='webgl'?'3B stüdyo':'Hafif stüdyo';$('performance-info').textContent=`${metrics.mode==='webgl'?'WebGL 2':'Hafif Canvas'} · ${Math.round(metrics.fps||0)} kare/sn · ${metrics.quality||$('graphics').value} kalite. Grafikler yalnız oyun sayfasında yüklenir.`;}
void import('./studio.js?v=2').then(async({Studio})=>{studio=new Studio($('studio-setup'),{quality:'auto'});await studio.init();if(!$('game').hidden)studio.moveTo($('studio-play'));stage();updateMetrics();$('studio-setup').querySelector('.studio-loading')?.remove();}).catch(()=>{$('studio-setup').innerHTML='<img src="/games/harfzade/host.webp" alt="Özgün HARFZADE sunucusu" style="width:100%;height:100%;object-fit:contain">';$('quality-badge').textContent='Sade stüdyo';});
setInterval(()=>{if(!document.hidden)updateMetrics();},5000);
synth?.addEventListener('voiceschanged',voicesRefresh);voicesRefresh();setupRecords();
if(!Speech){$('input-mode').value='keyboard';$('privacy').textContent='Bu tarayıcı ses tanımayı desteklemiyor. Klavyeyle oynayabilirsiniz. Sesli oyun için Android Chrome veya destekleyen iPhone Safari deneyin. Site ses kaydı tutmaz.';}
if(!navigator.onLine)$('connection').hidden=false;
