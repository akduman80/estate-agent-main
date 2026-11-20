// Build-time only: pass the installed @napi-rs/canvas module directory as the first argument.
// All background artwork below is original vector artwork created for Ziyade Emlak.
import { readFile, writeFile, mkdir } from 'node:fs/promises';
import { resolve } from 'node:path';
import { createRequire } from 'node:module';
const require = createRequire(import.meta.url);
const { createCanvas, loadImage } = require(resolve(process.argv[2]));
const root = resolve(import.meta.dirname, '..');
const destination = resolve(root, 'public/images/gift-occasions');
await mkdir(destination + '/products', { recursive: true });
const star = (x, y, size) => Array.from({ length: 10 }, (_, i) => { const angle = -Math.PI / 2 + i * Math.PI / 5, r = size * (i % 2 ? .42 : 1); return `${x + Math.cos(angle) * r},${y + Math.sin(angle) * r}`; }).join(' ');
const heart = '<path d="M0 25C-60-20-40-65 0-36C40-65 60-20 0 25Z"/>';
const artwork = {
    celebrate: ['#091a43', '#ffc773', '<g stroke="#ffc773" stroke-width="3" fill="none"><rect x="790" y="190" width="220" height="190" rx="14"/><path d="M900 190V380M790 235H1010M900 190C760 190 845 75 900 190C970 55 1050 190 900 190"/></g>'],
    love: ['#441f48', '#ffabc6', `<g fill="#ffabc6" opacity=".8"><g transform="translate(900 250) scale(2.4)">${heart}</g><g transform="translate(1100 100) scale(.7)">${heart}</g></g>`],
    family: ['#123c47', '#f8cb86', '<g fill="none" stroke="#f8cb86" stroke-width="4"><circle cx="860" cy="190" r="36"/><circle cx="965" cy="190" r="36"/><circle cx="915" cy="280" r="27"/><path d="M790 360V300Q790 232 860 232M1035 360V300Q1035 232 965 232M867 370V340Q915 285 962 340V370"/></g>'],
    profession: ['#152756', '#ffd38e', '<g fill="none" stroke="#ffd38e" stroke-width="4"><path d="M775 170Q850 145 905 185Q960 145 1035 170V355Q970 330 905 370Q840 330 775 355ZM905 185V370M800 205L875 220M800 245L875 260M940 220L1010 205M940 260L1010 245"/><path d="M1055 140L1080 100L1105 140L1080 180Z"/></g>'],
    national: ['#86182e', '#fff5e0', `<circle cx="900" cy="250" r="96" fill="#fff5e0"/><circle cx="930" cy="228" r="80" fill="#86182e"/><polygon points="${star(1030, 240, 44)}" fill="#fff5e0"/>`],
    spiritual: ['#12333f', '#e9cb8f', '<g fill="none" stroke="#e9cb8f" stroke-width="3"><path d="M790 415V235Q790 180 910 100Q1030 180 1030 235V415ZM810 415V240Q810 200 910 126Q1010 200 1010 240V415"/><circle cx="910" cy="270" r="67"/><path d="M910 204L935 245L977 270L935 295L910 337L885 295L843 270L885 245Z"/></g>'],
    respect: ['#202633', '#d4d7df', '<g fill="none" stroke="#d4d7df" stroke-width="3"><path d="M850 390C1000 270 1000 120 920 130C840 140 850 260 1010 390L1005 335C880 230 875 160 920 153C965 145 950 250 850 335Z"/><path d="M800 390Q700 290 770 180M1045 390Q1145 290 1075 180"/><path d="M770 340L735 313M755 300L725 272M755 250L735 225M1075 340L1110 313M1090 300L1120 272M1090 250L1110 225"/></g>'],
};
const manifest = [];
for (const [theme, [background, accent, shape]] of Object.entries(artwork)) {
    const ornaments = Array.from({ length: 30 }, (_, i) => `<circle cx="${(i * 173 + 71) % 1200}" cy="${(i * 89 + 43) % 500}" r="${i % 3 + 1}" fill="${accent}" opacity=".3"/>`).join('');
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="500" viewBox="0 0 1200 500"><defs><radialGradient id="glow"><stop stop-color="${accent}" stop-opacity=".22"/><stop offset="1" stop-color="${background}" stop-opacity="0"/></radialGradient></defs><path fill="${background}" d="M0 0H1200V500H0Z"/><ellipse cx="950" cy="250" rx="500" ry="430" fill="url(#glow)"/><g opacity=".12" stroke="${accent}" fill="none"><circle cx="940" cy="250" r="205"/><circle cx="940" cy="250" r="230"/><path d="M0 465Q500 300 1200 450M0 490Q600 340 1200 480"/></g>${ornaments}${shape}</svg>`;
    await writeFile(`${destination}/${theme}.svg`, svg);
    const canvas = createCanvas(1200, 500); canvas.getContext('2d').drawImage(await loadImage(Buffer.from(svg)), 0, 0);
    await writeFile(`${destination}/${theme}.webp`, await canvas.encode('webp', 82));
    manifest.push({ file: `${theme}.webp`, original: `${theme}.svg`, source: 'Original SVG artwork in scripts/generate-gift-occasion-assets.mjs', license: 'Created for this project; commercial use by Ziyade Emlak', attribution_required: false });
}
const store = await readFile(resolve(root, 'resources/views/gifts/index.blade.php'), 'utf8');
const catalog = store.match(/id="catalog-sheet"[^>]*href="(data:[^"]+)"/)?.[1];
if (!catalog) throw new Error('Verified storefront catalog sheet missing');
const decode = url => Buffer.from(url.split(',')[1], 'base64');
const sheet = await loadImage(decode(catalog));
const crops = { mug: [0, 0], magnet: [1600, 400], 'small-magnet': [1600, 400], shirt: [1200, 0], sweatshirt: [1600, 0], towel: [800, 400], polo: [0, 400] };
for (const [id, [x, y]] of Object.entries(crops)) {
    const canvas = createCanvas(360, 360); canvas.getContext('2d').drawImage(sheet, x, y, 400, 400, 0, 0, 360, 360);
    await writeFile(`${destination}/products/${id}.webp`, await canvas.encode('webp', 82));
}
const coffees = [...store.matchAll(/<img[^>]*src="(data:image\/jpeg;base64,[^"]+)"[^>]*>/g)];
if (coffees.length !== 2) throw new Error('Verified two coffee set photos required');
for (const [i, id] of ['coffee2', 'coffee6'].entries()) {
    const image = await loadImage(decode(coffees[i][1]));
    const canvas = createCanvas(360, 360), ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, 360, 360);
    const scale = Math.min(360 / image.width, 360 / image.height);
    ctx.drawImage(image, (360 - image.width * scale) / 2, (360 - image.height * scale) / 2, image.width * scale, image.height * scale);
    await writeFile(`${destination}/products/${id}.webp`, await canvas.encode('webp', 82));
}
manifest.push({ files: Object.keys(crops).concat(['coffee2', 'coffee6']).map(id => `products/${id}.webp`), source: 'Existing Ziyade Emlak storefront HTML at production release 5aa47b5; copied and resized, no new third-party photos', license: 'Existing project asset; original rights and provenance are unchanged. This task does not claim an independent third-party license.', verified_at: '2026-11-20' });
await writeFile(`${destination}/sources.json`, JSON.stringify(manifest, null, 2) + '\n');
console.log('Generated 7 original backgrounds and 9 optimized local product images.');
