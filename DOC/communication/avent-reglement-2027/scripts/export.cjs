// Exporte chaque <section class="post"> de gabarit.html en PNG 1080×1350.
// Usage (depuis la racine du dépôt, qui doit être servie : voir README.md) :
//   node DOC/communication/avent-reglement-2027/scripts/export.cjs [dossier_de_sortie]
const path = require('node:path')
const { chromium } = require('playwright')

const PAGE_URL = 'http://127.0.0.1:8765/DOC/communication/avent-reglement-2027/gabarit.html'
const outDir = process.argv[2] ?? path.join(__dirname, '..', 'exports')

;(async () => {
  const browser = await chromium.launch()
  const page = await browser.newPage({ deviceScaleFactor: 1 })
  await page.goto(PAGE_URL, { waitUntil: 'networkidle' })
  await page.evaluate(() => document.fonts.ready)
  for (const post of await page.locator('section.post').all()) {
    const id = await post.getAttribute('id')
    const file = path.join(outDir, `avent-reglement-2027-${id}.png`)
    await post.screenshot({ path: file })
    console.log(file)
  }
  await browser.close()
})()
