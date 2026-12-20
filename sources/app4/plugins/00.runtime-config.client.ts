import { loadRuntimeConfig } from '../utils/runtimeConfig'

/**
 * Lays the server's runtime config over the build values, before any other plugin (Matomo, token refresh) and any API call
 * (DEPLOYMENT_ZERO_DOWNTIME.md § 5.2, RTC-04): `00.` and `enforce: 'pre'` run it first, and Nuxt awaits it.
 * `baseUrl` stays a build value (PWA manifest, asset paths).
 */
export const RUNTIME_CONFIG_KEYS = ['api2BaseUrl', 'legacyBaseUrl', 'app2BaseUrl', 'publicSiteUrl', 'matomoUrl', 'matomoSiteId', 'appEnv'] as const

export default defineNuxtPlugin({
  name: 'kpi:runtime-config',
  enforce: 'pre',
  async setup() {
    const config = useRuntimeConfig().public
    const values = await loadRuntimeConfig({
      url: `${(config.baseUrl as string) || ''}/runtime-config.json`,
      keys: RUNTIME_CONFIG_KEYS,
      fetch: (url, init) => window.fetch(url, init),
      // Accessing window.localStorage itself can throw (blocked storage): loadRuntimeConfig catches it.
      storage: {
        getItem: key => window.localStorage.getItem(key),
        setItem: (key, value) => window.localStorage.setItem(key, value),
      },
    })
    Object.assign(config, values)
  },
})
