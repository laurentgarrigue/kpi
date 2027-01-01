// FEATURE_DIRECT_OVERLAY.md: the overlay page on a direct channel, and the event mode left as it was (DIR-10).
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import Overlay from '../../pages/live/overlay.vue'
import { track } from './modal-helpers'

const match = (statut: string) => ({
  id: 1, numero: 12, heure: '10:00', statut, type: 'C', equipeA: 'Corbeil', equipeB: 'Bastia', categorie: null, phase: null,
})
const settings = {
  halftimeScoreDelay: 0, finalScoreDelay: 0, finalScoreDuration: 0, nextGameDelay: 0, nextGameDuration: 0, background: 'transparent', styleId: 'default',
}
const channel = (statut: string | null) => ({
  current: statut ? match(statut) : null,
  next: statut === 'ATT' ? match(statut) : null,
  state: statut ? { exists: true, tick: 1, statut, periode: 'M1', scoreA: 4, scoreB: 2, clocks: [], events: [] } : null,
  settings, topicBase: '/scoring/direct/x', mercureUrl: '',
})

const fetchMock = vi.fn()
const answer = (body: unknown, status = 200) => ({ ok: status < 400, status, json: async () => body })
const scoringCalls = () => fetchMock.mock.calls.map(call => String(call[0])).filter(url => url.includes('/scoring/'))

const mountPage = async (route: string) => {
  const wrapper = track(await mountSuspended(Overlay, { route }))
  await flushPromises()
  return wrapper
}
const shownScore = (wrapper: Awaited<ReturnType<typeof mountPage>>) => wrapper.findAll('.points').map(points => points.text())

beforeEach(() => {
  fetchMock.mockReset()
  vi.stubGlobal('fetch', fetchMock)
})
afterEach(() => {
  vi.useRealTimers()
  vi.unstubAllGlobals()
})

describe('overlay in direct mode', () => {
  it('DIR-01: shows the score of the match on air, with full club names and without token', async () => {
    fetchMock.mockResolvedValue(answer(channel('ON')))

    const wrapper = await mountPage('/live/overlay?pitch=corbeil-essonnes-1')

    expect(scoringCalls()[0]).toMatch(/\/scoring\/direct\/corbeil-essonnes-1$/)
    expect(shownScore(wrapper)).toEqual(['4', '2'])
    expect(wrapper.find('.team-a').text()).toBe('Corbeil')
  })

  it('DIR-19: each half holds a name next to its points, on both sides of the dash', async () => {
    fetchMock.mockResolvedValue(answer(channel('ON')))

    const wrapper = await mountPage('/live/overlay?pitch=x-6')

    const parts = (selector: string) => wrapper.findAll(selector).map(part => part.text())
    expect(parts('.score-band > .side-a > *')).toEqual(['Corbeil', '4'])
    expect(parts('.score-band > .side-b > *')).toEqual(['2', 'Bastia'])
  })

  describe('team logos (DIR-20 to DIR-22)', () => {
    const mountWithLogos = async (logoA: string | null, logoB: string | null) => {
      const onAir = channel('ON')
      fetchMock.mockResolvedValue(answer({ ...onAir, current: { ...match('ON'), logoA, logoB } }))
      return mountPage('/live/overlay?pitch=x-7')
    }

    it('DIR-20: shows each logo between the name and the points', async () => {
      const wrapper = await mountWithLogos('KIP/logo/9101-logo.png', 'Nations/GER.png')

      const order = (side: string) => wrapper.findAll(`${side} > *`).map(part => part.classes()[0])
      expect(order('.side-a')).toEqual(['team', 'logo', 'points'])
      expect(order('.side-b')).toEqual(['points', 'logo', 'team'])
      expect(wrapper.find('.side-a .logo img').attributes('src')).toMatch(/\/img\/KIP\/logo\/9101-logo\.png$/)
    })

    it('DIR-21: keeps the empty slot of the only team without logo, and no slot when neither has one', async () => {
      const oneLogo = await mountWithLogos('KIP/logo/9101-logo.png', null)
      expect(oneLogo.findAll('.logo')).toHaveLength(2)
      expect(oneLogo.find('.side-b .logo img').exists()).toBe(false)

      expect((await mountWithLogos(null, null)).find('.logo').exists()).toBe(false)
    })

    it('DIR-22: a logo that cannot be loaded counts as missing', async () => {
      const wrapper = await mountWithLogos('KIP/logo/gone.png', null)

      await wrapper.find('.logo img').trigger('error')

      expect(wrapper.find('.logo').exists()).toBe(false)
    })
  })

  it('presents a waiting match, and shows nothing on an empty channel', async () => {
    fetchMock.mockResolvedValue(answer(channel('ATT')))
    expect((await mountPage('/live/overlay?pitch=x-1')).find('.next-teams').text()).toContain('Bastia')

    fetchMock.mockResolvedValue(answer(channel(null)))
    expect((await mountPage('/live/overlay?pitch=x-2')).find('.overlay-stage').text()).toBe('')
  })

  it('DIR-03/09: catches up by itself within 10 s, without any Mercure message', async () => {
    vi.useFakeTimers({ toFake: ['setInterval', 'clearInterval'] })
    fetchMock.mockResolvedValue(answer(channel(null)))
    const wrapper = await mountPage('/live/overlay?pitch=x-3')

    fetchMock.mockResolvedValue(answer(channel('ON')))
    vi.advanceTimersByTime(10_000)
    await flushPromises()

    expect(shownScore(wrapper)).toEqual(['4', '2'])
  })

  it('DIR-16: applies the options of the channel, the URL winning', async () => {
    fetchMock.mockResolvedValue(answer({ ...channel('ON'), settings: { ...settings, blocks: 'score', teamFormat: 'inter', background: 'magenta' } }))

    const wrapper = await mountPage('/live/overlay?pitch=x-4')
    expect(wrapper.find('.team-a').text()).toBe('COR')
    expect(wrapper.find('.clock-bar').exists()).toBe(false)
    expect(wrapper.find('.overlay-root').attributes('style')).toContain('magenta')

    expect((await mountPage('/live/overlay?pitch=x-5&blocks=score,clock')).find('.clock-bar').exists()).toBe(true)
  })

  it('DIR-10: an event URL still calls the program with its token, and says when it is refused', async () => {
    fetchMock.mockResolvedValue(answer({}, 401))

    const wrapper = await mountPage('/live/overlay?event=236&pitch=2&token=abc')

    expect(scoringCalls()).toHaveLength(1)
    expect(scoringCalls()[0]).toMatch(/\/scoring\/program\/236\/2\?token=abc$/)
    expect(wrapper.find('.denied').exists()).toBe(true)
  })
})
