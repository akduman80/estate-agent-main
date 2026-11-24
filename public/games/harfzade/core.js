export const normalize = value => String(value).normalize('NFC').toLocaleUpperCase('tr-TR').replace(/[ÂÎÛ]/g, c => ({Â:'A',Î:'İ',Û:'U'})[c]).replace(/[^ABCÇDEFGĞHIİJKLMNOÖPRSŞTUÜVYZ]/g, '');
export function evaluate(guess, answer) {
  const marks = Array(answer.length).fill('absent'), remaining = {};
  [...answer].forEach((letter, i) => { if (guess[i] === letter) marks[i] = 'correct'; else remaining[letter] = (remaining[letter] || 0) + 1; });
  [...guess].forEach((letter, i) => { if (marks[i] !== 'correct' && remaining[letter] > 0) { marks[i] = 'present'; remaining[letter]--; } });
  return marks;
}
export const points = (length, attempts, hints, final) => Math.max(50, length * 100 - (attempts - 1) * 50 - hints * 100) * (final ? 2 : 1);
export const plan = count => [4,5,6,6].flatMap((length, round) => Array.from({length:count}, (_, team) => ({length,team,final:round===3,round:round+1})));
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
