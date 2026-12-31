// DOC/specs/PWA_AUTO_UPDATE.md twin apps: app2 — « Dev » / « Préprod » badge.
import { describe, expect, it } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { useRuntimeConfig } from '#imports'
import EnvBadge from '../../components/EnvBadge.vue'

const mountBadge = (appEnv: string) => {
  useRuntimeConfig().public.appEnv = appEnv
  return mountSuspended(EnvBadge)
}

describe('EnvBadge', () => {
  it('is hidden in production', async () => {
    const wrapper = await mountBadge('production')
    expect(wrapper.find('[data-testid="env-badge"]').exists()).toBe(false)
  })

  it('shows « Préprod » in the preprod violet', async () => {
    const badge = (await mountBadge('preprod')).get('[data-testid="env-badge"]')
    expect(badge.text()).toBe('Préprod')
    expect(badge.classes()).toContain('bg-preprod')
  })

  it('shows « Dev » in yellow', async () => {
    const badge = (await mountBadge('development')).get('[data-testid="env-badge"]')
    expect(badge.text()).toBe('Dev')
    expect(badge.classes()).toContain('bg-yellow-400')
  })
})
