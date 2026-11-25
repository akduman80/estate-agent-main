import test from 'node:test';
import assert from 'node:assert/strict';
import {normalize,evaluate,points,plan,transcriptWord,drawWord,award,validateGuess} from '../public/games/harfzade/core.js';
import {answerPools} from '../public/games/harfzade/answers.js';
import {acceptedWords} from '../public/games/harfzade/dictionary.js';
const words=answerPools.normal;
test('Türkçe normalizasyon, ı/i ve aksanlar',()=>{assert.equal(normalize('  ılık! '),'ILIK');assert.equal(normalize('çiğdeM'),'ÇİĞDEM');assert.equal(normalize('hâlâ'),'HALA');assert.equal(normalize('i\u0307'), 'İ');});
test('Tekrarlı harfler gerçek harf sayısını aşmaz',()=>{
  assert.deepEqual(evaluate('KAZAK','KABAK'),['correct','correct','absent','correct','correct']);
  assert.deepEqual(evaluate('AAAA','BACA'),['absent','correct','absent','correct']);
  assert.deepEqual(evaluate('ANAN','NANE'),['present','present','absent','present']);
});
test('Puanlar, ipucu, final ve alt sınır',()=>{assert.equal(points(4,1,0,false),400);assert.equal(points(5,3,1,false),300);assert.equal(points(6,6,4,true),100);assert.equal(points(6,1,0,true),1200);});
test('Her modda takımlar aynı uzunlukta ve eşit sayıda oynar; final 7 harftir',()=>{for(const mode of ['classic','family','quick','practice','final'])for(const count of [1,2,3]){const turns=plan(count,mode);for(let i=1;i<count;i++)assert.deepEqual(turns.filter(t=>t.team===i).map(t=>[t.length,t.final]),turns.filter(t=>t.team===0).map(t=>[t.length,t.final]));assert.ok(turns.filter(t=>t.final).every(t=>t.length===7));assert.equal(turns.length,count*(mode==='final'?1:mode==='quick'?3:4));}});
test('Ses sonucu tek kelime veya harf harf çözümlenir; belirsiz sonuç gönderilmez',()=>{assert.equal(transcriptWord('çilek.',5),'ÇİLEK');assert.equal(transcriptWord('ç i l e k',5),'ÇİLEK');assert.equal(transcriptWord('tahminim çilek',5),'ÇİLEK');assert.equal(transcriptWord('çilek kitap',5),null);assert.equal(transcriptWord('bence çilek',5),null);assert.equal(transcriptWord('üzüm',5),null);});
test('Havuz uzunluk ve alfabe kontrolü, çekilişte tekrar yok',()=>{for(const [length,pool]of Object.entries(words)){assert.ok(pool.length>=100);assert.equal(new Set(pool).size,pool.length);pool.forEach(word=>{assert.equal(word.length,+length,word);assert.match(word,/^[ABCÇDEFGĞHIİJKLMNOÖPRSŞTUÜVYZ]+$/u,word);assert.equal(normalize(word),word);});const used=new Set();for(let i=0;i<pool.length;i++)drawWord(pool,used);assert.equal(used.size,pool.length);assert.throws(()=>drawWord(pool,used));}});
test('Bonuslar ve risk kuralları sınırları aşmaz',()=>{assert.deepEqual(award({length:4,attempts:1,hints:0,final:false,remaining:15000,duration:30000,streak:2,risk:true}),{base:400,time:25,series:50,risk:200,total:675});assert.equal(award({length:7,attempts:1,hints:0,final:true,remaining:999999,duration:30000,streak:99}).total,1650);assert.equal(award({length:4,attempts:1,hints:0,final:false,remaining:30000,practice:true}).time,0);});
test('Kabul sözlüğü cevap havuzundan geniş; anlamsız giriş hak tüketmeden reddedilir',()=>{const allowed=new Set(acceptedWords[5]);assert.ok(allowed.size>words[5].length);assert.equal(validateGuess('zzzzz',5,allowed).valid,false);assert.equal(validateGuess('çilek',5,allowed).valid,true);assert.equal(validateGuess('çile',5,allowed).valid,false);});
