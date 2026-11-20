// Convert the original Imagegen theme art to local WebP and compose a distinct, dated visual for each occasion.
// Usage: node scripts/generate-gift-showcase.mjs <canvas-module-dir> <source-png-dir> <occasion-json>
import {readFile,writeFile,mkdir} from 'node:fs/promises';
import {resolve} from 'node:path';import{createRequire}from'node:module';
const require=createRequire(import.meta.url),{createCanvas,loadImage}=require(resolve(process.argv[2]));
const root=resolve(import.meta.dirname,'..'),source=resolve(process.argv[3]);
const events=JSON.parse(await readFile(resolve(process.argv[4]),'utf8'));
const out=resolve(root,'public/images/gift-occasions/showcase');await mkdir(out+'/occasions',{recursive:true});
const themes=['celebrate','love','family','profession','national','spiritual','respect','dental'];
const scenes={};const assets=[];
const common='Premium commercial editorial 3D paper sculpture / studio still life for a Turkish personalized gift store compact banner. No text, letters, logos, watermark, people, mugs, clothing, magnets or coffee sets. Square composition, clear centered shapes, safe padding, navy/orange palette, refined material details and soft cinematic studio light. Thematic supporting art, separate from the real store product photos.';
const details={
 profession:'Open cream notebook, two orange and gold pencils, white daisy, folded navy ribbon and restrained gold sparkles on midnight navy.',
 celebrate:'Midnight navy gift box with orange satin bow, three tiny gold paper stars and restrained confetti on softly lit navy.',
 love:'Nested red and blush paper hearts, copper satin ribbon, one cream rose petal on deep burgundy and navy.',
 family:'Three cream and peach paper flowers, rounded leaves, a small gold heart and navy ribbon on deep teal.',
 national:'Rich red satin ribbon, red and ivory paper rosettes, small gold laurel on navy. No generated flag or emblem; Turkish symbols added as precise original vector artwork.',
 spiritual:'Brass Ramadan lantern with gentle light, Islamic geometric paper arch and small gold crescent on midnight teal. No script.',
 respect:'Ivory laurel sprig and subtle charcoal remembrance ribbon on very dark navy. Quiet dignified light, no cheerful confetti or portrait.',
 dental:'Glossy ivory tooth sculpture, gold dental mirror and small orange paper flower on midnight navy. Premium supporting art, no medical treatment offer.'
};
for(const theme of themes){
 const image=await loadImage(await readFile(resolve(source,theme+'.png')));scenes[theme]=image;
 const c=createCanvas(640,640);c.getContext('2d').drawImage(image,0,0,640,640);await writeFile(out+'/'+theme+'.webp',await c.encode('webp',80));
 assets.push({file:theme+'.webp',source:'Original Imagegen artwork; archived at output/gift-compact-art-source/'+theme+'.png',method:'Built-in image_gen',design_prompt_summary:common+' '+details[theme],exact_prompts:'prompts.json',third_party_photo:false,rights:'Original generated project artwork for Ziyade Emlak commercial use; no third-party stock photo license is claimed.'});
}
function star(cx,cy,r){return Array.from({length:10},(_,i)=>{const a=-Math.PI/2+i*Math.PI/5,s=i%2?r*.42:r;return `${cx+Math.cos(a)*s},${cy+Math.sin(a)*s}`}).join(' ')}
for(const [index,event]of events.entries()){
 if(!/^[a-zA-Z0-9_-]+$/.test(event.id))throw Error('Unsafe occasion id');
 const theme=themes.includes(event.theme)?event.theme:'celebrate';
 const canvas=createCanvas(640,640),ctx=canvas.getContext('2d');ctx.drawImage(event.id==='fixed-11-22'?scenes.dental:scenes[theme],0,0,640,640);
 // Each day has its own restrained border and date/seal; titles stay real, accessible HTML.
 ctx.strokeStyle=event.respect?'rgba(236,239,246,.6)':'rgba(255,211,146,.72)';ctx.lineWidth=2;
 ctx.beginPath();ctx.roundRect(15,15,610,610,24);ctx.stroke();
 const x=535,y=91;ctx.fillStyle=event.respect?'#e2e7ef':'#ffcf90';ctx.beginPath();ctx.arc(x,y,48,0,Math.PI*2);ctx.fill();
 ctx.fillStyle='#091a43';ctx.textAlign='center';ctx.textBaseline='middle';
 if(event.rule==='annual'){
  ctx.font='700 31px Arial';ctx.fillText(event.date.slice(-2),x,y-7);ctx.font='700 12px Arial';
  ctx.fillText(['OCAK','ŞUBAT','MART','NİSAN','MAYIS','HAZİRAN','TEMMUZ','AĞUSTOS','EYLÜL','EKİM','KASIM','ARALIK'][Number(event.date.slice(5,7))-1],x,y+23);
 }else{
  const glyph=theme==='spiritual'?'<path d="M64 24a34 34 0 1 0 22 59A29 29 0 0 1 64 24Z"/>':theme==='love'||theme==='family'?'<path d="M60 87C-1 47 33 15 60 38C87 15 121 47 60 87Z"/>':`<polygon points="${star(60,60,33)}"/>`;
  const icon=`<svg xmlns="http://www.w3.org/2000/svg" width="120" height="120" viewBox="0 0 120 120"><g fill="#091a43">${glyph}</g></svg>`;
  ctx.drawImage(await loadImage(Buffer.from(icon)),x-40,y-40,80,80);
 }
 if(theme==='national'){
  const flag=`<svg xmlns="http://www.w3.org/2000/svg" width="150" height="100" viewBox="0 0 150 100"><rect width="150" height="100" rx="8" fill="#c91532"/><circle cx="60" cy="50" r="29" fill="#fff"/><circle cx="68" cy="45" r="24" fill="#c91532"/><polygon points="${star(103,48,15)}" fill="#fff"/></svg>`;
  ctx.drawImage(await loadImage(Buffer.from(flag)),28,510,150,100);
 }
 // Deterministic subtle seal details make repeated thematic compositions distinct.
 ctx.fillStyle='rgba(255,219,164,.72)';for(let n=0;n<3;n++){ctx.beginPath();ctx.arc(44+n*13,45+(index%3)*3,2+(index+n)%2,0,Math.PI*2);ctx.fill();}
 const file='occasions/'+event.id+'.webp';await writeFile(out+'/'+file,await canvas.encode('webp',81));
 assets.push({file,occasion:event.title,id:event.id,theme,art_source:event.id==='fixed-11-22'?'dental':theme,composition:'Original generated theme + project vector frame/date seal. No text rasterization of the advertisement headline; no product or price changes.'});
}
await writeFile(out+'/sources.json',JSON.stringify({created_at:'2026-11-20',notes:'All referenced files are local. Product photos remain the existing store photos. This manifest also records the prompt set and generation method.',assets},null,2)+'\n');
console.log(JSON.stringify({themes:themes.length,occasionVisuals:events.length,totalWebp:themes.length+events.length}));
