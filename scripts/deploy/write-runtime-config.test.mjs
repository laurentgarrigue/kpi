// RTC-06 (DOC/specs/DEPLOYMENT_ZERO_DOWNTIME.md § 7) — `make ci_scripts_test`, job CI `tests-ci-scripts`.
//
// Exerce scripts/deploy/write-runtime-config.sh sur une arborescence temporaire (KPI_ROOT) : il lit
// docker/.env et écrit sources/<app>/runtime-config.json, lu par app2 et app4 au démarrage (§ 5.4).
import { test, describe, beforeEach, afterEach } from 'node:test'
import assert from 'node:assert/strict'
import { spawnSync } from 'node:child_process'
import { mkdtempSync, mkdirSync, writeFileSync, readFileSync, rmSync, existsSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const SCRIPT = join(dirname(fileURLToPath(import.meta.url)), 'write-runtime-config.sh')

const VALID_ENV = {
  KPI_ENV: 'preprod',
  MATOMO_URL: 'https://matomo.example.org',
  APP2_API_BASE_URL: 'https://preprod.example.org/api2',
  APP2_BACKEND_BASE_URL: 'https://preprod.example.org',
  APP2_PUBLIC_SITE_URL: 'https://preprod.example.org',
  APP2_MATOMO_SITE_ID: '4',
  APP4_API2_BASE_URL: 'https://preprod.example.org/api2',
  APP4_LEGACY_BASE_URL: 'https://preprod.example.org',
  APP4_APP2_BASE_URL: 'https://app-preprod.example.org',
  APP4_PUBLIC_SITE_URL: 'https://preprod.example.org',
  APP4_MATOMO_SITE_ID: '5',
}

let root
const configFile = (app) => join(root, 'sources', app, 'runtime-config.json')
const writeEnv = (vars, extra = '') => writeFileSync(
  join(root, 'docker', '.env'),
  `# docker/.env\nAPPLICATION_NAME=kpi_preprod\n${Object.entries(vars).map(([k, v]) => `${k}=${v}`).join('\n')}\n${extra}`,
)
const run = (...args) => spawnSync('bash', [SCRIPT, ...args], {
  env: { ...process.env, KPI_ROOT: root },
  encoding: 'utf8',
})
const runOk = (...args) => {
  const result = run(...args)
  assert.equal(result.status, 0, result.stderr)
  return result
}

beforeEach(() => {
  root = mkdtempSync(join(tmpdir(), 'kpi-runtime-config-'))
  for (const dir of ['docker', 'sources/app2', 'sources/app4']) mkdirSync(join(root, dir), { recursive: true })
})
afterEach(() => rmSync(root, { recursive: true, force: true }))

describe('écriture (RTC-06)', () => {
  test('écrit la config d’app2 et d’app4 depuis docker/.env, clés triées', () => {
    writeEnv(VALID_ENV)

    runOk('all')

    assert.equal(readFileSync(configFile('app2'), 'utf8'), `${JSON.stringify({
      apiBaseUrl: 'https://preprod.example.org/api2',
      appEnv: 'preprod',
      backendBaseUrl: 'https://preprod.example.org',
      matomoSiteId: '4',
      matomoUrl: 'https://matomo.example.org',
      publicSiteUrl: 'https://preprod.example.org',
    }, null, 2)}\n`)
    assert.deepEqual(JSON.parse(readFileSync(configFile('app4'), 'utf8')), {
      api2BaseUrl: 'https://preprod.example.org/api2',
      app2BaseUrl: 'https://app-preprod.example.org',
      appEnv: 'preprod',
      legacyBaseUrl: 'https://preprod.example.org',
      matomoSiteId: '5',
      matomoUrl: 'https://matomo.example.org',
      publicSiteUrl: 'https://preprod.example.org',
    })
  })

  test('une seule app quand elle est nommée', () => {
    writeEnv(VALID_ENV)

    runOk('app2')

    assert.ok(existsSync(configFile('app2')))
    assert.ok(!existsSync(configFile('app4')))
  })

  test('valeurs entre guillemets et dernière occurrence d’une variable, comme docker compose', () => {
    writeEnv({ ...VALID_ENV, KPI_ENV: 'preprod' }, 'KPI_ENV="production"\nAPP2_MATOMO_SITE_ID=\'7\'\n')

    runOk('app2')

    const config = JSON.parse(readFileSync(configFile('app2'), 'utf8'))
    assert.equal(config.appEnv, 'production')
    assert.equal(config.matomoSiteId, '7')
  })

  test('Matomo vide accepté (Matomo coupé)', () => {
    writeEnv({ ...VALID_ENV, MATOMO_URL: '', APP2_MATOMO_SITE_ID: '' })

    runOk('app2')

    const config = JSON.parse(readFileSync(configFile('app2'), 'utf8'))
    assert.equal(config.matomoUrl, '')
    assert.equal(config.matomoSiteId, '')
  })
})

describe('refus (RTC-06) : échec et fichier existant conservé', () => {
  const REFUSED = [
    ['URL sans schéma', { APP2_API_BASE_URL: 'preprod.example.org/api2' }, 'APP2_API_BASE_URL'],
    ['URL avec / final', { APP2_BACKEND_BASE_URL: 'https://preprod.example.org/' }, 'APP2_BACKEND_BASE_URL'],
    ['URL avec un guillemet', { APP2_PUBLIC_SITE_URL: 'https://x.org/"a' }, 'APP2_PUBLIC_SITE_URL'],
    ['URL avec une espace', { APP2_API_BASE_URL: 'https://x.org/a b' }, 'APP2_API_BASE_URL'],
    ['URL obligatoire vide', { APP2_API_BASE_URL: '' }, 'APP2_API_BASE_URL'],
    ['Matomo invalide', { MATOMO_URL: 'matomo.example.org' }, 'MATOMO_URL'],
    ['site Matomo non numérique', { APP2_MATOMO_SITE_ID: '4a' }, 'APP2_MATOMO_SITE_ID'],
    ['KPI_ENV inconnu', { KPI_ENV: 'staging' }, 'KPI_ENV'],
  ]

  for (const [label, override, variable] of REFUSED) {
    test(label, () => {
      writeFileSync(configFile('app2'), '{"previous":true}\n')
      writeEnv({ ...VALID_ENV, ...override })

      const result = run('app2')

      assert.notEqual(result.status, 0)
      assert.match(result.stderr, new RegExp(variable))
      assert.equal(readFileSync(configFile('app2'), 'utf8'), '{"previous":true}\n')
    })
  }

  test('variable absente de docker/.env', () => {
    const { APP4_LEGACY_BASE_URL, ...rest } = VALID_ENV
    writeEnv(rest)

    const result = run('app4')

    assert.notEqual(result.status, 0)
    assert.match(result.stderr, /APP4_LEGACY_BASE_URL/)
    assert.ok(!existsSync(configFile('app4')))
  })

  test('une app refusée n’empêche pas de signaler l’échec global, l’autre est écrite', () => {
    writeEnv({ ...VALID_ENV, APP4_MATOMO_SITE_ID: 'x' })

    const result = run('all')

    assert.notEqual(result.status, 0)
    assert.ok(existsSync(configFile('app2')))
    assert.ok(!existsSync(configFile('app4')))
  })

  test('app inconnue', () => {
    writeEnv(VALID_ENV)
    assert.notEqual(run('app3').status, 0)
  })

  test('docker/.env absent', () => {
    assert.notEqual(run('app2').status, 0)
  })
})
