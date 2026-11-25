import test from 'node:test';
import assert from 'node:assert/strict';
import {acceptedWords} from '../public/games/harfzade/dictionary.js';
import {answerPools} from '../public/games/harfzade/answers.js';
const alphabet=/^[ABCÇDEFGĞHIİJKLMNOÖPRSŞTUÜVYZ]+$/u;
test('Every accepted guess has the declared length and Turkish alphabet; no duplicates',()=>{
 for(const [length,list]of Object.entries(acceptedWords)){
  assert.equal(new Set(list).size,list.length);
  assert.ok(list.length>1000);
  list.forEach(word=>{assert.equal(word.length,+length,word);assert.match(word,alphabet);assert.equal(word.normalize('NFC'),word);});
 }
});
test('Each difficulty/length has at least 100 unique answers accepted by the dictionary',()=>{
 for(const [level,pools]of Object.entries(answerPools))for(const length of [4,5,6,7]){
  const pool=pools[length],allowed=new Set(acceptedWords[length]);
  assert.ok(pool.length>=100,level+' '+length);
  assert.equal(new Set(pool).size,pool.length);
  pool.forEach(word=>{assert.equal(word.length,length,word);assert.ok(allowed.has(word),word);});
 }
});
test('Difficulty partitions do not repeat answers and support fair three-team play',()=>{
 for(const length of [4,5,6,7]){
  const all=Object.values(answerPools).flatMap(p=>p[length]);
  assert.equal(new Set(all).size,all.length);
  for(const pools of Object.values(answerPools))assert.ok(pools[length].length>=3*4);
 }
});
test('Common productive forms are not rejected because only root dictionary entries were available',()=>{
 for(const word of ['ATLI','ÜNLÜ','ÇİÇEKÇİ','KONUŞMA','EVLER','İYİLİK','EŞİTLİK','İSİMLER','GÜNEŞLİ','NAZİK'])assert.ok(acceptedWords[word.length].includes(word),word);
});
test('Editorial family filter excludes selected vulgar, adult, drug, graphic and branded entries',()=>{
 for(const word of ['PENİS','VAJİNA','KOKAİN','EROİN','TABANCA','İDAM','NESKAFE','JAKUZİ','APTAL'])assert.equal(acceptedWords[word.length]?.includes(word)||false,false,word);
});
