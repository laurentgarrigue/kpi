// Le worker d'événements n'a pas l'APP_ENV du service api2 : sans variable à lui, il lit sources/api2/.env
// (« dev » en préprod) et, lancé avec --no-debug, charge un conteneur compilé que rien n'invalide ni ne vide
// (crash-loop en préprod le 02/01/2027). En préprod et en prod il doit tourner comme api2.
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const compose = (name) => readFileSync(new URL(`../../docker/${name}`, import.meta.url), 'utf8')

function serviceBlock(yaml, service) {
    const lines = yaml.split('\n')
    const start = lines.indexOf(`    ${service}:`)
    assert.notEqual(start, -1, `service ${service} absent`)
    const end = lines.findIndex((line, index) => index > start && /^ {0,4}[\w-]+:/.test(line))
    return lines.slice(start, end === -1 ? undefined : end).join('\n')
}

for (const name of ['compose.preprod.yaml', 'compose.prod.yaml']) {
    test(`${name} : le worker d'événements tourne en APP_ENV=prod, sans debug`, () => {
        const block = serviceBlock(compose(name), 'event-cache-worker')
        assert.match(block, /^\s+- APP_ENV=prod$/m)
        assert.match(block, /^\s+- APP_DEBUG=0$/m)
    })
}
