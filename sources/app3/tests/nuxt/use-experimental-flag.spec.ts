// app/composables/useExperimentalFlag.ts — « experimental preprod » banner (LAY-15), read from app4's marker on the same host.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent } from 'vue'
import { flushPromises } from '@vue/test-utils'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { useRuntimeConfig } from '#imports'
import { useExperimentalFlag } from '~/composables/useExperimentalFlag'

const publicConfig = () => useRuntimeConfig().public
let original: string

const NOW = new Date('2026-06-14T10:00:00Z')
const FLAG = { branch: 'feature/x', sha: 'abc', deployed_at: '2026-06-14T08:00:00Z', expires_at: '2026-06-14T12:30:00Z' }

const fetchFlag = vi.fn<(url: string, init?: RequestInit) => Promise<Response>>()
// The composable needs a component `setup` for its scope (timer disposal).
const banner = async () => {
  let result!: ReturnType<typeof useExperimentalFlag>
  const wrapper = await mountSuspended(defineComponent({
    setup() {
      result = useExperimentalFlag()
      return () => null
    },
  }))
  await flushPromises()
  return { result, wrapper }
}

beforeEach(() => {
  original = publicConfig().appEnv
  publicConfig().appEnv = 'preprod'
  vi.useFakeTimers({ toFake: ['Date', 'setInterval', 'clearInterval'] })
  vi.setSystemTime(NOW)
  fetchFlag.mockReset().mockResolvedValue(new Response(JSON.stringify(FLAG)))
  vi.stubGlobal('fetch', fetchFlag)
})

afterEach(() => {
  publicConfig().appEnv = original
  vi.useRealTimers()
  vi.unstubAllGlobals()
})

describe('useExperimentalFlag', () => {
  it('shows the deployed branch and the hours left, reading the file uncached', async () => {
    const { result } = await banner()
    expect(fetchFlag).toHaveBeenCalledWith('/admin2/experimental-flag.json', { cache: 'no-store' })
    expect(result.isExperimental.value).toBe(true)
    expect(result.flag.value?.branch).toBe('feature/x')
    expect(result.hoursLeft.value).toBe(3)
  })

  it('makes no request outside preprod', async () => {
    publicConfig().appEnv = 'production'
    const { result } = await banner()
    expect(fetchFlag).not.toHaveBeenCalled()
    expect(result.isExperimental.value).toBe(false)
    expect(result.hoursLeft.value).toBe(0)
  })

  it.each([
    ['the file is absent', () => new Response('', { status: 404 })],
    ['the file is not JSON', () => new Response('<html>')],
    ['the flag has expired', () => new Response(JSON.stringify({ ...FLAG, expires_at: '2026-06-14T09:00:00Z' }))],
  ])('shows nothing when %s', async (_case, reply) => {
    fetchFlag.mockResolvedValue(reply())
    expect((await banner()).result.isExperimental.value).toBe(false)
  })

  it('checks again every 5 minutes, and hides the banner once the preprod is back on main', async () => {
    const { result, wrapper } = await banner()
    fetchFlag.mockResolvedValue(new Response('', { status: 404 }))
    vi.advanceTimersByTime(5 * 60 * 1000)
    await flushPromises()
    expect(result.isExperimental.value).toBe(false)
    wrapper.unmount()
    vi.advanceTimersByTime(5 * 60 * 1000)
    expect(fetchFlag).toHaveBeenCalledTimes(2)
  })
})
