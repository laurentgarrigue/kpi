import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import type { DOMWrapper, VueWrapper } from '@vue/test-utils'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import SiteSearch from '~/components/site/SiteSearch.vue'
import { EVENT_ICON } from '~/utils/events'
import { fakeApi2 } from '../fixtures/api2'
import { mountRoute } from './results-setup'

// Event pictogram on the public website (FEATURE_EVENT_PICTOGRAM.md § 2.2, EVI-02 to EVI-06, EVI-13, EVI-14).
const { api2 } = vi.hoisted(() => ({ api2: vi.fn() }))
mockNuxtImport('useApi2', () => () => api2)
beforeEach(() => {
  api2.mockReset()
  api2.mockImplementation(fakeApi2)
  clearNuxtData()
})

const SUGGESTION_WAIT_MS = 400
type Wrapper = VueWrapper | DOMWrapper<Element>
const icons = (wrapper: Wrapper) => wrapper.findAll('[data-event-icon]')
const hasIcon = (wrapper: Wrapper) => icons(wrapper).length > 0

describe('event pictogram on app3 (FEATURE_EVENT_PICTOGRAM.md)', () => {
  // First: mounting the same route twice in a row in one file leaves the second header without its live link.
  it('EVI-14: « Follow live » is unchanged, without the event pictogram', async () => {
    const live = (await mountRoute('/events/77/games')).find('[data-testid="scope-live"]')
    expect(live.attributes('data-live-button')).toBeDefined()
    expect(hasIcon(live)).toBe(false)
  })

  it('EVI-02: the event header carries the « Event » label with the pictogram, the group header does not', async () => {
    const event = (await mountRoute('/events/77/games')).find('[data-testid="scope-header"]')
    const label = event.find('[data-testid="scope-kind"]')
    expect(label.text()).toBe('Événement')
    expect(hasIcon(label)).toBe(true)
    const group = (await mountRoute('/groups/2999/TSTRES/games')).find('[data-testid="scope-header"]')
    expect(group.find('[data-testid="scope-kind"]').exists()).toBe(false)
    expect(hasIcon(group)).toBe(false)
  })

  it('EVI-03: « See the event » starts with the pictogram and the date tile carries its badge', async () => {
    const card = (await mountRoute('/competitions/2999/RCP/ranking')).find('[data-testid="main-event"]')
    expect(hasIcon(card.find('[data-testid="see-event"]'))).toBe(true)
    expect(hasIcon(card.find('[data-testid="event-tile-badge"]'))).toBe(true)
  })

  it('EVI-03: the other events of a competition are event links with the pictogram', async () => {
    const others = (await mountRoute('/competitions/2999/RCH/ranking')).find('[data-testid="other-events"]')
    const links = others.findAll('a.kpi-event-link')
    expect(links.length).toBeGreaterThan(0)
    links.forEach(link => expect(hasIcon(link)).toBe(true))
  })

  it('EVI-04: in the suggestions and the results page, each event carries the pictogram and an accessible « Event », no competition does', async () => {
    const wrapper = await mountSuspended(SiteSearch)
    await wrapper.find('input').setValue('resultats')
    await new Promise(resolve => setTimeout(resolve, SUGGESTION_WAIT_MS))
    await flushPromises()
    const options = wrapper.findAll('[role="option"]')
    const event = options.find(option => option.attributes('href') === '/events/77')!
    expect(hasIcon(event)).toBe(true)
    expect(event.find('.sr-only').text()).toBe('Événement')
    options.filter(option => option !== event).forEach(option => expect(hasIcon(option)).toBe(false))

    const page = await mountRoute('/search?q=resultats')
    expect(hasIcon(page.find('[data-category="events"] a'))).toBe(true)
    expect(page.find('[data-category="events"] a .sr-only').text()).toBe('Événement')
    expect(hasIcon(page.find('[data-category="competitions"]'))).toBe(false)
  })

  it('EVI-06: the name of each event of /events is preceded by the pictogram', async () => {
    const links = (await mountRoute('/events?year=2999')).findAll('[data-testid="events-list"] a')
    expect(links.length).toBeGreaterThan(0)
    links.forEach(link => expect(hasIcon(link)).toBe(true))
  })

  it('EVI-06: the event link of the calendar carries the pictogram', async () => {
    const row = (await mountRoute('/calendar?month=2999-04&view=week')).find('[data-testid="calendar-weeks"] [data-gameday="9202"]')
    expect(hasIcon(row.find('[data-testid="calendar-event"]'))).toBe(true)
  })

  it('EVI-13: the pictogram is hidden from assistive technologies, never under 18 px, and named after the kpi collection', async () => {
    const wrapper = await mountRoute('/competitions/2999/RCP/ranking')
    const all = [...icons(wrapper), ...icons(await mountRoute('/events/77/games'))]
    expect(all.length).toBeGreaterThan(0)
    all.forEach((icon) => {
      expect(icon.attributes('aria-hidden')).toBe('true')
      // size-4.5 = 18 px is the smallest size allowed (scripts/ci/event-pictogram-sizes.mjs checks every usage).
      expect(icon.classes().filter(name => /^size-(?:[0-3](?:\.5)?|4)$/.test(name))).toEqual([])
    })
    expect(EVENT_ICON).toBe('kpi:event')
  })
})
