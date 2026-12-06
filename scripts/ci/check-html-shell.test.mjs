// Coquille HTML des apps statiques (app2, app4) — `make ci_scripts_test`
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { findTrailingContent } from './check-html-shell.mjs'

const SHELL = '<!DOCTYPE html><html><head></head><body><div id="__nuxt"></div><script>window.__NUXT__={}</script></body></html>'

test('une coquille qui se termine par </html> est acceptée', () => {
  assert.equal(findTrailingContent(SHELL), '')
})

test('un saut de ligne final est accepté', () => {
  assert.equal(findTrailingContent(`${SHELL}\n`), '')
})

test('le résidu après </html> (écriture concurrente de Nuxt 4.7.0) est refusé', () => {
  const residue = 'false,cacheLifetime:""}}</script></body></html>'
  assert.equal(findTrailingContent(SHELL + residue), residue)
})

test('un fichier sans </html> est refusé', () => {
  assert.equal(findTrailingContent('<!DOCTYPE html><html><body>'), '<!DOCTYPE html><html><body>')
})
