// EVI-01 (DOC/specs/public/FEATURE_EVENT_PICTOGRAM.md § 5) — `make ci_scripts_test`
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { mkdirSync, mkdtempSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { EVENT_ICON_SOURCE, differingCopies, syncCopies } from './event-icon-copies.mjs'

const REPOSITORY = join(dirname(fileURLToPath(import.meta.url)), '..', '..')

function sandbox(source) {
  const root = mkdtempSync(join(tmpdir(), 'event-icon-'))
  mkdirSync(dirname(join(root, EVENT_ICON_SOURCE)), { recursive: true })
  writeFileSync(join(root, EVENT_ICON_SOURCE), source)
  return root
}

test('EVI-01 toutes les copies du dépôt sont identiques à la source', () => {
  assert.deepEqual(differingCopies(REPOSITORY), [])
})

test('EVI-01 une copie différente ou absente est signalée', () => {
  const root = sandbox('<svg>a</svg>')
  const copies = ['app2/event.svg', 'app4/event.svg']
  mkdirSync(join(root, 'app2'))
  writeFileSync(join(root, 'app2/event.svg'), '<svg>b</svg>')
  assert.deepEqual(differingCopies(root, copies), copies)
})

test('EVI-01 la synchronisation rend les copies identiques', () => {
  const root = sandbox('<svg>a</svg>')
  const copies = ['app2/icons/event.svg']
  syncCopies(root, copies)
  assert.deepEqual(differingCopies(root, copies), [])
})
