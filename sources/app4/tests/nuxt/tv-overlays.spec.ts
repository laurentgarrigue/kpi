// TV → Incrustations: direct overlays (FEATURE_DIRECT_OVERLAY.md § 5bis) and options picked from lists.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { USelect } from '#components'
import DirectOverlays from '../../components/tv/DirectOverlays.vue'
import OverlaysTab from '../../components/tv/OverlaysTab.vue'
import { t } from './helpers'
import { bodyButton, track } from './modal-helpers'

const api = vi.hoisted(() => ({ get: vi.fn(), put: vi.fn(), del: vi.fn(), post: vi.fn() }))
mockNuxtImport('useApi', () => () => api)

const CHANNEL = 'bastia-1'
const choices = { blocks: ['score', 'clock'], teamFormat: ['club', 'inter'], background: ['transparent', 'magenta'], finalScoreDelay: [0, 5] }
const row = (overrides: Record<string, unknown>) => ({ pitch: null, blocks: null, team_format: null, background: null, final_score_delay: null, ...overrides })
const direct = {
  active: [{
    channel: CHANNEL, sentBy: 'U1',
    onAir: { matchId: 9, numero: 3, equipeA: 'Lyon', equipeB: 'Paris', statut: 'ON', sentAt: '2027-01-02T10:00:00+01:00', expiresAt: '2027-01-02T22:00:00+01:00' },
  }],
  channels: [CHANNEL, 'lyon-2'],
  settings: [row({ background: 'magenta' }), row({ pitch: CHANNEL, blocks: 'score', background: '#123456' })],
  defaults: { blocks: 'score,clock', teamFormat: 'club', background: 'transparent', finalScoreDelay: 5 },
  choices,
}
const event = {
  tokens: [{ id: 1, token: 'tok', pitch: '2', label: null, expires_at: null, revoked_at: null, last_used_at: null }],
  pitches: ['1', '2'], settings: [], defaults: { ...direct.defaults, blocks: null }, choices,
}

const mountIt = async (component: typeof DirectOverlays | typeof OverlaysTab, props = {}) => {
  const wrapper = track(await mountSuspended(component, { props, attachTo: document.body }))
  await flushPromises()
  return wrapper
}
const select = (wrapper: VueWrapper, id: string) => wrapper.findAllComponents(USelect).find(s => s.vm.$attrs['data-testid'] === id)!
const labels = (wrapper: VueWrapper, id: string) => (select(wrapper, id).props('items') as { label: string }[]).map(item => item.label)
const inherit = (value: string) => t('tv.overlays.inherit', { value })

beforeEach(() => {
  vi.clearAllMocks()
  api.get.mockResolvedValue(direct)
  api.put.mockResolvedValue({})
  api.del.mockResolvedValue({})
})

describe('direct overlays', () => {
  it('DIR-18: lists what is on air, and stops it after a confirmation', async () => {
    const wrapper = await mountIt(DirectOverlays)
    expect(wrapper.find('[data-testid=direct-active]').text()).toContain('3 · Lyon - Paris')

    const opened = vi.spyOn(window, 'open').mockReturnValue(null)
    await wrapper.find('[data-testid=direct-open]').trigger('click')
    expect(opened.mock.calls[0]![0]).toMatch(/\/live\/overlay\?pitch=bastia-1$/)

    await wrapper.find('[data-testid=direct-stop]').trigger('click')
    expect(api.del).not.toHaveBeenCalled()
    document.body.querySelector<HTMLButtonElement>('.fixed button.bg-danger-600')!.click()
    await flushPromises()

    expect(api.del).toHaveBeenCalledWith(`/admin/scoring/direct/${CHANNEL}?matchId=9`)
    expect(api.get).toHaveBeenCalledTimes(2)
  })

  it('DIR-16: names the inherited value, and saves the options of the chosen channel', async () => {
    const wrapper = await mountIt(DirectOverlays)
    expect(labels(wrapper, 'setting-background')[0]).toBe(inherit(t('tv.overlays.choice.background.transparent')))

    await wrapper.find('[data-testid=direct-configure]').trigger('click')
    // The channel inherits from « every channel »; its own value, older than the list, can still be kept.
    expect(labels(wrapper, 'setting-background')).toEqual([
      inherit(t('tv.overlays.choice.background.magenta')), t('tv.overlays.choice.background.transparent'), t('tv.overlays.choice.background.magenta'), '#123456',
    ])

    select(wrapper, 'setting-teamFormat').vm.$emit('update:modelValue', 'inter')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(api.put).toHaveBeenCalledWith('/admin/scoring/direct', {
      pitch: CHANNEL, blocks: ['score'], teamFormat: 'inter', background: '#123456', finalScoreDelay: null,
    })
  })
})

describe('overlays of an event', () => {
  const copiedLink = async () => {
    const write = vi.spyOn(navigator.clipboard, 'writeText').mockResolvedValue()
    const wrapper = await mountIt(OverlaysTab, { eventId: 77 })
    await wrapper.findAll('button').find(button => button.text() === t('tv.overlays.copy_url'))!.trigger('click')
    await flushPromises()
    return write.mock.calls.at(-1)![0]
  }

  it('offers the pitches and lifetimes as lists', async () => {
    api.get.mockResolvedValue(event)
    const wrapper = await mountIt(OverlaysTab, { eventId: 77 })

    expect(labels(wrapper, 'token-pitch')).toEqual([t('tv.overlays.all_pitches'), '1', '2'])
    bodyButton(t('tv.overlays.create_token'))!.click()
    await flushPromises()
    expect(api.post).toHaveBeenCalledWith('/admin/scoring/displays/77/tokens', { pitch: '', label: '', days: 7 })
  })

  it('writes the blocks in the link only while none are set', async () => {
    api.get.mockResolvedValue(event)
    expect(await copiedLink()).toContain('pitch=2&token=tok&blocks=score,clock,shotclock,penalty,next')

    api.get.mockResolvedValue({ ...event, settings: [row({ blocks: 'score' })] })
    expect(await copiedLink()).not.toContain('blocks=')
  })
})
