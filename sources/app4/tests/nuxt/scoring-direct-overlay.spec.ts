// FEATURE_DIRECT_OVERLAY.md § 5: « Incrustation directe » block of the scoring console.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { useDirectOverlayFollow } from '../../composables/useDirectOverlayFollow'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import DirectOverlay from '../../components/scoring/DirectOverlay.vue'
import type { DirectOnAir } from '../../types/directOverlay'
import { t } from './helpers'
import { bodyButton, track } from './modal-helpers'

const api = vi.hoisted(() => ({ get: vi.fn(), put: vi.fn(), del: vi.fn() }))
mockNuxtImport('useApi', () => () => api)

const MATCH = 5001
const CHANNEL = 'corbeil-essonnes-1'
const onAir = (overrides: Partial<DirectOnAir> = {}): DirectOnAir => ({
  matchId: MATCH, numero: 3, equipeA: 'Lyon', equipeB: 'Paris', statut: 'ON',
  sentAt: '2027-01-02T10:00:00+01:00', expiresAt: '2027-01-02T22:00:00+01:00', ...overrides,
})

const mountBlock = async () => {
  const wrapper = track(await mountSuspended(DirectOverlay, { props: { matchId: MATCH }, attachTo: document.body }))
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  useDirectOverlayFollow().remember(null)
  vi.clearAllMocks()
  api.get.mockResolvedValue({ channel: CHANNEL, onAir: null })
  api.put.mockResolvedValue({ channel: CHANNEL, onAir: onAir() })
  api.del.mockResolvedValue({ channel: CHANNEL, onAir: null })
})
afterEach(() => vi.restoreAllMocks())

describe('direct overlay block', () => {
  it('proposes the channel given by the server and sends the match in one click', async () => {
    const wrapper = await mountBlock()
    expect(api.get).toHaveBeenCalledWith(`/admin/scoring/direct/match/${MATCH}`)
    expect(wrapper.find<HTMLInputElement>('#direct-channel').element.value).toBe(CHANNEL)
    expect(wrapper.find('[data-testid=direct-status]').text()).toBe(t('scoring.direct.nothing'))

    await wrapper.find('[data-testid=direct-send]').trigger('click')
    await flushPromises()

    expect(api.put).toHaveBeenCalledWith(`/admin/scoring/direct/${CHANNEL}`, { matchId: MATCH, force: false }, [409])
    expect(wrapper.find('[data-testid=direct-status]').text()).toBe(t('scoring.direct.this_match'))
    expect(wrapper.find('[data-testid=direct-followed]').exists()).toBe(true)
    expect(useDirectOverlayFollow().followed.value).toEqual({ channel: CHANNEL, matchId: MATCH })
  })

  it('DIR-05: asks before replacing a match that has not ended, then forces', async () => {
    api.put.mockRejectedValueOnce({ channel: CHANNEL, onAir: onAir({ matchId: 42, equipeA: 'Nantes' }) })
    const wrapper = await mountBlock()

    await wrapper.find('[data-testid=direct-send]').trigger('click')
    await flushPromises()
    expect(document.body.textContent).toContain('Nantes')
    expect(api.put).toHaveBeenCalledTimes(1)

    bodyButton(t('scoring.direct.replace'))?.click()
    await flushPromises()
    expect(api.put).toHaveBeenLastCalledWith(`/admin/scoring/direct/${CHANNEL}`, { matchId: MATCH, force: true }, [409])
  })

  it('opens the overlay of the channel in a new tab, and stops it', async () => {
    api.get.mockResolvedValue({ channel: CHANNEL, onAir: onAir() })
    const open = vi.spyOn(window, 'open').mockReturnValue(null)
    const wrapper = await mountBlock()

    await wrapper.find('[data-testid=direct-open]').trigger('click')
    expect(open.mock.calls[0]?.[0]).toContain(`/live/overlay?pitch=${CHANNEL}&bg=magenta`)

    await wrapper.find('[data-testid=direct-stop]').trigger('click')
    await flushPromises()
    expect(api.del).toHaveBeenCalledWith(`/admin/scoring/direct/${CHANNEL}?matchId=${MATCH}`)
    expect(wrapper.find('[data-testid=direct-status]').text()).toBe(t('scoring.direct.nothing'))
  })
})
