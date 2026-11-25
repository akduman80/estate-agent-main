export const normalize = value => String(value).normalize('NFC').toLocaleUpperCase('tr-TR').replace(/[ÂÎÛ]/g, c => ({Â:'A',Î:'İ',Û:'U'})[c]).replace(/[^ABCÇDEFGĞHIİJKLMNOÖPRSŞTUÜVYZ]/g, '');
export function evaluate(guess, answer) {
  const marks = Array(answer.length).fill('absent'), remaining = {};
  [...answer].forEach((letter, i) => { if (guess[i] === letter) marks[i] = 'correct'; else remaining[letter] = (remaining[letter] || 0) + 1; });
  [...guess].forEach((letter, i) => { if (marks[i] !== 'correct' && remaining[letter] > 0) { marks[i] = 'present'; remaining[letter]--; } });
  return marks;
}
export const points = (length, attempts, hints, final) => Math.max(50, length * 100 - (attempts - 1) * 50 - hints * 100) * (final ? 2 : 1);
export const MODES = {classic:'Klasik yarışma',family:'Aile yarışması',quick:'Hızlı oyun',practice:'Antrenman',final:'Final mücadelesi'};
export function plan(count, mode='classic') {
  const lengths=mode==='quick'?[4,5,7]:mode==='final'?[7]:[4,5,6,7];
  return lengths.flatMap((length,round)=>Array.from({length:count},(_,team)=>({length,team,final:length===7,round:round+1})));
}
export function award({length,attempts,hints,final,remaining=0,duration=30000,streak=1,risk=false,practice=false}) {
  const base=points(length,attempts,hints,final);
  const time=practice?0:Math.min(50,Math.max(0,Math.floor(remaining/Math.max(1,duration)*50)));
  const series=Math.min(200,Math.max(0,streak-1)*50);
  const riskBonus=risk?Math.floor(base/2):0;
  return {base,time,series,risk:riskBonus,total:base+time+series+riskBonus};
}
export function validateGuess(raw,length,accepted) {
  const word=normalize(raw);
  if(word.length!==length)return {valid:false,word,reason:`Tam ${length} harfli bir kelime gerekli.`};
  if(!accepted.has(word))return {valid:false,word,reason:'Bu kelime yerel sözlükte bulunamadı. Tahmin hakkınız korunuyor; algılanan kelimeyi düzeltebilirsiniz.'};
  return {valid:true,word};
}
export function transcriptWord(text, length) {
  const words = String(text).trim().split(/\s+/).map(normalize).filter(Boolean);
  if (words.length === 1 && words[0].length === length) return words[0];
  if (words.length === length && words.every(w => w.length === 1)) return words.join('');
  const candidates = words.filter(w => w.length === length);
  return candidates.length === 1 ? candidates[0] : null;
}
export function drawWord(words, used) {
  const available = words.filter(w => !used.has(w));
  if (!available.length) throw new Error('Bu uzunluktaki kelimeler tamamlandı. Yeni yarışma başlatın.');
  const random = new Uint32Array(1); crypto.getRandomValues(random);
  const word = available[random[0] % available.length]; used.add(word); return word;
}
