#!/usr/bin/env node
// Coquille HTML des apps statiques (app2, app4 : `ssr: false` + `nuxt generate`) : chaque page générée doit se
// terminer par `</html>`. Nuxt 4.7.0 prérendait `/` et `/index.html` en parallèle dans le même fichier ; la
// version courte écrasait le début de la longue sans la tronquer, et le résidu (fin de `window.__NUXT__.config`)
// s'affichait en texte brut à chaque chargement. Corrigé dans Nuxt 4.7.1.
//
// Usage : node scripts/ci/check-html-shell.mjs <chemin/vers/.output/public>
import { existsSync, readFileSync } from 'node:fs'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'

const HTML_END = '</html>'
const SHELL_PAGES = ['index.html', '200.html', '404.html']

/**
 * What follows the FIRST `</html>` (a residue ends with its own `</html>`), whitespace aside; the whole source when
 * there is none. Empty = valid shell.
 */
export const findTrailingContent = (source) => {
  const end = source.indexOf(HTML_END)
  if (end === -1) return source
  const trailing = source.slice(end + HTML_END.length)
  return trailing.trim() === '' ? '' : trailing
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  const dir = process.argv[2]
  if (!dir) {
    console.error('Usage: node scripts/ci/check-html-shell.mjs <.output/public>')
    process.exit(2)
  }
  const pages = SHELL_PAGES.map((page) => join(dir, page)).filter((path) => existsSync(path))
  if (pages.length === 0) {
    console.error(`::error::${dir} ne contient aucune page générée (${SHELL_PAGES.join(', ')}) : lancer nuxt generate`)
    process.exit(1)
  }
  let failed = false
  for (const path of pages) {
    const residue = findTrailingContent(readFileSync(path, 'utf8'))
    if (residue !== '') {
      console.error(`::error::${path} contient du texte après </html> : « ${residue.slice(0, 80)}… »`)
      failed = true
    }
  }
  if (failed) process.exit(1)
  console.log(`OK: ${pages.join(', ')} se terminent par </html>`)
}
