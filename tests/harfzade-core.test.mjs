import test from 'node:test';
import assert from 'node:assert/strict';
import {normalize,evaluate,points,plan,transcriptWord,drawWord} from '../public/games/harfzade/core.mjs';
import {words} from '../public/games/harfzade/words.mjs';
test('Türkçe normalizasyon, ı/i ve aksanlar',()=>{assert.equal(normalize('  ılık! '),'ILIK');assert.equal(normalize('çiğdeM'),'ÇİĞDEM');assert.equal(normalize('hâlâ'),'HALA');assert.equal(normalize('i\u0307'), 'İ');});
test('Tekrarlı harfler gerçek harf sayısını aşmaz',()=>{
  assert.deepEqual(evaluate('KAZAK','KABAK'),['correct','correct','absent','correct','correct']);
  assert.deepEqual(evaluate('AAAA','BACA'),['absent','correct','absent','correct']);
  assert.deepEqual(evaluate('ANAN','NANE'),['present','present','absent','present']);
});
test('Puanlar, ipucu, final ve alt sınır',()=>{assert.equal(points(4,1,0,false),400);assert.equal(points(5,3,1,false),300);assert.equal(points(6,6,4,true),100);assert.equal(points(6,1,0,true),1200);});
test('Her takım her uzunlukta ve finalde eşit oynar',()=>{for(const count of [1,2,3]){const turns=plan(count);assert.equal(turns.length,count*4);for(let i=0;i<count;i++)assert.deepEqual(turns.filter(t=>t.team===i).map(t=>[t.length,t.final]),[[4,false],[5,false],[6,false],[6,true]]);}});
test('Ses sonucu tek kelime veya harf harf çözümlenir; belirsiz sonuç gönderilmez',()=>{assert.equal(transcriptWord('çilek.',5),'ÇİLEK');assert.equal(transcriptWord('ç i l e k',5),'ÇİLEK');assert.equal(transcriptWord('tahminim çilek',5),'ÇİLEK');assert.equal(transcriptWord('çilek kitap',5),null);assert.equal(transcriptWord('bence çilek',5),null);assert.equal(transcriptWord('üzüm',5),null);});
test('Havuz uzunluk ve alfabe kontrolü, çekilişte tekrar yok',()=>{for(const [length,pool]of Object.entries(words)){assert.ok(pool.length>=100);assert.equal(new Set(pool).size,pool.length);pool.forEach(word=>{assert.equal(word.length,+length,word);assert.match(word,/^[ABCÇDEFGĞHIİJKLMNOÖPRSŞTUÜVYZ]+$/u,word);assert.equal(normalize(word),word);});const used=new Set();for(let i=0;i<pool.length;i++)drawWord(pool,used);assert.equal(used.size,pool.length);assert.throws(()=>drawWord(pool,used));}});
