// Exemples de cartes de partage des médailles (MATCH_MEDALS_SHARING_STUDY.md § 5) : maquettes, données FICTIVES.
// Usage, depuis la racine du dépôt : node DOC/developer/in-progress/medal-sharing/build_cards.mjs <dossier de sortie>
// Il faut `qrcode` et `playwright` accessibles (ex. NODE_PATH vers un node_modules qui les contient).
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs'
import { resolve } from 'node:path'
import { createRequire } from 'node:module'

// require() honours NODE_PATH, unlike import.
const require = createRequire(import.meta.url)
const QRCode = require('qrcode')
const { chromium } = require('playwright')

const ROOT = resolve(process.cwd())
const OUT = resolve(process.argv[2] ?? 'DOC/developer/in-progress/medal-sharing')
const read = (path, enc) => readFileSync(resolve(ROOT, path), enc)
const dataUri = (path, mime) => `data:${mime};base64,${read(path).toString('base64')}`

const FONTS = {
  agency: dataUri('sources/kpi-layer/public/fonts/agency-fb/agencyfb.ttf', 'font/ttf'),
  raleway: dataUri('sources/kpi-layer/public/fonts/raleway/raleway-latin-wght-normal.woff2', 'font/woff2'),
  ralewayExt: dataUri('sources/kpi-layer/public/fonts/raleway/raleway-latin-ext-wght-normal.woff2', 'font/woff2'),
}
const LOGO = dataUri('sources/app2/public/img/logo_kp.png', 'image/png')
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
.brand img { width: 64px; height: 64px; }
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
.holder span { color: #5d5f63; font-weight: 600; }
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

const brand = (lang) => `<div class="brand"><img src="${LOGO}" alt=""><div><b>KPI</b><small>kayak-polo.info</small></div></div>`
const qrBlock = async (c, size) => `<div><div class="qr" style="width:${size}px;height:${size}px">${await qr(c.qrUrl)}<img src="${LOGO}" alt=""></div><div class="qr-cap">${c.lang === 'en' ? 'Scan · see the game' : 'Scanne · vois le match'}</div></div>`
const matchBlock = (c, s) => `<div class="match" style="font-size:${s}px"><div class="score" style="font-size:${s * 2.6}px;padding:0 ${s}px;min-width:${s * 7}px">${c.match.score}</div>
  <div class="teams"><b style="font-size:${s * 1.2}px">${c.match.teams}</b><span>${c.match.where}</span></div></div>`

async function square(c) {
  return `<div class="card" style="--fam:${c.color};width:1080px;height:1080px;padding:52px 60px 48px">
    <div class="band"></div><div class="glow" style="width:900px;height:900px;left:90px;top:40px"></div><div class="mock">${c.lang === 'en' ? 'MOCK-UP' : 'MAQUETTE'}</div>
    <div style="display:flex;justify-content:space-between;align-items:center;position:relative">${brand(c.lang)}<span class="tag">${c.tag}</span></div>
    <div style="position:relative;display:flex;flex-direction:column;align-items:center;gap:10px;margin-top:6px">
      <div class="stars" style="font-size:44px">${'★'.repeat(c.stars)}</div>
      <div class="shield-box" style="width:250px;height:288px">${shield(c.code, c.color)}</div>
      <div class="name" style="font-size:86px;margin-top:8px">${c.name}</div>
      ${c.en ? `<div class="en" style="font-size:34px">${c.en}</div>` : ''}
      <div class="rarity" style="font-size:24px">${c.rarity}</div>
    </div>
    <div class="holder" style="position:relative;margin-top:16px"><b style="font-size:46px">${c.holder}</b><span style="font-size:26px">${c.holderSub}</span></div>
    <div style="position:relative;display:flex;gap:28px;align-items:flex-end;margin-top:auto">
      <div style="flex:1;display:flex;flex-direction:column;gap:16px">${matchBlock(c, 24)}
        <div class="foot" style="flex-direction:column;align-items:flex-start;gap:4px"><span class="hash" style="font-size:26px">${c.hashtags}</span><span class="url" style="font-size:24px">${c.printedUrl}</span></div></div>
      ${await qrBlock(c, 190)}
    </div></div>`
}

async function story(c) {
  return `<div class="card" style="--fam:${c.color};width:1080px;height:1920px;padding:250px 80px 250px">
    <div class="band" style="height:24px"></div><div class="glow" style="width:1300px;height:1300px;left:-110px;top:260px"></div><div class="mock">MAQUETTE</div>
    <div style="display:flex;justify-content:space-between;align-items:center;position:relative">${brand(c.lang)}<span class="tag">${c.tag}</span></div>
    <div style="position:relative;display:flex;flex-direction:column;align-items:center;gap:14px;margin-top:70px">
      <div class="stars" style="font-size:64px">${'★'.repeat(c.stars)}</div>
      <div class="shield-box" style="width:340px;height:391px">${shield(c.code, c.color)}</div>
      <div class="name" style="font-size:124px;margin-top:16px">${c.name}</div>
      ${c.en ? `<div class="en" style="font-size:46px">${c.en}</div>` : ''}
      <div class="rarity" style="font-size:30px">${c.rarity}</div>
      <div class="expl" style="font-size:30px;max-width:820px;margin-top:6px">« ${c.expl} »</div>
    </div>
    <div class="holder" style="position:relative;margin-top:48px;display:flex;align-items:center;justify-content:center;gap:24px">
      ${c.crest ? `<span class="crest" style="font-size:120px"><span style="font-size:.5em;line-height:1;color:#fff">${c.crest}</span></span>` : ''}
      <div style="text-align:left"><b style="font-size:62px">${c.holder}</b><span style="font-size:32px">${c.holderSub}</span></div></div>
    <div style="position:relative;margin-top:44px">${matchBlock(c, 30)}</div>
    <div style="position:relative;display:flex;justify-content:space-between;align-items:flex-end;margin-top:auto">
      <div class="foot" style="flex-direction:column;align-items:flex-start;gap:8px"><span class="hash" style="font-size:34px">${c.hashtags}</span><span class="url" style="font-size:30px">${c.printedUrl}</span></div>
      ${await qrBlock(c, 230)}
    </div></div>`
}

async function og(c) {
  return `<div class="card" style="--fam:${c.color};width:1200px;height:630px;padding:44px 56px;flex-direction:row;gap:48px">
    <div class="band" style="inset:0 auto 0 0;width:16px;height:auto"></div><div class="glow" style="width:640px;height:640px;left:-60px;top:-10px"></div><div class="mock">MOCK-UP</div>
    <div style="position:relative;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:10px;width:330px">
      <div class="stars" style="font-size:44px">${'★'.repeat(c.stars)}</div>
      <div class="shield-box" style="width:270px;height:310px">${shield(c.code, c.color)}</div></div>
    <div style="position:relative;flex:1;display:flex;flex-direction:column;gap:14px;justify-content:center">
      <div style="display:flex;justify-content:space-between;align-items:center">${brand(c.lang)}<span class="tag">${c.tag}</span></div>
      <div class="name" style="font-size:96px;text-align:left;margin-top:10px">${c.name}</div>
      <div class="rarity" style="font-size:24px;text-align:left">${c.rarity}</div>
      <div class="holder" style="text-align:left"><b style="font-size:40px">${c.holder}</b><span style="font-size:24px">${c.holderSub}</span></div>
      ${matchBlock(c, 22)}
      <span class="hash" style="font-size:24px;font-weight:700">${c.hashtags}</span>
    </div></div>`
}

// Le QR code encode une adresse COURTE ; app3 redirige vers la page de partage en ajoutant la campagne (§ 7).
const SHORT = 'https://kayak-polo.info/m/'
const CARDS = [
  {
    file: 'carte-joueur-carre.png', render: square, lang: 'fr', code: 'natural_hat_trick', color: FAMILY.finition,
    tag: 'Médaille de joueur', stars: 4, name: 'Triplé consécutif', en: 'Natural Hat-trick',
    rarity: 'obtenue par 1,6 % des joueurs (2024–2026)',
    holder: 'Théo Marchand', holderSub: 'n° 7 · Kayak-polo Club Exemple',
    match: { score: '7<span class="sep">–</span><span class="lose">5</span>', teams: 'Club Exemple – Rivière Sud', where: 'N1H · Journée 1 · 13 mars 2027 · Ville-sur-Lac' },
    hashtags: '#KPI #médaillesKPI #kayakpolo', printedUrl: 'kayak-polo.info/m/7Kx2Qa', qrUrl: `${SHORT}7Kx2Qa?q`,
  },
  {
    file: 'carte-joueur-mineur-carre.png', render: square, lang: 'fr', code: 'shorthanded', color: FAMILY.superiorite,
    tag: 'Médaille de joueuse', stars: 3, name: 'Infériorité', en: 'Shorthanded',
    rarity: 'obtenue par 3,1 % des joueurs et joueuses (2024–2026)',
    holder: 'Jade L.', holderSub: 'n° 4 · Club Exemple',
    match: { score: '3<span class="sep">–</span><span class="lose">2</span>', teams: 'Club Exemple – Étang Bleu', where: 'Championnat U15 · Esprit sportif · 20 mars 2027' },
    hashtags: '#KPI #médaillesKPI #kayakpolo', printedUrl: 'kayak-polo.info/m/Q2m9Lp', qrUrl: `${SHORT}Q2m9Lp?q`,
  },
  {
    file: 'carte-equipe-story.png', render: story, lang: 'fr', code: 'clean_sheet', color: FAMILY.defense,
    tag: 'Médaille d’équipe', stars: 4, name: 'Cage inviolée', en: 'Clean Sheet',
    rarity: 'obtenue par 1,2 % des équipes (2024–2026)', expl: 'N’encaisse aucun but.',
    crest: 'CE', holder: 'Club Exemple', holderSub: 'N1D · 4 buts marqués, aucun encaissé',
    match: { score: '4<span class="sep">–</span><span class="lose">0</span>', teams: 'Club Exemple – Rivière Sud', where: 'N1D · Journée 1 · 14 mars 2027 · Ville-sur-Lac' },
    hashtags: '#KPI #médaillesKPI #kayakpolo', printedUrl: 'kayak-polo.info/m/A8r4Tz', qrUrl: `${SHORT}A8r4Tz?q`,
  },
  {
    file: 'carte-arbitre-apercu-en.png', render: og, lang: 'en', code: 'ref_knockout', color: FAMILY.arbitrage,
    tag: 'Referee medal', stars: 3, name: 'Knockout', en: null,
    rarity: 'earned by 4.8% of referees (2024–2026)',
    holder: 'Camille Durand', holderSub: 'referee',
    match: { score: '6<span class="sep">–</span><span class="lose">5</span>', teams: 'Club Exemple – Étang Bleu (OT)', where: 'Quarter-final · Intl tournament · 23 May 2027' },
    hashtags: '#KPI #KPImedals #canoepolo',
  },
  {
    file: 'carte-etiquette-carre.png', render: square, lang: 'fr', code: 'thriller', color: FAMILY.match,
    tag: 'Étiquette de match', stars: 3, name: 'Suspense', en: 'Thriller',
    rarity: '6,9 % des matchs (2024–2026)',
    holder: '4 changements d’équipe en tête', holderSub: 'jusqu’au but de la victoire à 12 secondes de la fin',
    match: { score: '6<span class="sep">–</span><span class="lose">5</span>', teams: 'Club Exemple – Rivière Sud', where: 'N2H · Journée 2 · 10 avril 2027 · Ville-sur-Lac' },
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
