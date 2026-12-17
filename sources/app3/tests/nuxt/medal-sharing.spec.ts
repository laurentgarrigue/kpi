// Medal sharing on the public website (FEATURE_MEDAL_SHARING.md § 7, § 9), on real api2 responses of season 2998
// (game 9461 of 1 May 2998, Medal Oscar 4–3 Medal Papa, at Testville) captured after computing its medals.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import IndexPage from '~/pages/index.vue'
import NavMain from '~/components/nav/NavMain.vue'
import { formatEventDates, todayInParis } from '~/utils/events'
import type { LatestPage, MedalAttribution } from '~/utils/medal-shares'
import { api2Fixture, fakeApi2 } from '../fixtures/api2'
import { expectNotFound, mountRoute } from './results-setup'

const { api2 } = vi.hoisted(() => ({ api2: vi.fn() }))
mockNuxtImport('useApi2', () => () => api2)

/** api2 answers the fixtures, except the paths given here. */
function answering(overrides: Record<string, unknown> = {}) {
  api2.mockReset()
  api2.mockImplementation(async (path: string) => (path in overrides ? overrides[path] : fakeApi2(path)))
  clearNuxtData()
}
beforeEach(() => answering())

const latest = api2Fixture('/medals/latest?season=2998').body as LatestPage
const withStars = (item: MedalAttribution, stars: number): MedalAttribution => ({ ...item, medal: { ...item.medal, stars } })

describe('share page (§ 7)', () => {
  it('shows the medal, its holder, the whole game and the links to go further', async () => {
    const wrapper = await mountRoute('/medals/share/s68Srkwk')
    const page = wrapper.find('[data-testid="medal-share"]')
    expect(page.find('h1').text()).toBe('Supériorité · Powerplay')
    expect(page.find('[data-testid="medal-share-card"]').attributes('src')).toBe('https://kpi.localhost/api2/medals/cards/s68Srkwk/square.jpg?lang=fr&from=app3')
    expect(page.find('[data-testid="medal-share-card"]').attributes('alt')).toBe('Supériorité — Ana M., Médailles Test, 1 mai 2998')
    expect(page.find('[data-testid="medal-share-explanation"]').text()).toBe('Marque pendant qu’un adversaire est exclu (supériorité numérique).')
    expect(page.find('[data-testid="medal-share-holder"]').text()).toBe('#1 Ana M. · Medal Oscar')
    const game = page.find('[data-testid="medal-share-game"]').text()
    for (const expected of ['Medal Oscar', '4 – 3', 'Medal Papa', 'Médailles Test', 'Poule A', '1 mai 2998', 'Testville']) {
      expect(game).toContain(expected)
    }
    const links = page.findAll('[data-testid="medal-share-links"] a').map(link => link.attributes('href'))
    expect(links).toEqual(['https://app.kpi.localhost/game/9461', '/competitions/2998/MED', '/teams/161', '/medals', '/medals/latest', 'https://app.kpi.localhost'])
  })

  it('a team medal names the team; a referee medal the referee, without a team link', async () => {
    const team = (await mountRoute('/medals/share/jgfr6Bj1')).find('[data-testid="medal-share-holder"]').text()
    expect(team).toBe('Medal Oscar')
    clearNuxtData()
    const wrapper = await mountRoute('/medals/share/rJHsuT2J')
    expect(wrapper.find('[data-testid="medal-share-holder"]').text()).toBe('One R.')
    expect(wrapper.findAll('[data-testid="medal-share-links"] a').map(link => link.attributes('href'))).not.toContain('/teams/161')
  })

  it('LATEST-05 / § 7: in English, the English name only and the English card', async () => {
    const wrapper = await mountRoute('/en/medals/share/s68Srkwk')
    expect(wrapper.find('h1').text()).toBe('Powerplay')
    expect(wrapper.find('[data-testid="medal-share-card"]').attributes('src')).toContain('/square.jpg?lang=en&from=app3')
  })

  it('SHARE-12: a withdrawn attribution says so, with the way to the medals', async () => {
    answering({ '/medals/shares/gone0001': { token: 'gone0001', available: false } })
    const wrapper = await mountRoute('/medals/share/gone0001')
    expect(wrapper.find('[data-testid="medal-share-gone"]').text()).toContain('Cette médaille n’est plus attribuée')
    expect(wrapper.findAll('[data-testid="medal-share-gone"] a').map(link => link.attributes('href'))).toEqual(['/medals', '/medals/latest'])
    expect(wrapper.find('[data-testid="medal-share-card"]').exists()).toBe(false)
  })

  it('SHARE-12: an unknown token is the site 404', async () => {
    expect(await expectNotFound('/medals/share/zzzzzzzz')).toBe(404)
  })
})

describe('latest medals (§ 9)', () => {
  it('LATEST-01: by period then competition, with its links, each medal with its holder and its game sheet', async () => {
    const wrapper = await mountRoute('/medals/latest')
    expect(wrapper.find('h1').text()).toBe('Dernières médailles')
    const period = wrapper.find('[data-testid="latest-period"]')
    expect(period.find('h2').text()).toBe(`Semaine du ${formatEventDates('2998-04-30', '2998-05-04', 'fr-FR')}`)
    const competition = period.find('[data-testid="latest-competition"]')
    expect(competition.find('h3').text()).toBe('Médailles Test')
    expect(competition.find('[data-testid="latest-competition-links"] a').attributes('href')).toBe('/competitions/2998/MED')
    const rows = competition.findAll('[data-testid="latest-row"]')
    expect(rows).toHaveLength(latest.items.length)
    const ana = rows.find(row => row.attributes('data-token') === 's68Srkwk')!
    expect(ana.text()).toContain('Supériorité · Powerplay')
    expect(ana.text()).toContain('#1 Ana M. · Medal Oscar')
    expect(ana.find('[data-testid="latest-game"]').attributes('href')).toBe('https://app.kpi.localhost/game/9461')
    expect(ana.find('[data-testid="latest-game"]').text()).toContain('Medal Oscar 4 – 3 Medal Papa')
  })

  it('LATEST-03: the filters are links; « Arbitres » keeps the referee medals only', async () => {
    const wrapper = await mountRoute('/medals/latest')
    const filters = wrapper.findAll('[data-testid="latest-scopes"] a').map(link => [link.text(), link.attributes('href')])
    expect(filters).toEqual([
      ['Tout', '/medals/latest?season=2998'],
      ['Joueurs', '/medals/latest?season=2998&scope=player'],
      ['Équipes', '/medals/latest?season=2998&scope=team'],
      ['Arbitres', '/medals/latest?season=2998&scope=referee'],
    ])
    expect(wrapper.find('[data-testid="latest-rare"]').attributes('href')).toBe('/medals/latest?season=2998&rare=1')

    clearNuxtData()
    const referees = await mountRoute('/medals/latest?season=2998&scope=referee')
    const badges = referees.findAll('[data-testid="latest-row"]').map(row => row.attributes('data-scope'))
    expect(new Set(badges)).toEqual(new Set(['referee']))
    expect(referees.find('[data-testid="latest-scopes"] a[aria-current="page"]').text()).toBe('Arbitres')
  })

  it('LATEST-03: « Rares seulement » asks api2 for the ★★★ and more', async () => {
    const wrapper = await mountRoute('/medals/latest?season=2998&rare=1')
    expect(api2).toHaveBeenCalledWith('/medals/latest?season=2998&min_stars=3')
    expect(wrapper.find('[data-testid="latest-rare"]').attributes('aria-checked')).toBe('true')
    expect(wrapper.find('[data-testid="latest-empty"]').text()).toContain('Aucune médaille pour l’instant.')
  })

  it('LATEST-04: more than 50 medals in a weekend checks « Rares seulement » for the load', async () => {
    const crowded = { ...latest, items: Array.from({ length: 51 }, (_, index) => ({ ...latest.items[0]!, share_token: `crowd${String(index).padStart(3, '0')}` })) }
    const rare = { ...latest, items: [withStars(latest.items[0]!, 4)] }
    answering({ '/medals/latest': crowded, '/medals/latest?season=2998&min_stars=3': rare })
    const wrapper = await mountRoute('/medals/latest')
    expect(wrapper.findAll('[data-testid="latest-row"]')).toHaveLength(1)
    expect(wrapper.find('[data-testid="latest-rare"]').attributes('aria-checked')).toBe('true')
    expect(wrapper.find('[data-testid="latest-rare"]').attributes('href')).toBe('/medals/latest?season=2998&rare=0')
  })

  it('older medals by pages of weekends, through the cursor of api2', async () => {
    answering({ '/medals/latest': { ...latest, next: '2998-04-30' } })
    const wrapper = await mountRoute('/medals/latest')
    expect(wrapper.find('[data-testid="latest-older"]').attributes('href')).toBe('/medals/latest?season=2998&before=2998-04-30')
  })

  it('LATEST-05: /en/medals/latest is the same page in English, English names only', async () => {
    const wrapper = await mountRoute('/en/medals/latest')
    expect(wrapper.find('h1').text()).toBe('Latest medals')
    const ana = wrapper.findAll('[data-testid="latest-row"]').find(row => row.attributes('data-token') === 's68Srkwk')!
    expect(ana.text()).toContain('Powerplay')
    expect(ana.text()).not.toContain('Supériorité')
  })

  it('no medal published on the season: a short message and the explanations', async () => {
    answering({ '/medals/latest': { season: null, seasons: [], items: [], next: null } })
    const wrapper = await mountRoute('/medals/latest')
    expect(wrapper.find('[data-testid="latest-empty"]').text()).toContain('Aucune médaille pour l’instant.')
    expect(wrapper.find('[data-testid="latest-empty"] a').attributes('href')).toBe('/medals')
  })

  it('§ 9: the explanations page leads to the latest medals', async () => {
    const wrapper = await mountRoute('/medals')
    expect(wrapper.find('[data-testid="medals-latest-link"]').attributes('href')).toBe('/medals/latest')
  })
})

describe('menu and home page (§ 9, § 9.2)', () => {
  it('LATEST-06: « Dernières médailles » follows « Médailles et statistiques » in the menu', async () => {
    const wrapper = await mountSuspended(NavMain, { route: '/' })
    const hrefs = wrapper.find('[data-testid="main-nav-desktop"]').findAll('a[data-kind="internal"]').map(link => link.attributes('href'))
    expect(hrefs.slice(hrefs.indexOf('/medals'), hrefs.indexOf('/medals') + 2)).toEqual(['/medals', '/medals/latest'])
  })

  it('LATEST-06: nothing published, neither entry is in the menu', async () => {
    answering({ '/medals/catalog': { season: null, seasons: [], items: [] } })
    const wrapper = await mountSuspended(NavMain, { route: '/' })
    const hrefs = wrapper.findAll('a').map(link => link.attributes('href'))
    expect(hrefs).not.toContain('/medals')
    expect(hrefs).not.toContain('/medals/latest')
  })

  /** The home page with a recent weekend of rare medals, as api2 sends them (`min_stars=4`, one period). */
  async function homeWith(items: MedalAttribution[]) {
    answering({
      '/fixtures/site': { today: todayInParis(new Date()), upcoming: [], recent: [] },
      '/medals/latest?min_stars=4&limit=1': { ...latest, items },
    })
    return mountSuspended(IndexPage)
  }
  const recent = (item: MedalAttribution, stars: number) => {
    const today = todayInParis(new Date())
    return { ...withStars(item, stars), period: { kind: 'weekend' as const, start: today, end: today } }
  }

  it('LATEST-07: the rare medals of the last weekend, the rarest first, with the link to all of them', async () => {
    const wrapper = await homeWith([recent(latest.items[0]!, 4), recent(latest.items[15]!, 5)])
    const block = wrapper.find('[data-testid="home-medals"]')
    expect(block.find('h2').text()).toBe('Médailles du week-end')
    expect(block.findAll('[data-testid="home-medal"]').map(item => item.attributes('data-token'))).toEqual([latest.items[15]!.share_token, latest.items[0]!.share_token])
    expect(block.find('[data-testid="home-medals-all"]').attributes('href')).toBe('/medals/latest')
  })

  it('LATEST-07: none over the last 14 days, no block', async () => {
    const wrapper = await homeWith([])
    expect(wrapper.find('[data-testid="home-medals"]').exists()).toBe(false)
  })
})
