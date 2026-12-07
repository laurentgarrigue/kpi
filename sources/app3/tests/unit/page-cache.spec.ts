import { describe, expect, it } from 'vitest'
import { createStorage } from 'unstorage'
import lruCacheDriver from 'unstorage/drivers/lru-cache'
import { PAGE_CACHE_STORAGE } from '../../shared/page-cache'

const KIBIBYTE = 1024

describe('page cache storage (SITE_PLATFORM.md § 4.1)', () => {
  it('PLT-08: beyond its size limit, the least recently used pages are evicted and the rest stays listable', async () => {
    const { driver: _driver, ...options } = PAGE_CACHE_STORAGE
    const storage = createStorage({ driver: lruCacheDriver(options) })
    const page = 'x'.repeat(256 * KIBIBYTE)
    const written = Math.ceil(PAGE_CACHE_STORAGE.maxSize / page.length) + 10
    const keyOf = (index: number) => `nitro:routes:_:competitions${index}.hash.json`

    for (let index = 0; index < written; index++) {
      await storage.setItem(keyOf(index), page)
    }

    const keys = await storage.getKeys('nitro:routes')
    expect(keys.length).toBeLessThan(written)
    expect(keys.length * page.length).toBeLessThanOrEqual(PAGE_CACHE_STORAGE.maxSize)
    expect(keys).toContain(keyOf(written - 1))
    expect(keys).not.toContain(keyOf(0))
  })
})
