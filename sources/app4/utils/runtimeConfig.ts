/**
 * Runtime config, read at startup instead of the values frozen at build time (DEPLOYMENT_ZERO_DOWNTIME.md § 5.2):
 * the same build then runs in preprod and in prod. The server writes `<baseURL>runtime-config.json`
 * (`make runtime_config_write`); `plugins/00.runtime-config.client.ts` applies what this module returns.
 * Copied as is into app2/utils/ and app4/utils/ (each app passes its own keys), like matomo.ts.
 */

/** Last valid config, used when the network is down (offline PWA). */
export const RUNTIME_CONFIG_STORAGE_KEY = 'kpi-runtime-config'

export type RuntimeConfigValues = Record<string, string>

interface KeyValueStorage {
  getItem(key: string): string | null
  setItem(key: string, value: string): void
}

interface LoadOptions {
  url: string
  /** Allowed keys (whitelist); anything else is ignored. */
  keys: readonly string[]
  fetch: (url: string, init: RequestInit) => Promise<Response>
  storage: KeyValueStorage
}

/** Keeps the allowed keys whose value is a string (RTC-02). */
export const pickRuntimeConfig = (raw: unknown, keys: readonly string[]): RuntimeConfigValues => {
  if (typeof raw !== 'object' || raw === null || Array.isArray(raw)) return {}
  const values = raw as Record<string, unknown>
  return Object.fromEntries(
    keys.flatMap(key => (typeof values[key] === 'string' ? [[key, values[key] as string]] : [])),
  )
}

const readLastKnown = (storage: KeyValueStorage, keys: readonly string[]): RuntimeConfigValues => {
  try {
    return pickRuntimeConfig(JSON.parse(storage.getItem(RUNTIME_CONFIG_STORAGE_KEY) ?? 'null'), keys)
  } catch {
    return {}
  }
}

const rememberLastKnown = (storage: KeyValueStorage, values: RuntimeConfigValues) => {
  try {
    storage.setItem(RUNTIME_CONFIG_STORAGE_KEY, JSON.stringify(values))
  } catch {
    // Private browsing or full storage: the values read are still used for this visit.
  }
}

/**
 * The values to lay over the build's (RTC-01, RTC-03): empty means "keep the build values".
 *  - valid file → its values, remembered as the last known config;
 *  - network error (offline) → the last known config, else nothing;
 *  - missing file (404, dev), other HTTP error, unreadable JSON → nothing.
 */
export const loadRuntimeConfig = async ({ url, keys, fetch, storage }: LoadOptions): Promise<RuntimeConfigValues> => {
  let response: Response
  try {
    response = await fetch(url, { cache: 'no-store' })
  } catch {
    return readLastKnown(storage, keys)
  }
  if (!response.ok) return {}

  let body: unknown
  try {
    body = await response.json()
  } catch {
    return {}
  }
  const values = pickRuntimeConfig(body, keys)
  rememberLastKnown(storage, values)
  return values
}
