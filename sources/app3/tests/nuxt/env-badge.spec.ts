// LAY-15 (SITE_LAYOUT.md) — « Dev » / « Préprod » badge.
import { describe, expect, it } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { useRuntimeConfig } from '#imports'
import SiteEnvBadge from '~/components/site/SiteEnvBadge.vue'

const mountBadge = (appEnv: string) => {
  useRuntimeConfig().public.appEnv = appEnv
  return mountSuspended(SiteEnvBadge)
}

describe('SiteEnvBadge', () => {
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
