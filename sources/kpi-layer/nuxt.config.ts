import { fileURLToPath } from 'node:url'

// kpi-layer — shared Nuxt layer (README.md). Consumed by app3 first; app2/app4 adopt it in phase 6.
export default defineNuxtConfig({
  // Explicit imports of the layer's non auto-imported modules (e.g. `#kpi-layer/utils/results/games`).
  alias: { '#kpi-layer': fileURLToPath(new URL('./app', import.meta.url)) },
  // KPI's own pictograms, `kpi:<file>`: the event pictogram is the source copied to app2/app4/api2
  // (FEATURE_EVENT_PICTOGRAM.md § 3, make event_icon_sync).
  icon: {
    customCollections: [{ prefix: 'kpi', dir: fileURLToPath(new URL('./app/assets/icons', import.meta.url)) }],
    clientBundle: { includeCustomCollections: true },
  },
  runtimeConfig: {
    // Server-side api2 URL on the Docker network (no Traefik, no /api2 prefix). Overridden by NUXT_API2_INTERNAL_URL.
    api2InternalUrl: '',
    public: {
      // Browser-side api2 URL. Overridden by NUXT_PUBLIC_API2_BASE_URL.
      api2BaseUrl: 'https://kpi.localhost/api2',
      // Matomo, cookie-free: off unless both are set (FEATURE_ANALYTICS.md § 4). NUXT_PUBLIC_MATOMO_URL / _SITE_ID.
      matomoUrl: '',
      matomoSiteId: '',
    },
  },
})
