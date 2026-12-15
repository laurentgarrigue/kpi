// Component test (project `nuxt`): « Fiabilité de la saisie par compétition », FEATURE_MATCH_MEDALS.md § 13.12 (MED-112).
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import MedalReliability from '../../components/MedalReliability.vue'

const api = { get: vi.fn(), put: vi.fn() }
const toast = { add: vi.fn() }
mockNuxtImport('useApi', () => () => api)
mockNuxtImport('useToast', () => () => toast)

const row = (code: string, extra: Record<string, unknown> = {}) => ({
  code, label: `Compétition ${code}`, games: 55, reliable: 23, unreliable_percent: 58, issues: { compressed: 32 }, listed: false, applied: false, ...extra,
})

const open = async (untimed: string[] = ['T-3RIV']) => {
  const wrapper = await mountSuspended(MedalReliability, { props: { season: '2026', untimed } })
  const details = wrapper.find('details')
  ;(details.element as HTMLDetailsElement).open = true
  await details.trigger('toggle')
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  vi.resetAllMocks()
  api.get.mockResolvedValue({ competitions: [row('REG05'), row('N1H', { reliable: 50, unreliable_percent: 9, issues: {} })] })
  api.put.mockResolvedValue({})
})

describe('MedalReliability', () => {
  it('loads the competitions of the season when opened, the least reliable first, with their issues', async () => {
    const wrapper = await open()

    expect(api.get).toHaveBeenCalledWith('/admin/medals/seasons/2026/reliability')
    const rows = wrapper.findAll('tbody tr')
    expect(rows).toHaveLength(2)
    expect(rows[0]!.text()).toContain('REG05')
    expect(rows[0]!.text()).toContain('42 %')
    expect(rows[0]!.text()).toContain('32')
  })

  it('MED-112: profile 1 declares a competition without a real clock, keeping the others, then tells the page', async () => {
    const wrapper = await open()

    await wrapper.findAll('tbody button')[0]!.trigger('click')
    await flushPromises()

    expect(api.put).toHaveBeenCalledWith('/admin/medals/thresholds', { changes: { untimedCompetitions: ['T-3RIV', 'REG05'] } })
    expect(wrapper.emitted('changed')).toHaveLength(1)
    expect(api.get).toHaveBeenCalledTimes(2)
  })

  it('says when the save fails', async () => {
    api.put.mockRejectedValue(new Error('500'))
    const wrapper = await open()

    await wrapper.findAll('tbody button')[0]!.trigger('click')
    await flushPromises()

    expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ color: 'error' }))
    expect(wrapper.emitted('changed')).toBeUndefined()
  })
})
