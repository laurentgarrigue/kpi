import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { ResultsScopeHeader } from '#components'
import { fakeApi2 } from '../fixtures/api2'
import { mountRoute } from './results-setup'

// Display rules of the public site (DOC/specs/public/PUBLIC_DISPLAY_RULES.md), on real api2 responses: RCH
// championship, RMU multi (ranking only), RDV and RDX « Divers » meetings (info only), group TSTDIV « Divers ».
const { api2 } = vi.hoisted(() => ({ api2: vi.fn() }))
mockNuxtImport('useApi2', () => () => api2)
const { navigate } = vi.hoisted(() => ({ navigate: vi.fn() }))
mockNuxtImport('navigateTo', () => navigate)
beforeEach(() => {
  api2.mockReset()
  api2.mockImplementation(fakeApi2)
  navigate.mockReset()
  clearNuxtData()
})

const tabLabels = async (route: string) => (await mountRoute(route)).findAll('[data-testid="results-tabs"] a').map(tab => tab.text())

describe('competition page by display profile (PUBLIC_DISPLAY_RULES.md § 4.2)', () => {
  it('AFF-06: a multi-competition has the Infos and Ranking tabs only', async () => {
    expect(await tabLabels('/competitions/2999/RMU/ranking')).toEqual(['Infos', 'Classement'])
  })

  it('AFF-06: a « Divers » meeting has the Infos tab only', async () => {
    expect(await tabLabels('/competitions/2999/RDV/info')).toEqual(['Infos'])
  })

  it('AFF-06: a championship keeps every tab', async () => {
    expect(await tabLabels('/competitions/2999/RCH/games')).toEqual(['Infos', 'Matchs', 'Terrains', 'Déroulement', 'Classement', 'Stats'])
  })

  it('AFF-06: the URL of a tab the profile does not have redirects to the default tab', async () => {
    await mountRoute('/competitions/2999/RMU/games')
    expect(navigate).toHaveBeenCalledWith({ path: '/competitions/2999/RMU/ranking', query: {} }, { redirectCode: 302 })
  })

  it('AFF-06: the competition address opens the default tab given by api2', async () => {
    await mountRoute('/competitions/2999/RDV')
    expect(navigate).toHaveBeenCalledWith({ path: '/competitions/2999/RDV/info', query: {} }, { redirectCode: 302 })
  })

  it('AFF-07: no « Follow live » for a multi-competition or a « Divers » meeting', async () => {
    for (const route of ['/competitions/2999/RMU/ranking', '/competitions/2999/RDV/info']) {
      expect((await mountRoute(route)).find('[data-testid="competition-live"]').exists(), route).toBe(false)
    }
    expect((await mountRoute('/competitions/2999/RCH/games')).find('[data-testid="competition-live"]').exists()).toBe(true)
  })
})

describe('« Divers » group page (PUBLIC_DISPLAY_RULES.md § 4.3)', () => {
  it('AFF-08: the group name, no « Follow live », no tabs, each competition to its Infos page', async () => {
    const wrapper = await mountRoute('/groups/2999/TSTDIV')
    expect(wrapper.find('[data-testid="scope-header"] h1').text()).toBe('Groupe Divers')
    expect(wrapper.find('[data-testid="scope-live"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="results-tabs"]').exists()).toBe(false)
    expect(wrapper.findAll('[data-testid="misc-competitions"] a').map(link => link.attributes('href'))).toEqual([
      '/competitions/2999/RDV/info', '/competitions/2999/RDX/info',
    ])
  })
})

describe('« Follow live » of an event (PUBLIC_DISPLAY_RULES.md AFF-12)', () => {
  it('AFF-12: the scope header has no live button without a live address', async () => {
    const header = await mountSuspended(ResultsScopeHeader, { props: { kind: 'event', title: 'Tournoi' } })
    expect(header.find('[data-testid="scope-live"]').exists()).toBe(false)
  })

  it('AFF-12: an event open in the app keeps its live button', async () => {
    expect((await mountRoute('/events/77/games')).find('[data-testid="scope-live"]').attributes('href')).toBe('https://app.kpi.localhost/event/77')
  })
})
