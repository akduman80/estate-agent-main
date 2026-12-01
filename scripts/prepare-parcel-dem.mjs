// One-time offline preparation. Pass a temporary geotiff package module as argv[2].
// No dependency or external API is required when serving elevation requests.
import {mkdir,writeFile,readFile} from 'node:fs/promises';
import {createHash} from 'node:crypto';
const {fromArrayBuffer}=await import(process.argv[2]);
const directory=process.argv[3];await mkdir(directory,{recursive:true});const manifest=[];
for(const tile of ['N36E035','N36E036','N37E035','N37E036']){
    const url='https://opentopography.s3.sdsc.edu/raster/SRTM_GL1/SRTM_GL1_srtm/'+tile+'.tif';
    const response=await fetch(url,{signal:AbortSignal.timeout(120000)});if(!response.ok)throw new Error(tile+' HTTP '+response.status);
    const buffer=await response.arrayBuffer();const tiff=await fromArrayBuffer(buffer),image=await tiff.getImage();
    if(image.getWidth()!==3601||image.getHeight()!==3601)throw new Error('Unexpected grid '+tile);
    const [west,south,east,north]=image.getBoundingBox();const origin=image.getOrigin(),pixel=image.getResolution();
    // SRTM samples are grid nodes. GeoTIFF reports PixelIsPoint node origins.
    if(Math.abs(pixel[0]-1/3600)>1e-8||Math.abs(Math.abs(pixel[1])-1/3600)>1e-8||Math.abs(origin[0]-Number(tile.slice(4)))>.00015||Math.abs(origin[1]-(Number(tile.slice(1,3))+1))>.00015)throw new Error('Unexpected georeferencing '+tile+' '+JSON.stringify({origin,pixel,bounds:[west,south,east,north]}));
    const data=await image.readRasters({interleave:true}),raw=Buffer.alloc(data.length*2),nodata=Number(image.getGDALNoData());
    for(let i=0;i<data.length;i++)raw.writeInt16BE(data[i]===nodata?-32768:Math.round(data[i]),i*2);
    await writeFile(directory+'/'+tile+'.tif',Buffer.from(buffer));await writeFile(directory+'/'+tile+'.hgt',raw);
    manifest.push({tile,url,bounds:[west,south,east,north],source_sha256:createHash('sha256').update(Buffer.from(buffer)).digest('hex'),hgt_sha256:createHash('sha256').update(raw).digest('hex')});console.log('Prepared '+tile);
}
await writeFile(directory+'/sources.json',JSON.stringify({source:'NASA/NGA SRTM GL1 via USGS / OpenTopography',resolution:'1 arc second / approximately 30 m',vertical_datum:'EGM96',coverage:'35–37 E, 36–38 N',prepared_at:new Date().toISOString(),tiles:manifest},null,2));
