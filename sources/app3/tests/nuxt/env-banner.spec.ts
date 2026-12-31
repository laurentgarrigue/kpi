// Environment banner (dev / preprod), with the « experimental preprod » details.
import { describe, expect, it } from 'vitest'
import { ref } from 'vue'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { useRuntimeConfig } from '#imports'
import SiteEnvBanner from '~/components/site/SiteEnvBanner.vue'

const state = {
  flag: ref<{ branch: string, sha: string, deployed_at: string, expires_at: string } | null>(null),
  isExperimental: ref(false),
  hoursLeft: ref(0),
}

mockNuxtImport('useExperimentalFlag', () => () => state)

const mountBanner = (appEnv: string, branch: string | null = null) => {
  useRuntimeConfig().public.appEnv = appEnv
  state.flag.value = branch ? { branch, sha: 'abcdef1234567', deployed_at: '', expires_at: '' } : null
  state.isExperimental.value = branch !== null
  return mountSuspended(SiteEnvBanner)
}

const BANNER = '[data-testid="env-banner"]'

describe('SiteEnvBanner', () => {
  it('is absent in production', async () => {
    expect((await mountBanner('production')).find(BANNER).exists()).toBe(false)
  })

  it('is violet in preprod and yellow in dev', async () => {
    expect((await mountBanner('preprod')).get(BANNER).classes()).toContain('bg-preprod')
    expect((await mountBanner('development')).get(BANNER).classes()).toContain('bg-yellow-400')
  })

  it('names the deployed branch and the short sha on an experimental preprod', async () => {
    const text = (await mountBanner('preprod', 'feature/scoring')).get(BANNER).text()
    expect(text).toContain('feature/scoring')
    expect(text).toContain('abcdef1')
    expect(text).not.toContain('abcdef12')
  })
})
