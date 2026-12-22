// PWA-05 (DOC/specs/PWA_AUTO_UPDATE.md §8) et RTC-05 (DEPLOYMENT_ZERO_DOWNTIME.md § 7) — `make ci_scripts_test`
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { findBuildTimeConfig, findSilentActivation } from './check-sw-prompt.mjs'

// Shapes emitted by workbox-build (generateSW), minified as in .output/public/sw.js.
const PROMPT_SW = 'define(["./workbox-1"],(function(e){"use strict";self.addEventListener("message",(e=>{e.data&&"SKIP_WAITING"===e.data.type&&self.skipWaiting()})),e.precacheAndRoute([],{})}));'
const AUTO_UPDATE_SW = 'define(["./workbox-1"],(function(e){"use strict";self.skipWaiting(),e.clientsClaim(),e.precacheAndRoute([],{})}));'

test('PWA-05 un worker prompt (skipWaiting sur message SKIP_WAITING) est accepté', () => {
  assert.deepEqual(findSilentActivation(PROMPT_SW), [])
})

test('PWA-05 un worker autoUpdate (skipWaiting + clientsClaim directs) est refusé', () => {
  assert.deepEqual(findSilentActivation(AUTO_UPDATE_SW), ['skipWaiting()', 'clientsClaim()'])
})

test('PWA-05 un clientsClaim seul est refusé', () => {
  assert.deepEqual(findSilentActivation(PROMPT_SW.replace('e.precacheAndRoute', 'e.clientsClaim(),e.precacheAndRoute')), ['clientsClaim()'])
})

// Route rules as workbox-build emits them (app2, before and after lot L2).
const PATH_RULE = 'e.registerRoute((({url:e})=>/^\\/api2?\\//.test(e.pathname)),new e.NetworkOnly,"GET")'
const DOMAIN_RULE = 'e.registerRoute(/^https:\\/\\/kpi\\.localhost\\/api2\\/.*/i,new e.NetworkOnly,"GET")'

test('RTC-05 un worker aux règles par chemin, sans config, est accepté', () => {
  assert.deepEqual(findBuildTimeConfig(PROMPT_SW.replace('e.precacheAndRoute', `${PATH_RULE},e.precacheAndRoute`)), [])
})

test('RTC-05 une règle construite depuis le domaine de l’API du build est refusée', () => {
  assert.deepEqual(findBuildTimeConfig(DOMAIN_RULE), ['https:\\/\\/kpi\\.localhost\\/api2\\/.*/i'])
})

test('RTC-05 une URL absolue en chaîne est refusée', () => {
  assert.deepEqual(findBuildTimeConfig('fetch("https://www.example.org/api2/x")'), ['https://www.example.org/api2/x'])
})

test('RTC-05 runtime-config.json dans le worker (precache ou règle) est refusé', () => {
  assert.deepEqual(findBuildTimeConfig('e.precacheAndRoute([{url:"runtime-config.json",revision:"1"}],{})'), ['runtime-config.json'])
})
