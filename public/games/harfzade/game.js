import {normalize,evaluate,points,plan,transcriptWord,drawWord} from './core.js';
import {words} from './words.js';

const $ = id => document.getElementById(id);
const Speech = window.SpeechRecognition || window.webkitSpeechRecognition;
const synth = window.speechSynthesis;
const errors = {
  'not-allowed':'Mikrofon izni verilmedi. Adres çubuğundaki site izinlerinden mikrofonu açın; sonra Mikrofonu aç düğmesine dokunun.',
  'service-not-allowed':'Tarayıcının ses tanıma hizmetine izin verilmiyor. Chrome veya Safari ile deneyin; klavyeyle devam edebilirsiniz.',
  'audio-capture':'Mikrofona erişilemiyor. Başka uygulamalardaki mikrofon kullanımını kapatıp tekrar deneyin.',
  'network':'Ses tanıma bağlantısı kurulamadı. İnternetinizi kontrol edip Mikrofonu aç düğmesine dokunun.',
  'no-speech':'Ses duyulmadı. Mikrofonu açıp tek bir kelimeyi net söyleyin.',
  'language-not-supported':'Bu cihazda Türkçe ses tanıma kullanılamıyor. Klavyeyle devam edebilirsiniz.',
  'aborted':'Dinleme durdu. Devam etmek için Mikrofonu aç düğmesine dokunun.'
};
let sound = true, mode = 'voice', phase = 'setup', teams = [], schedule = [], step = 0;
let answer = '', guesses = [], hints = new Map(), used = new Set(), seconds = 30, remaining = 30000;
let clock = null, deadline = 0, recognizer = null, request = 0, action = 0, spoken = '', utterance = null, finishSpeech = null;
let autoRetries = 0, hintCount = 0, roundOver = false, pausedFrom = null;

function status(message, listening = false) { $('mic-status').textContent = message; $('mic-status').classList.toggle('listening',listening); }
function setMessage(message) { spoken = message; $('message').textContent = message; }
function pauseClock() {
  if (clock !== null) { remaining = Math.max(0,deadline - performance.now()); clearInterval(clock); clock = null; }
  drawClock();
}
function drawClock() {
  $('timer').textContent = roundOver ? '—' : String(Math.ceil(remaining/1000));
  $('timer').classList.toggle('urgent',remaining <= 5000 && !roundOver);
  $('timer').setAttribute('aria-label',`Kalan tahmin süresi: ${Math.ceil(remaining/1000)} saniye`);
}
function startClock() {
  if (clock !== null || roundOver) return;
  deadline = performance.now()+remaining;
  clock = setInterval(() => {
    remaining = Math.max(0,deadline-performance.now()); drawClock();
    if (!remaining) { pauseClock(); void timedOut(); }
  },120);
}
async function stopMic() {
  request++;
  $('mic-status').classList.remove('listening');
  const active = recognizer; recognizer = null;
  pauseClock();
  if (!active) return true;
  return new Promise(resolve => {
    let done = false;
    const finish = result => { if (done) return; done = true; clearTimeout(timeout); active.onstart=active.onresult=active.onerror=active.onend=null; resolve(result); };
    const timeout = setTimeout(() => finish(false),1500);
    active.onstart = active.onresult = active.onerror = null;
    active.onend = () => finish(true);
    try { active.abort(); } catch { finish(true); }
  });
}
function cancelSpeech() {
  synth?.cancel(); finishSpeech?.(false); finishSpeech = null; utterance = null;
  $('host-avatar').classList.remove('speaking');
}
async function speak(message, token, caption=message) {
  setMessage(message); $('message').textContent=caption; phase='speaking'; status('Sunucu konuşuyor. Mikrofon kapalı; süre duraklatıldı.'); controls();
  const stopped = await stopMic();
  if (token !== action || document.hidden) return false;
  if (!stopped) { status('Mikrofonun kapanması bekleniyor. Ses çakışmasını önlemek için sunucu metinle devam ediyor.'); return true; }
  cancelSpeech();
  if (!sound || !synth || !window.SpeechSynthesisUtterance) return true;
  $('host-state').textContent='Konuşuyor'; $('host-avatar').classList.add('speaking');
  const ok = await new Promise(resolve => {
    let done = false;
    const finish = value => { if(done)return; done=true; clearTimeout(watchdog); finishSpeech=null; utterance=null; resolve(value); };
    finishSpeech=finish;
    utterance = new SpeechSynthesisUtterance(message);
    utterance.lang='tr-TR'; utterance.rate=.98; utterance.pitch=1;
    const voices = synth.getVoices().filter(v=>v.lang.toLowerCase().startsWith('tr'));
    const preferred = voices.find(v=>/natural|online|google|emel/i.test(v.name)) || voices[0];
    if(preferred) utterance.voice=preferred;
    utterance.onend=()=>finish(true);
    utterance.onerror=()=>finish(false);
    const watchdog=setTimeout(()=>{synth.cancel();finish(false);},Math.max(14000,message.length*110));
    try { synth.resume(); synth.speak(utterance); } catch { finish(false); }
  });
  $('host-avatar').classList.remove('speaking'); $('host-state').textContent='Hazır';
  // Kapanış yankısının tanınmaması için ses bittikten sonra kısa bekleme.
  await new Promise(resolve=>setTimeout(resolve,300));
  if (!ok && sound) status('Sunucu sesi bu cihazda başlatılamadı. Metni okuyabilir veya Sunucuyu tekrar dinle düğmesine dokunabilirsiniz.');
  return token===action && !document.hidden;
}
function controls() {
  const canType = !roundOver && ['keyboard','listening','waiting'].includes(phase);
  $('guess').disabled=!canType; $('submit').disabled=!canType;
  $('mic').disabled=roundOver || ['speaking','checking','paused'].includes(phase);
  $('keyboard').disabled=roundOver || ['speaking','checking','paused'].includes(phase);
  $('hint').disabled=roundOver || !canType || hints.size>=answer.length-1;
  $('hint').querySelector('small').textContent=schedule[step]?.final?'−200':'−100';
  $('mic').textContent=phase==='listening'?'Dinleniyor…':'Mikrofonu aç';
  $('repeat').disabled=['checking','paused'].includes(phase);
  $('continue').disabled=['speaking','checking'].includes(phase);
  $('host-state').textContent=phase==='speaking'?'Konuşuyor':phase==='listening'?'Seni dinliyor':'Hazır';
}
function renderScores(container) {
  container.replaceChildren(...teams.map((team,i)=>{
    const item=document.createElement('div');item.className='score'+(container.id==='scores'&&schedule[step]?.team===i?' active':'');
    const name=document.createElement('span');name.className='score-name';name.textContent=team.name;
    const score=document.createElement('strong');score.textContent=team.score; item.append(name,score);return item;
  }));
}
function renderBoard(preview='') {
  $('board').style.setProperty('--letters',answer.length);
  $('board').replaceChildren(...Array.from({length:6},(_,row)=>{
    const element=document.createElement('div');element.className='row'+(row===guesses.length&&!roundOver?' active':'');
    const guess=guesses[row];
    for(let col=0;col<answer.length;col++) {
      const tile=document.createElement('span');tile.className='tile';
      const value=guess?.word[col] || (row===guesses.length ? (preview[col] || hints.get(col) || '') : '');
      tile.textContent=value;
      if(guess)tile.classList.add(guess.marks[col]);else if(row===guesses.length&&hints.has(col)&&!preview[col])tile.classList.add('ghost');
      tile.setAttribute('aria-label',`Tahmin ${row+1}, harf ${col+1}: ${value||'boş'}${guess?', '+({correct:'doğru yerde',present:'başka yerde',absent:'kelimede yok'})[guess.marks[col]]:''}`);
      element.append(tile);
    }
    return element;
  }));
  $('clues').textContent=[...answer].map((letter,index)=>hints.has(index)?letter:'·').join(' ');
}
async function beginInput(token=action) {
  if(token!==action || roundOver || document.hidden || phase==='paused')return;
  if(mode==='keyboard') {
    phase='keyboard';controls();status('Klavye hazır. Kelimeni yazıp Gönder’e veya Enter’a bas.');startClock();return;
  }
  await startMic(token);
}
async function startMic(token=action) {
  if(token!==action || roundOver || document.hidden)return;
  if(recognizer)return;
  pauseClock();
  if(synth?.speaking || synth?.pending) {phase='waiting';status('Sunucunun konuşması bitince Mikrofonu aç düğmesine dokunun.');controls();return;}
  if(!isSecureContext) {phase='waiting';status('Mikrofon için güvenli HTTPS bağlantısı gerekli. Klavyeyle devam edebilirsiniz.');controls();return;}
  if(!Speech) {phase='waiting';status('Bu tarayıcı ses tanımayı desteklemiyor. Android’de Chrome, iPhone’da Safari deneyin veya klavyeyle oynayın.');controls();return;}
  phase='waiting';controls();status('Mikrofon bekleniyor… İzin sorulursa izin verin. Süre henüz başlamadı.');
  const mic=new Speech(), id=++request;recognizer=mic;
  mic.lang='tr-TR';mic.continuous=false;mic.interimResults=true;mic.maxAlternatives=3;
  let completed=false, hadError=false, started=false;
  const current=()=>id===request&&token===action&&recognizer===mic&&!roundOver;
  const watchdog=setTimeout(()=>{if(!current()||started)return;void stopMic().then(()=>{if(token!==action)return;phase='waiting';status('Mikrofon otomatik açılamadı. Mikrofonu aç düğmesine bir kez dokunun veya klavyeyi seçin.');controls();});},9000);
  mic.onstart=()=>{clearTimeout(watchdog);if(!current()){try{mic.abort();}catch{}return;}started=true;phase='listening';status('Mikrofon açık. Tek bir kelime söyle.',true);controls();startClock();};
  mic.onresult=event=>{
    if(!current()||completed||phase!=='listening')return;
    for(let i=event.resultIndex;i<event.results.length;i++) {
      const result=event.results[i];
      const candidate=transcriptWord(result[0]?.transcript||'',answer.length);
      $('guess').value=candidate||normalize(result[0]?.transcript||'').slice(0,answer.length);renderBoard($('guess').value);
      if(!result.isFinal)continue;
      let final=candidate;
      // Yalnız birinci tanıma veya tek tek söylenen harfler kullanılır; yanıtı tahmin etmek için alternatif seçilmez.
      if(!final){status(`${answer.length} harfli tek bir kelime söyleyin. Algılanan: ${String(result[0]?.transcript||'').slice(0,70)}`);return;}
      if(guesses.some(g=>g.word===final)){status('Bu kelimeyi zaten denedin. Başka bir tahmin söyle.');return;}
      completed=true;void submitGuess(final);return;
    }
  };
  mic.onerror=event=>{clearTimeout(watchdog);if(!current())return;hadError=true;pauseClock();phase='waiting';status(errors[event.error]||'Ses tanıma durdu. Mikrofonu yeniden açın veya klavyeyle devam edin.');controls();};
  mic.onend=()=>{
    clearTimeout(watchdog);if(!current())return;recognizer=null;pauseClock();
    if(completed)return;
    phase='waiting';controls();
    if(!hadError && autoRetries<2) {autoRetries++;status('Dinleme yenileniyor… Kalan süreniz korunuyor.');setTimeout(()=>{if(token===action&&phase==='waiting'&&mode==='voice')void startMic(token);},350);}
    else if(!hadError)status('Dinleme sona erdi. Mikrofonu aç düğmesine dokunun; kalan süreniz korunur.');
  };
  try{mic.start();}catch{clearTimeout(watchdog);recognizer=null;phase='waiting';status('Mikrofon başlatılamadı. Mikrofonu aç düğmesine dokunun veya klavyeyi seçin.');controls();}
}
async function submitGuess(raw) {
  if(roundOver||!['listening','keyboard','waiting'].includes(phase))return;
  const word=normalize(raw);
  if(word.length!==answer.length){status(`Tam ${answer.length} harfli bir kelime gerekli. Tahmin hakkı kullanılmadı.`);return;}
  if(guesses.some(g=>g.word===word)){status('Bu kelimeyi zaten denedin. Başka bir tahmin söyle.');return;}
  phase='checking';controls();const token=++action;await stopMic();if(token!==action)return;
  guesses.push({word,marks:evaluate(word,answer)});$('guess').value='';remaining=seconds*1000;autoRetries=0;renderBoard();drawClock();
  if(word===answer){
    const gained=points(answer.length,guesses.length,hintCount,schedule[step].final);teams[schedule[step].team].score+=gained;
    renderScores($('scores'));await resolveRound(`Harika! Doğru kelime ${answer.toLocaleLowerCase('tr-TR')}. ${gained} puan kazandınız.`,token);return;
  }
  if(guesses.length>=6){await resolveRound(`Tahmin hakları tamamlandı. Kelime ${answer.toLocaleLowerCase('tr-TR')} idi. Bu kelimeden puan kazanılamadı.`,token);return;}
  const exact=guesses.at(-1).marks.filter(m=>m==='correct').length;
  if(await speak(`Bu tahmin doğru değil. ${exact} harf doğru yerde. Yeni bir ${answer.length} harfli kelime söyle.`,token))await beginInput(token);
}
async function timedOut() {
  if(roundOver||!['listening','keyboard'].includes(phase))return;
  phase='checking';const token=++action;controls();await stopMic();if(token!==action)return;
  guesses.push({word:'—'.repeat(answer.length),marks:Array(answer.length).fill('absent')});$('guess').value='';remaining=seconds*1000;autoRetries=0;renderBoard();drawClock();
  if(guesses.length>=6){await resolveRound(`Süre ve tahmin hakları bitti. Kelime ${answer.toLocaleLowerCase('tr-TR')} idi.`,token);return;}
  if(await speak('Bu tahminin süresi doldu. Bir hakkınız kullanıldı. Yeni tahmininizi bekliyorum.',token))await beginInput(token);
}
async function resolveRound(message,token) {
  roundOver=true;phase='resolved';pauseClock();renderBoard();controls();
  $('continue').hidden=false;$('continue').textContent=step===schedule.length-1?'Sonuçları gör':'Sıradaki kelime';
  await speak(message,token);
  if(token===action){phase='resolved';status('Bu kelime tamamlandı. Hazır olduğunda devam et.');controls();}
}
async function nextWord(welcome=false) {
  const token=++action;cancelSpeech();await stopMic();
  if(token!==action)return;
  roundOver=false;guesses=[];hintCount=0;autoRetries=0;hints=new Map();remaining=seconds*1000;$('continue').hidden=true;$('guess').value='';
  const turn=schedule[step];answer=drawWord(words[turn.length],used);hints.set(0,answer[0]);
  $('round-label').textContent=turn.final?'FİNAL · ÇİFT PUAN':`${turn.round}. TUR · ${step+1} / ${schedule.length} KELİME`;
  $('turn-label').textContent=teams[turn.team].name;$('word-info').textContent=`${answer.length} harf · 6 tahmin`;$('guess').maxLength=answer.length;
  renderScores($('scores'));renderBoard();drawClock();
  const introduction=welcome?'HARFZADE’ye hoş geldiniz! Altı tahmin hakkınız var. Yeşil harf doğru yerde, sarı harf başka yerde. İlk harf benden, kelime sizden. ':'';
  const message=`${introduction}${turn.final?'Final etabı, puanlar iki kat! ':''}Sıra ${teams[turn.team].name} takımında. Kelimemiz ${answer.length} harfli. İlk harfi ${answer[0]}. Tahmininizi söyleyin.`;
  const caption=`${turn.final?'Final · ':''}${teams[turn.team].name}: ${answer.length} harf, ilk harf ${answer[0]}. Tahminini söyle.`;
  if(await speak(message,token,caption))await beginInput(token);
}
async function finishGame() {
  const token=++action;roundOver=true;pauseClock();await stopMic();cancelSpeech();phase='finished';
  $('game').hidden=true;$('winner').hidden=false;renderScores($('final-scores'));
  const highest=Math.max(...teams.map(t=>t.score)), winners=teams.filter(t=>t.score===highest);
  const title=teams.length===1?'Kelime sahnesi senin!':winners.length>1?'Zirveyi paylaştınız!':`Tebrikler, ${winners[0].name}!`;
  $('winner-title').textContent=title;
  $('winner-copy').textContent=teams.length===1?`Yarışmayı ${highest} puanla tamamladın. Yeni kelimeler seni bekliyor.`:`${winners.map(t=>t.name).join(' ve ')} ${highest} puanla ${winners.length>1?'birinciliği paylaştı':'kazandı'}.`;
  await speak(`${title} ${$('winner-copy').textContent}`,token);if(token===action)phase='finished';
}
async function showSetup() {
  action++;cancelSpeech();await stopMic();phase='setup';roundOver=true;
  $('setup').hidden=false;$('game').hidden=true;$('winner').hidden=true;$('continue').hidden=true;
}
async function pauseGame(reason) {
  if(['setup','finished','paused'].includes(phase))return;
  pausedFrom=roundOver?'resolved':'playing';action++;phase='paused';cancelSpeech();await stopMic();
  setMessage(reason);status('Oyun duraklatıldı. Süreniz korunuyor.');$('continue').textContent='Oyuna devam et';$('continue').hidden=false;controls();
}
function updateNames() {
  const count=Number(new FormData($('settings')).get('teams'));
  [...$('team-names').children].forEach((label,i)=>{label.hidden=i>=count;if(i===0)label.firstChild.textContent=count===1?'Yarışmacı adı':'1. takım adı';});
}
$('settings').addEventListener('change',updateNames);
$('settings').addEventListener('submit',event=>{
  event.preventDefault();const data=new FormData(event.currentTarget),count=Number(data.get('teams'));
  teams=Array.from({length:count},(_,i)=>({name:String(data.get(`team${i+1}`)||'').trim().slice(0,24)||(count===1?'Kelime ustası':`${i+1}. takım`),score:0}));
  schedule=plan(count);step=0;used=new Set();seconds=Number($('duration').value);mode=$('input-mode').value;
  $('setup').hidden=true;$('winner').hidden=true;$('game').hidden=false;void nextWord(true);
});
$('guess').addEventListener('input',()=>{const value=normalize($('guess').value).slice(0,answer.length);$('guess').value=value;renderBoard(value);});
$('guess-form').addEventListener('submit',event=>{event.preventDefault();void submitGuess($('guess').value);});
$('mic').addEventListener('click',()=>{if(roundOver||['speaking','checking','paused'].includes(phase))return;mode='voice';autoRetries=0;void startMic();});
$('keyboard').addEventListener('click',async()=>{if(roundOver||['speaking','checking','paused'].includes(phase))return;mode='keyboard';const token=++action;await stopMic();if(token!==action)return;phase='keyboard';controls();status('Klavye hazır. Tahminini yaz.');$('guess').focus();startClock();});
$('hint').addEventListener('click',async()=>{
  if(roundOver||!['keyboard','listening','waiting'].includes(phase)||hints.size>=answer.length-1)return;
  const token=++action;phase='checking';controls();await stopMic();if(token!==action)return;
  const index=[...answer].findIndex((_,i)=>!hints.has(i));hints.set(index,answer[index]);hintCount++;renderBoard($('guess').value);
  if(await speak(`İpucu: ${index+1}. harf ${answer[index]}. Bu ipucu ${schedule[step].final?200:100} puan azaltır.`,token))await beginInput(token);
});
$('continue').addEventListener('click',()=>{
  if(phase==='paused') {const previous=pausedFrom;phase=previous==='resolved'?'resolved':'waiting';$('continue').hidden=previous!=='resolved';if(previous==='resolved'){$('continue').textContent=step===schedule.length-1?'Sonuçları gör':'Sıradaki kelime';controls();}else{setMessage('Devam ediyoruz. Tahminini bekliyorum.');void beginInput();}return;}
  if(!roundOver||phase==='speaking')return;
  if(step+1>=schedule.length)void finishGame();else{step++;void nextWord();}
});
$('repeat').addEventListener('click',async()=>{
  if(['checking','paused','setup','finished'].includes(phase))return;
  const token=++action,message=spoken;cancelSpeech();
  if(await speak(message,token)){if(!roundOver)await beginInput(token);else{phase='resolved';controls();}}
});
$('restart').addEventListener('click',()=>{void pauseGame('Yeni yarışma için onayınızı bekliyorum.');if(window.confirm('Mevcut yarışmanın puanları silinsin ve başlangıca dönülsün mü?'))void showSetup();});
$('play-again').addEventListener('click',()=>void showSetup());
$('sound').addEventListener('click',()=>{sound=!sound;$('sound').textContent=sound?'Ses açık':'Ses kapalı';$('sound').setAttribute('aria-pressed',String(sound));if(!sound)cancelSpeech();});
$('rules-open').addEventListener('click',()=>{if(!$('game').hidden)void pauseGame('Kurallar açık. Kapatınca Oyuna devam et düğmesine dokunun.');$('rules').showModal();});
$('rules-close').addEventListener('click',()=>$('rules').close());
document.addEventListener('visibilitychange',()=>{if(document.hidden&&!$('game').hidden)void pauseGame('Sekme değiştiği için yarışma duraklatıldı. Devam etmeye hazır mısınız?');});
window.addEventListener('pagehide',()=>{action++;cancelSpeech();void stopMic();});
synth?.getVoices();
if(!Speech){$('input-mode').value='keyboard';$('privacy').textContent='Bu tarayıcı ses tanımayı desteklemiyor. Klavye ile oynayabilirsiniz. Sesli oyun için Android’de Chrome veya iPhone’da Safari deneyin. Site ses kaydı veya kişisel veri saklamaz.';}
