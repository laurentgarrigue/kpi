// plugins/00.runtime-config.client.ts — RTC-01 et RTC-04 (DOC/specs/DEPLOYMENT_ZERO_DOWNTIME.md § 7).
import { readdirSync } from 'node:fs'
import { join } from 'node:path'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { useNuxtApp, useRuntimeConfig } from '#imports'
import runtimeConfigPlugin, { RUNTIME_CONFIG_KEYS } from '../../plugins/00.runtime-config.client'
import { RUNTIME_CONFIG_STORAGE_KEY } from '../../utils/runtimeConfig'

// The nuxt environment serves the modules over http: import.meta.url is not a file path. Tests run from the app root.
const PLUGINS_DIR = join(process.cwd(), 'plugins')
const publicConfig = () => useRuntimeConfig().public
let original: Record<string, unknown>

const fetchConfig = vi.fn<(url: string, init?: RequestInit) => Promise<Response>>()
const runPlugin = () => useNuxtApp().runWithContext(() => (runtimeConfigPlugin as unknown as (app: unknown) => Promise<unknown>)(useNuxtApp()))

beforeEach(() => {
  original = { ...publicConfig() }
  window.localStorage.removeItem(RUNTIME_CONFIG_STORAGE_KEY)
  fetchConfig.mockReset()
  vi.stubGlobal('fetch', fetchConfig)
})

afterEach(() => {
  Object.assign(publicConfig(), original)
  vi.unstubAllGlobals()
})

describe('plugin runtime-config', () => {
  it('RTC-01 : lit <baseUrl>/runtime-config.json et remplace les valeurs du build, baseUrl compris non', async () => {
    Object.assign(publicConfig(), { baseUrl: '/admin2' })
    fetchConfig.mockResolvedValue(new Response(JSON.stringify({
      api2BaseUrl: 'https://preprod.example.org/api2',
      matomoUrl: 'https://matomo.example.org',
      matomoSiteId: '3',
      appEnv: 'preprod',
      baseUrl: '/ailleurs',
    })))

    await runPlugin()

    expect(fetchConfig).toHaveBeenCalledWith('/admin2/runtime-config.json', { cache: 'no-store' })
    expect(publicConfig()).toMatchObject({
      api2BaseUrl: 'https://preprod.example.org/api2',
      matomoUrl: 'https://matomo.example.org',
      matomoSiteId: '3',
      appEnv: 'preprod',
      baseUrl: '/admin2',
    })
  })

  it('RTC-03 : fichier absent → valeurs du build inchangées', async () => {
    const before = { ...publicConfig() }
    fetchConfig.mockResolvedValue(new Response('Not Found', { status: 404 }))

    await runPlugin()

    expect(publicConfig()).toEqual(before)
  })

  it('RTC-04 : passe avant les autres plugins (Matomo, rafraîchissement du jeton) : `00.` en tête du dossier et enforce pre', () => {
    const plugins = readdirSync(PLUGINS_DIR).sort()
    expect(plugins[0]).toBe('00.runtime-config.client.ts')
    expect((runtimeConfigPlugin as unknown as { enforce?: string }).enforce).toBe('pre')
  })

  it('liste blanche : des clés publiques du build (§ 5.1), jamais baseUrl (fixée au build)', () => {
    expect(Object.keys(original)).toEqual(expect.arrayContaining([...RUNTIME_CONFIG_KEYS]))
    expect(RUNTIME_CONFIG_KEYS).not.toContain('baseUrl')
  })
})
