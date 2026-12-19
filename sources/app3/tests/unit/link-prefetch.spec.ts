import { describe, expect, it } from 'vitest'
import { LINK_PREFETCH_ON } from '../../shared/link-prefetch'

describe('link prefetch (SITE_PLATFORM.md § 8)', () => {
  it('PLT-09: links prefetch on hover or focus, not as soon as they are visible', () => {
    expect(LINK_PREFETCH_ON.interaction).toBe(true)
    expect(LINK_PREFETCH_ON.visibility).toBe(false)
  })
})
