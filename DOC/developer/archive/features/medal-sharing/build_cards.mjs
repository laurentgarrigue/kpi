// Exemples de cartes de partage des médailles (MATCH_MEDALS_SHARING_STUDY.md § 5) : maquettes, données FICTIVES.
// Usage, depuis la racine du dépôt : node DOC/developer/archive/features/medal-sharing/build_cards.mjs <dossier de sortie>
// Il faut `qrcode` et `playwright` accessibles (ex. NODE_PATH vers un node_modules qui les contient).
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs'
import { resolve } from 'node:path'
import { createRequire } from 'node:module'

// require() honours NODE_PATH, unlike import.
const require = createRequire(import.meta.url)
const QRCode = require('qrcode')
const { chromium } = require('playwright')

const ROOT = resolve(process.cwd())
const OUT = resolve(process.argv[2] ?? 'DOC/developer/archive/features/medal-sharing')
const read = (path, enc) => readFileSync(resolve(ROOT, path), enc)
const dataUri = (path, mime) => `data:${mime};base64,${read(path).toString('base64')}`

const FONTS = {
  agency: dataUri('sources/kpi-layer/public/fonts/agency-fb/agencyfb.ttf', 'font/ttf'),
  raleway: dataUri('sources/kpi-layer/public/fonts/raleway/raleway-latin-wght-normal.woff2', 'font/woff2'),
  ralewayExt: dataUri('sources/kpi-layer/public/fonts/raleway/raleway-latin-ext-wght-normal.woff2', 'font/woff2'),
}
// Logo KPI complet (pictogramme + « KPI ») en tête ; le pictogramme seul au centre du QR code, où il faut un carré.
const LOGO = dataUri('DOC/developer/archive/features/medal-sharing/logo-kpi.png', 'image/png')
const QR_LOGO = dataUri('sources/app2/public/img/logo_kp.png', 'image/png')
const FAMILY = { finition: '#3a45a3', superiorite: '#0d7466', defense: '#4b5d77', arbitrage: '#45484f', match: '#9b3a6f', reaction: '#b4530f' }
const icon = code => read(`sources/api2/public/medals/icons/${code}.svg`, 'utf8')
  .replace('<svg ', '<svg class="picto" ')

const shield = (code, color) => `
  <div class="shield" style="color:${color};width:100%;height:100%">
    <svg class="escu" viewBox="0 0 40 46"><path d="M2 2.5h36v22C38 35 30 41 20 44.5 10 41 2 35 2 24.5z" fill="currentColor"/>
      <path d="M2 2.5h36v8.5H2z" fill="#fff" fill-opacity=".16"/>
      <path d="M5.5 6h29v18.5c0 8-6 13-14.5 16.5C11.5 37.5 5.5 32.5 5.5 24.5z" fill="none" stroke="#fff" stroke-width=".6" stroke-opacity=".45"/>
      <text x="6.2" y="10.4" font-size="4.4" font-weight="800" letter-spacing=".25" fill="#fff" fill-opacity=".55" font-family="Raleway">KPI</text></svg>
    ${icon(code)}
  </div>`

async function qr(url) {
  return QRCode.toString(url, { type: 'svg', errorCorrectionLevel: 'H', margin: 0, color: { dark: '#20265b', light: '#ffffff' } })
}

const CSS = `
@font-face { font-family: 'Agency FB'; src: url(${FONTS.agency}); }
@font-face { font-family: 'Raleway'; src: url(${FONTS.raleway}); font-weight: 100 900; }
@font-face { font-family: 'Raleway'; src: url(${FONTS.ralewayExt}); font-weight: 100 900; unicode-range: U+0100-024F; }
* { box-sizing: border-box; margin: 0; }
body { font-family: Raleway, sans-serif; color: #20265b; background: #fff; }
.card { position: relative; overflow: hidden; display: flex; flex-direction: column; background: #fff; }
.band { position: absolute; inset: 0 0 auto 0; height: 18px; background: var(--fam); }
.glow { position: absolute; border-radius: 50%; background: radial-gradient(circle, color-mix(in srgb, var(--fam) 16%, transparent) 0, transparent 68%); }
.brand { display: flex; align-items: center; gap: 14px; }
.brand img { width: auto; display: block; }
.brand b { font-family: 'Agency FB'; font-weight: 400; font-size: 64px; line-height: .8; color: #357b9c; }
.brand small { display: block; font-size: 22px; font-weight: 600; color: #5d5f63; }
.tag { font-size: 22px; font-weight: 700; color: #fff; background: var(--fam); border-radius: 999px; padding: 8px 20px; white-space: nowrap; }
.stars { color: #9a7208; letter-spacing: -.04em; line-height: 1; text-align: center; }
.shield-box { position: relative; }
.shield { position: relative; display: grid; place-items: center; }
.shield .escu { position: absolute; inset: 0; width: 100%; height: 100%; filter: drop-shadow(0 10px 18px rgba(32,38,91,.25)); }
.shield .picto { position: relative; width: 60%; height: auto; margin-top: -4%; color: #fff; }
.name { font-family: 'Agency FB'; font-weight: 400; line-height: .95; text-align: center; }
.en { color: var(--fam); font-weight: 700; text-align: center; }
.rarity { color: #5d5f63; font-weight: 600; text-align: center; }
.expl { color: #5d5f63; text-align: center; font-style: italic; }
.holder { text-align: center; }
.holder b { display: block; font-weight: 800; }
.holder .num { font-style: normal; color: var(--fam); margin-right: .25em; }
.holder span { display: block; color: #5d5f63; font-weight: 600; line-height: 1.3; }
.match { display: flex; align-items: stretch; border-radius: 14px; overflow: hidden; background: #eef5f9; }
.score { background: #20265b; color: #fff; font-family: 'Agency FB'; display: flex; align-items: center; justify-content: center; gap: .25em; }
.score .lose { opacity: .55; }
.score .sep { opacity: .4; }
.teams { padding: 14px 22px; display: flex; flex-direction: column; justify-content: center; gap: 4px; }
.teams b { font-weight: 800; }
.teams span { color: #5d5f63; font-weight: 600; }
.foot { display: flex; align-items: flex-end; justify-content: space-between; gap: 24px; }
.foot .url { font-weight: 800; color: #357b9c; }
.foot .hash { font-weight: 700; color: #20265b; }
.qr { position: relative; background: #fff; border-radius: 12px; padding: 12px; box-shadow: 0 0 0 2px #eef5f9; }
.qr svg { display: block; width: 100%; height: 100%; }
.qr img { position: absolute; left: 50%; top: 50%; width: 26%; height: 26%; transform: translate(-50%, -50%); background: #fff; border-radius: 50%; padding: 4%; }
.qr-cap { font-size: 18px; font-weight: 700; color: #5d5f63; text-align: center; margin-top: 6px; }
.crest { width: 1em; height: 1em; border-radius: 50%; background: var(--fam); color: #fff; display: inline-grid; place-items: center; font-family: 'Agency FB'; }
.mock { position: absolute; right: -60px; top: 40px; transform: rotate(35deg); background: #c94a4c; color: #fff; font-weight: 800; font-size: 20px; padding: 6px 70px; opacity: .85; }
`

// Numéro de maillot devant le prénom, pour une médaille de joueur (décision du 16/12/2026).
const num = c => (c.number ? `<i class="num">#${c.number}</i>` : '')
const brand = (height = 80) => `<div class="brand"><img src="${LOGO}" alt="KPI" style="height:${height}px"></div>`
// Pastille : dit ce qu'est la médaille (de joueur, d'équipe, d'arbitre, étiquette de match), indispensable à « Knockout ».
const header = (c, height, tagSize) => `<div style="position:relative;display:flex;justify-content:space-between;align-items:center">${brand(height)}<span class="tag" style="font-size:${tagSize}px">${c.tag}</span></div>`
const qrBlock = async (c, size) => `<div class="qr" style="width:${size}px;height:${size}px">${await qr(c.qrUrl)}<img src="${QR_LOGO}" alt=""></div>`
const medal = (c, width, starSize) => `
  <div class="stars" style="font-size:${starSize}px">${'★'.repeat(c.stars)}</div>
  <div class="shield-box" style="width:${width}px;height:${Math.round(width * 1.15)}px">${shield(c.code, c.color)}</div>`
const footer = (c, hashSize) => `<div class="foot" style="flex-direction:column;align-items:flex-start;gap:6px">
  <span class="hash" style="font-size:${hashSize}px">${c.hashtags}</span><span class="url" style="font-size:${hashSize - 2}px">${c.printedUrl}</span></div>`

// Carré : la médaille en grand, son nom, son porteur, la compétition et la date ; rien d'autre (§ 5.1).
async function square(c) {
  return `<div class="card" style="--fam:${c.color};width:1080px;height:1080px;padding:48px 60px 52px">
    <div class="band"></div><div class="glow" style="width:960px;height:960px;left:60px;top:-40px"></div><div class="mock">${c.lang === 'en' ? 'MOCK-UP' : 'MAQUETTE'}</div>
    ${header(c, 72, 24)}
    <div style="position:relative;display:flex;flex-direction:column;align-items:center;gap:8px;margin-top:-6px">
      ${medal(c, 370, 50)}
      <div class="name" style="font-size:100px;margin-top:12px">${c.name}</div>
      ${c.en ? `<div class="en" style="font-size:36px">${c.en}</div>` : ''}
    </div>
    <div style="position:relative;display:flex;gap:28px;align-items:flex-end;margin-top:auto">
      <div style="flex:1;display:flex;flex-direction:column;gap:22px">
        <div class="holder" style="text-align:left"><b style="font-size:46px">${num(c)}${c.holder}</b><span style="font-size:28px">${c.context}</span></div>
        ${footer(c, 26)}</div>
      ${await qrBlock(c, 170)}
    </div></div>`
}

async function story(c) {
  return `<div class="card" style="--fam:${c.color};width:1080px;height:1920px;padding:250px 80px 250px">
    <div class="band" style="height:24px"></div><div class="glow" style="width:1300px;height:1300px;left:-110px;top:260px"></div><div class="mock">MAQUETTE</div>
    ${header(c, 100, 32)}
    <div style="position:relative;display:flex;flex-direction:column;align-items:center;gap:12px;margin-top:60px">
      ${medal(c, 560, 76)}
      <div class="name" style="font-size:140px;margin-top:20px">${c.name}</div>
      ${c.en ? `<div class="en" style="font-size:50px">${c.en}</div>` : ''}
    </div>
    <div class="holder" style="position:relative;margin-top:56px;display:flex;align-items:center;justify-content:center;gap:28px">
      ${c.crest ? `<span class="crest" style="font-size:120px"><span style="font-size:.5em;line-height:1;color:#fff">${c.crest}</span></span>` : ''}
      <div style="text-align:left"><b style="font-size:66px">${num(c)}${c.holder}</b><span style="font-size:36px">${c.context}</span></div></div>
    <div style="position:relative;display:flex;justify-content:space-between;align-items:flex-end;margin-top:auto">
      ${footer(c, 34)}${await qrBlock(c, 220)}
    </div></div>`
}

// Aperçu d'un lien (og:image) : pas de QR code, le lien est cliquable.
async function og(c) {
  return `<div class="card" style="--fam:${c.color};width:1200px;height:630px;padding:44px 64px;flex-direction:row;align-items:center;gap:56px">
    <div class="band" style="inset:0 auto 0 0;width:16px;height:auto"></div><div class="glow" style="width:700px;height:700px;left:-90px;top:-40px"></div><div class="mock">MOCK-UP</div>
    <div style="position:relative;display:flex;flex-direction:column;align-items:center;gap:8px;width:400px">${medal(c, 360, 54)}</div>
    <div style="position:relative;flex:1;display:flex;flex-direction:column;gap:18px">
      ${header(c, 64, 22)}
      <div class="name" style="font-size:112px;text-align:left">${c.name}</div>
      <div class="holder" style="text-align:left"><b style="font-size:44px">${num(c)}${c.holder}</b><span style="font-size:28px">${c.context}</span></div>
      <span class="hash" style="font-size:24px;font-weight:700">${c.hashtags}</span>
    </div></div>`
}

const SHORT = 'https://kayak-polo.info/m/'
const CARDS = [
  {
    file: 'carte-joueur-carre.png', render: square, lang: 'fr', code: 'natural_hat_trick', tag: 'Médaille de joueur', color: FAMILY.finition,
    stars: 4, name: 'Triplé consécutif', en: 'Natural Hat-trick',
    number: 7, holder: 'Théo Marchand', context: 'Ville-sur-Lac 1<br>Nationale 1 Hommes · 13 mars 2027',
    hashtags: '#KPI #médaillesKPI #kayakpolo', printedUrl: 'kayak-polo.info/m/7Kx2Qa', qrUrl: `${SHORT}7Kx2Qa?q`,
  },
  {
    file: 'carte-joueur-mineur-carre.png', render: square, lang: 'fr', code: 'shorthanded', tag: 'Médaille de joueuse', color: FAMILY.superiorite,
    stars: 3, name: 'Infériorité', en: 'Shorthanded',
    number: 4, holder: 'Jade L.', context: 'Ville-sur-Lac U15<br>Championnat U15 · 20 mars 2027',
    hashtags: '#KPI #médaillesKPI #kayakpolo', printedUrl: 'kayak-polo.info/m/Q2m9Lp', qrUrl: `${SHORT}Q2m9Lp?q`,
  },
  {
    file: 'carte-equipe-story.png', render: story, lang: 'fr', code: 'clean_sheet', tag: 'Médaille d’équipe', color: FAMILY.defense,
    stars: 4, name: 'Cage inviolée', en: 'Clean Sheet',
    crest: 'VL', holder: 'Ville-sur-Lac 1', context: 'Nationale 1 Dames<br>14 mars 2027',
    hashtags: '#KPI #médaillesKPI #kayakpolo', printedUrl: 'kayak-polo.info/m/A8r4Tz', qrUrl: `${SHORT}A8r4Tz?q`,
  },
  {
    file: 'carte-arbitre-apercu-en.png', render: og, lang: 'en', code: 'ref_knockout', tag: 'Referee medal', color: FAMILY.arbitrage,
    stars: 3, name: 'Knockout', en: null,
    holder: 'Camille Durand', context: 'International tournament · 23 May 2027',
    hashtags: '#KPI #KPImedals #canoepolo',
  },
  {
    file: 'carte-etiquette-carre.png', render: square, lang: 'fr', code: 'thriller', tag: 'Étiquette de match', color: FAMILY.match,
    stars: 3, name: 'Suspense', en: 'Thriller',
    holder: 'Ville-sur-Lac 2 – Rivière Sud', context: 'Nationale 2 Hommes · 10 avril 2027',
    hashtags: '#KPI #médaillesKPI #kayakpolo', printedUrl: 'kayak-polo.info/m/M5c1Wd', qrUrl: `${SHORT}M5c1Wd?q`,
  },
]

mkdirSync(OUT, { recursive: true })
const browser = await chromium.launch()
const page = await browser.newPage({ deviceScaleFactor: 1 })
for (const card of CARDS) {
  const html = `<!DOCTYPE html><html lang="${card.lang}"><head><meta charset="utf-8"><style>${CSS}</style></head><body>${await card.render(card)}</body></html>`
  await page.setContent(html)
  await page.evaluate(() => document.fonts.ready)
  await page.locator('.card').screenshot({ path: resolve(OUT, card.file) })
  console.log(card.file)
}
await browser.close()
