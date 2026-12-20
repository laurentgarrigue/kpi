#!/usr/bin/env node
// PWA-05 (DOC/specs/PWA_AUTO_UPDATE.md §2) : le service worker généré ne doit s'activer que sur le message
// SKIP_WAITING du bandeau « Recharger », jamais en silence. Avec `registerType: 'autoUpdate'`, @vite-pwa/nuxt
// force `self.skipWaiting()` + `clientsClaim()` dans sw.js, quelles que soient les options workbox.
//
// RTC-05 (DOC/specs/DEPLOYMENT_ZERO_DOWNTIME.md § 5.2) : le même build sert en préprod et en prod, la config
// d'exécution est lue au démarrage. Le worker ne doit donc contenir ni domaine (règle construite depuis une URL
// du build) ni runtime-config.json (une config en cache survivrait au changement de serveur).
//
// Usage : node scripts/ci/check-sw-prompt.mjs <chemin/vers/sw.js>
import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

const SKIP_WAITING_ON_MESSAGE = /addEventListener\(\s*["']message["'][^;]*?SKIP_WAITING[^;]*?skipWaiting\(\)/g
const SILENT_CALLS = ['skipWaiting()', 'clientsClaim()']
// Absolute URL, as a string ("https://…") or as a regex literal (/^https:\/\/…/).
const ABSOLUTE_URL = /https?:(?:\\?\/){2}[^"'`\s,)]+/g
const RUNTIME_CONFIG_FILE = 'runtime-config.json'

/** The activation calls made outside the SKIP_WAITING message handler (empty = prompt-to-update). */
export const findSilentActivation = (source) => {
  const outsideHandler = source.replace(SKIP_WAITING_ON_MESSAGE, '')
  return SILENT_CALLS.filter((call) => outsideHandler.includes(call))
}

/** What ties the worker to one server (empty = the same build runs anywhere, RTC-05). */
export const findBuildTimeConfig = (source) => [
  ...(source.includes(RUNTIME_CONFIG_FILE) ? [RUNTIME_CONFIG_FILE] : []),
  ...new Set(source.match(ABSOLUTE_URL) ?? []),
]

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  const path = process.argv[2]
  if (!path) {
    console.error('Usage: node scripts/ci/check-sw-prompt.mjs <sw.js>')
    process.exit(2)
  }
  const source = readFileSync(path, 'utf8')
  const silent = findSilentActivation(source)
  if (silent.length > 0) {
    console.error(`::error::${path} active le worker sans action de l'utilisateur (${silent.join(', ')}) : registerType doit être 'prompt'`)
    process.exit(1)
  }
  const boundToServer = findBuildTimeConfig(source)
  if (boundToServer.length > 0) {
    console.error(`::error::${path} dépend du serveur du build (${boundToServer.join(', ')}) : règles par chemin, config d'exécution hors du worker`)
    process.exit(1)
  }
  console.log(`OK: ${path} n'appelle skipWaiting() que sur le message SKIP_WAITING, sans domaine ni ${RUNTIME_CONFIG_FILE}`)
}
