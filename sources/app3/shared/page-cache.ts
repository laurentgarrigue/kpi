/**
 * Storage of the page cache filled by the route rules (nuxt.config.ts), mounted on Nitro's `cache` storage
 * (SITE_PLATFORM.md § 4.1, PLT-08). Nitro's default is an unbounded in-memory map that never drops expired pages:
 * once crawlers walk every season × competition × tab × language × query, the Node heap reaches its limit and the
 * server restarts every hour. A least-recently-used cache keeps it bounded, in bytes and in entries.
 */
const MEBIBYTE = 1024 * 1024

export const PAGE_CACHE_STORAGE = {
  driver: 'lru-cache',
  /** Total size of the cached pages (HTML and payloads), well below the 2 GB Node heap. */
  maxSize: 128 * MEBIBYTE,
  /** Upper bound on the number of entries, so that many small payloads cannot outgrow the size accounting. */
  max: 10_000,
} as const
