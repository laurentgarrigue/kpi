import { describe, expect, it, vi } from 'vitest'
import { loadRuntimeConfig, pickRuntimeConfig, RUNTIME_CONFIG_STORAGE_KEY } from '../../utils/runtimeConfig'

// RTC-01 à RTC-03 (DOC/specs/DEPLOYMENT_ZERO_DOWNTIME.md § 7) : config lue au démarrage, liste blanche, replis.

const KEYS = ['apiBaseUrl', 'appEnv'] as const
const URL = '/runtime-config.json'

const memoryStorage = (initial: Record<string, string> = {}) => {
  const items = new Map(Object.entries(initial))
  return {
    getItem: (key: string) => items.get(key) ?? null,
    setItem: vi.fn((key: string, value: string) => { items.set(key, value) }),
    items,
  }
}
const answer = (status: number, body: unknown) => vi.fn(async () => new Response(
  typeof body === 'string' ? body : JSON.stringify(body),
  { status, headers: { 'content-type': 'application/json' } },
))
const offline = () => vi.fn(async () => { throw new TypeError('Failed to fetch') })

describe('pickRuntimeConfig (RTC-02)', () => {
  it('ne garde que les clés de la liste blanche dont la valeur est une chaîne', () => {
    expect(pickRuntimeConfig({
      apiBaseUrl: 'https://www.example.org/api2',
      appEnv: 42,
      baseUrl: '/autre',
      secret: 'x',
    }, KEYS)).toEqual({ apiBaseUrl: 'https://www.example.org/api2' })
  })

  it('ignore ce qui n’est pas un objet', () => {
    expect(pickRuntimeConfig(null, KEYS)).toEqual({})
    expect(pickRuntimeConfig(['apiBaseUrl'], KEYS)).toEqual({})
    expect(pickRuntimeConfig('apiBaseUrl', KEYS)).toEqual({})
  })
})

describe('loadRuntimeConfig', () => {
  it('RTC-01 : un fichier valide donne ses valeurs, lu sans cache, et met à jour la dernière config connue', async () => {
    const fetch = answer(200, { apiBaseUrl: 'https://preprod.example.org/api2', appEnv: 'preprod', other: 'x' })
    const storage = memoryStorage()

    const config = await loadRuntimeConfig({ url: URL, keys: KEYS, fetch, storage })

    expect(config).toEqual({ apiBaseUrl: 'https://preprod.example.org/api2', appEnv: 'preprod' })
    expect(fetch).toHaveBeenCalledWith(URL, { cache: 'no-store' })
    expect(JSON.parse(storage.items.get(RUNTIME_CONFIG_STORAGE_KEY)!)).toEqual(config)
  })

  it('RTC-03 : fichier absent (404, cas du dev) → valeurs du build, même avec une config connue', async () => {
    const storage = memoryStorage({ [RUNTIME_CONFIG_STORAGE_KEY]: '{"appEnv":"preprod"}' })

    expect(await loadRuntimeConfig({ url: URL, keys: KEYS, fetch: answer(404, 'Not Found'), storage })).toEqual({})
    expect(storage.setItem).not.toHaveBeenCalled()
  })

  it('RTC-03 : erreur réseau (hors ligne) → dernière config connue, filtrée par la liste blanche', async () => {
    const storage = memoryStorage({ [RUNTIME_CONFIG_STORAGE_KEY]: '{"appEnv":"preprod","other":"x"}' })

    expect(await loadRuntimeConfig({ url: URL, keys: KEYS, fetch: offline(), storage })).toEqual({ appEnv: 'preprod' })
  })

  it('RTC-03 : erreur réseau sans config connue (ou illisible) → valeurs du build', async () => {
    expect(await loadRuntimeConfig({ url: URL, keys: KEYS, fetch: offline(), storage: memoryStorage() })).toEqual({})
    const broken = memoryStorage({ [RUNTIME_CONFIG_STORAGE_KEY]: '{oops' })
    expect(await loadRuntimeConfig({ url: URL, keys: KEYS, fetch: offline(), storage: broken })).toEqual({})
  })

  it('RTC-03 : autre erreur HTTP ou JSON illisible → valeurs du build, dernière config connue intacte', async () => {
    const storage = memoryStorage({ [RUNTIME_CONFIG_STORAGE_KEY]: '{"appEnv":"preprod"}' })

    expect(await loadRuntimeConfig({ url: URL, keys: KEYS, fetch: answer(500, 'boom'), storage })).toEqual({})
    expect(await loadRuntimeConfig({ url: URL, keys: KEYS, fetch: answer(200, '<html>'), storage })).toEqual({})
    expect(storage.setItem).not.toHaveBeenCalled()
  })

  it('stockage indisponible (navigation privée) : la config lue reste utilisée', async () => {
    const storage = {
      getItem: () => { throw new Error('SecurityError') },
      setItem: () => { throw new Error('QuotaExceededError') },
    }

    expect(await loadRuntimeConfig({ url: URL, keys: KEYS, fetch: answer(200, { appEnv: 'production' }), storage }))
      .toEqual({ appEnv: 'production' })
    expect(await loadRuntimeConfig({ url: URL, keys: KEYS, fetch: offline(), storage })).toEqual({})
  })
})
