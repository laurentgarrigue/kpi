// EVI-13 (DOC/specs/public/FEATURE_EVENT_PICTOGRAM.md § 5) — `make ci_scripts_test`
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { pictogramSizePx, undersizedPictograms, undersizedUsages } from './event-pictogram-sizes.mjs'

const REPOSITORY = join(dirname(fileURLToPath(import.meta.url)), '..', '..')

test('EVI-13 aucun pictogramme événement de app2, app3 et app4 n\'est sous 18 px', () => {
  assert.deepEqual(undersizedPictograms(REPOSITORY), [])
})

test('EVI-13 la taille se lit sur size-N ou w-N', () => {
  assert.equal(pictogramSizePx('mr-1 size-4.5 text-navy'), 18)
  assert.equal(pictogramSizePx('w-5 h-5 text-primary-600'), 20)
  assert.equal(pictogramSizePx('text-navy'), null)
})

test('EVI-13 un usage trop petit ou sans taille est signalé avec sa ligne', () => {
  const source = '<template>\n  <EventPictogram class="w-4 h-4" />\n  <EventPictogram class="size-5" />\n  <EventPictogram />\n</template>'
  assert.deepEqual(undersizedUsages(source, 'a.vue'), ['a.vue:2 16', 'a.vue:4 sans taille'])
})
