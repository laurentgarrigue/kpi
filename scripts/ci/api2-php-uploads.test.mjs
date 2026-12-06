// ADM-CMS-26 (DOC/specs/PAGE_CMS.md § 4) — `make ci_scripts_test`, job CI `lint-docker`.
//
// L'image api2 (FrankenPHP) doit installer php-uploads.ini, sinon PHP garde sa limite par défaut de 2 Mo et la
// médiathèque refuse une photo de 3 Mo (`file: too_large`) alors qu'elle annonce 20 Mo.
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '../..')
const read = path => readFileSync(join(ROOT, path), 'utf8')

const UNITS = { '': 1, K: 1024, M: 1024 ** 2, G: 1024 ** 3 }

/** Taille PHP (« 32M ») en octets. */
const phpBytes = value => {
  const [, number, unit] = value.trim().toUpperCase().match(/^(\d+)([KMG]?)$/) ?? []
  assert.ok(number, `taille PHP illisible : ${value}`)
  return Number(number) * UNITS[unit]
}

const iniValue = (ini, key) => ini.match(new RegExp(`^\\s*${key}\\s*=\\s*(\\S+)`, 'm'))?.[1]

/** MediaLibrary::MAX_BYTES, écrit comme un produit d'entiers (« 20 * 1024 * 1024 »). */
const mediaMaxBytes = () => {
  const expression = read('sources/api2/src/Cms/MediaLibrary.php').match(/const MAX_BYTES = ([\d\s*_]+);/)?.[1]
  assert.ok(expression, 'MediaLibrary::MAX_BYTES introuvable')
  return expression.split('*').reduce((product, factor) => product * Number(factor.replaceAll('_', '').trim()), 1)
}

test('ADM-CMS-26 — the api2 image installs php-uploads.ini in PHP conf.d', () => {
  assert.match(read('docker/config/Dockerfile.api2'), /^COPY php-uploads\.ini \/usr\/local\/etc\/php\/conf\.d\/\s*$/m)
})

test('ADM-CMS-26 — upload_max_filesize and post_max_size accept the media library limit', () => {
  const ini = read('docker/config/php-uploads.ini')
  const limit = mediaMaxBytes()
  for (const key of ['upload_max_filesize', 'post_max_size']) {
    const value = iniValue(ini, key)
    assert.ok(value, `${key} absent de php-uploads.ini`)
    assert.ok(phpBytes(value) >= limit, `${key} = ${value} < ${limit} octets (MediaLibrary::MAX_BYTES)`)
  }
})
