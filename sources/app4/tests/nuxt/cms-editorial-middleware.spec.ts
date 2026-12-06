// PAGE_CMS.md ADM-CMS-01 — editorial guard: articles, pages, media, forms for an Editor or profile 1–2; menu, home
// blocks, redirections and categories (`editorialSuperAdmin`) for profile 1 only.
import { beforeEach, describe, expect, it } from 'vitest'
import type { RouteLocationNormalized } from 'vue-router'
import editorial from '../../middleware/editorial'
import { useAuthStore } from '../../stores/authStore'

const route = (editorialSuperAdmin: boolean) => ({ meta: { editorialSuperAdmin } }) as unknown as RouteLocationNormalized
const allowed = (superAdminPage: boolean) => editorial(route(superAdminPage), route(false)) === undefined
const signIn = (profile: number, capabilities: string[] = []) => {
  useAuthStore().$patch({ user: { profile, capabilities } as never, effectiveProfile: null })
}

describe('editorial middleware', () => {
  beforeEach(() => useAuthStore().$reset())

  it('opens the site structure screens to profile 1 only', () => {
    signIn(1)
    expect(allowed(true)).toBe(true)
    signIn(2)
    expect(allowed(true)).toBe(false)
    signIn(8, ['editor'])
    expect(allowed(true)).toBe(false)
  })

  it('opens the contents to profile 2 and to an Editor, not to the others', () => {
    signIn(2)
    expect(allowed(false)).toBe(true)
    signIn(8, ['editor'])
    expect(allowed(false)).toBe(true)
    signIn(8)
    expect(allowed(false)).toBe(false)
  })
})
