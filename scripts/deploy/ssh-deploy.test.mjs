// Déploiement via SSH depuis GitHub Actions (scripts/deploy/ssh-deploy.sh) — `make ci_scripts_test`
//
// Un faux `ssh` placé en tête du PATH simule le serveur : la commande `true` est la vérification de
// connexion, le reste est l'appel au wrapper. Son comportement est piloté par FAKE_SSH_PROBE et FAKE_SSH_RUN
// (code de sortie) ; chaque appel est journalisé dans FAKE_SSH_LOG.
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { spawnSync } from 'node:child_process'
import { mkdtempSync, writeFileSync, readFileSync, chmodSync, existsSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join, dirname } from 'node:path'
import { fileURLToPath } from 'node:url'

const SCRIPT = join(dirname(fileURLToPath(import.meta.url)), 'ssh-deploy.sh')
const SHA = 'a'.repeat(40)

function run ({ probe = 0, runCode = 0, env = {}, args = ['preprod', SHA] } = {}) {
  const dir = mkdtempSync(join(tmpdir(), 'ssh-deploy-'))
  const log = join(dir, 'ssh.log')
  const output = join(dir, 'github_output')
  writeFileSync(join(dir, 'ssh'), `#!/usr/bin/env bash
echo "$*" >> "$FAKE_SSH_LOG"
if [ "\${@: -1}" = "true" ]; then exit "$FAKE_SSH_PROBE"; fi
echo "sortie du wrapper"
exit "$FAKE_SSH_RUN"
`)
  chmodSync(join(dir, 'ssh'), 0o755)
  const result = spawnSync('bash', [SCRIPT, ...args], {
    encoding: 'utf8',
    env: {
      PATH: `${dir}:${process.env.PATH}`,
      HOME: dir,
      SSH_HOST: 'vps.example',
      SSH_USER: 'deploy',
      SSH_PORT: '2222',
      SSH_KEY: '-----BEGIN OPENSSH PRIVATE KEY-----\nfausse\n-----END OPENSSH PRIVATE KEY-----',
      GITHUB_OUTPUT: output,
      CONNECT_TRIES: '3',
      CONNECT_PAUSE: '0',
      FAKE_SSH_LOG: log,
      FAKE_SSH_PROBE: String(probe),
      FAKE_SSH_RUN: String(runCode),
      ...env,
    },
  })
  const calls = existsSync(log) ? readFileSync(log, 'utf8').trim().split('\n') : []
  const out = existsSync(output) ? readFileSync(output, 'utf8') : ''
  return { ...result, calls, result: (out.match(/^result=(.*)$/m) || [])[1] }
}

test('serveur joignable, wrapper OK : result=ok, code 0, wrapper appelé avec env et SHA', () => {
  const r = run()
  assert.equal(r.status, 0)
  assert.equal(r.result, 'ok')
  assert.equal(r.calls.length, 2)
  assert.match(r.calls[1], /-p 2222 /)
  assert.match(r.calls[1], / deploy@vps\.example \/home\/deploy\/deploy-wrapper\.sh preprod a{40}$/)
  assert.match(r.stdout, /sortie du wrapper/)
})

test('serveur injoignable à chaque essai : result=unreachable, wrapper jamais appelé', () => {
  const r = run({ probe: 255 })
  assert.equal(r.status, 1)
  assert.equal(r.result, 'unreachable')
  assert.equal(r.calls.length, 3)
  assert.ok(r.calls.every((c) => c.endsWith(' true')))
})

test('injoignable puis joignable au 2e essai : le déploiement a lieu', () => {
  // Faux ssh dont la sonde répond 255 au 1er appel, 0 ensuite (compteur dans un fichier).
  const dir = mkdtempSync(join(tmpdir(), 'ssh-deploy-flaky-'))
  const counter = join(dir, 'n')
  writeFileSync(counter, '0')
  writeFileSync(join(dir, 'ssh'), `#!/usr/bin/env bash
echo "$*" >> "$FAKE_SSH_LOG"
if [ "\${@: -1}" = "true" ]; then
  n=$(cat "${counter}"); echo $((n + 1)) > "${counter}"
  [ "$n" -ge 1 ] && exit 0 || exit 255
fi
exit 0
`)
  chmodSync(join(dir, 'ssh'), 0o755)
  const r = run({ env: { PATH: `${dir}:${process.env.PATH}` } })
  assert.equal(r.status, 0)
  assert.equal(r.result, 'ok')
  assert.equal(readFileSync(counter, 'utf8').trim(), '2')
})

test('wrapper en échec : result=failed avec son code de sortie', () => {
  const r = run({ runCode: 3 })
  assert.equal(r.status, 3)
  assert.equal(r.result, 'failed')
})

test('connexion perdue pendant le wrapper (255 après la sonde) : result=failed, pas unreachable', () => {
  const r = run({ runCode: 255 })
  assert.equal(r.status, 255)
  assert.equal(r.result, 'failed')
})

test('la clé est passée en fichier (-i), mode non interactif, délai de connexion borné', () => {
  const r = run()
  assert.match(r.calls[0], /-i \S+/)
  assert.match(r.calls[0], /StrictHostKeyChecking=accept-new/)
  assert.match(r.calls[0], /BatchMode=yes/)
  assert.match(r.calls[0], /ConnectTimeout=\d+/)
})

test('refuse un environnement ou un SHA invalide, sans se connecter', () => {
  for (const args of [['staging', SHA], ['preprod', 'abc'], ['production', `${SHA};rm`], ['preprod']]) {
    const r = run({ args })
    assert.equal(r.status, 2, `args ${args.join(' ')}`)
    assert.equal(r.calls.length, 0)
  }
})

test('variable SSH manquante : refus sans se connecter', () => {
  const r = run({ env: { SSH_HOST: '' } })
  assert.equal(r.status, 2)
  assert.equal(r.calls.length, 0)
})

// Le dépôt local a core.fileMode=false : un `chmod +x` n'y est pas enregistré. Sur le VPS (fileMode=true), un
// script en 100644 donne « Permission denied » au déploiement (Makefile, wrapper, workflows l'appellent
// directement). Corriger avec `git update-index --chmod=+x <fichier>`.
test('les scripts de scripts/deploy/ sont exécutables dans git (100755)', () => {
  const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..')
  const listing = spawnSync('git', ['ls-files', '-s', 'scripts/deploy/*.sh'], { cwd: root, encoding: 'utf8' })
  const entries = listing.stdout.trim().split('\n').filter(Boolean).map((l) => l.split(/\s+/))
  assert.ok(entries.length >= 3, 'scripts/deploy/*.sh introuvables')
  assert.deepEqual(entries.filter(([mode]) => mode !== '100755').map((e) => e[3]), [])
})
