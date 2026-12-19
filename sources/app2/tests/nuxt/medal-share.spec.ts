// The Médaille window on app2 (FEATURE_MEDAL_SHARING.md § 3, § 5.1, § 12, § 13): shields of the game sheet (medals
// block, referee line) and of the team page open it; links lead to the share page of the public website (§ 5.2).
// The test locale of app2 is English.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { useRuntimeConfig } from '#imports'
import GameMedals from '../../components/GameMedals.vue'
import GameSheet from '../../components/GameSheet.vue'
import TeamPlayerStats from '../../components/TeamPlayerStats.vue'
import type { MedalItem } from '../../utils/medals'
import { t } from './helpers'

const { events } = vi.hoisted(() => ({ events: [] as unknown[] }))
mockNuxtImport('useMatomo', () => () => ({ trackEvent: (event: unknown) => events.push(event), trackNotFound: () => {}, trackSiteSearch: () => {} }))

const medal = (overrides: Partial<MedalItem> = {}): MedalItem => ({
  code: 'powerplay', type: 'medal', scopes: ['T', 'P'], family: 'superiorite', data_level: 'S',
  name_fr: 'Supériorité', name_en: 'Powerplay', explanation_fr: 'Marque en supériorité.', explanation_en: 'Scores in power play.',
  icon: 'powerplay', icon_svg: '<path/>', ...overrides,
})
const catalog = new Map([['powerplay', medal()], ['whistle', medal({ code: 'whistle', family: 'arbitrage', name_fr: 'Sifflet d’or', name_en: 'Golden whistle', scopes: ['R'] })]])

/** api2 `/medals/shares/{token}` (§ 11.2) */
const attribution = (token: string, scope: 'player' | 'team' | 'referee', name: string | null) => ({
  token,
  available: true,
  medal: { code: scope === 'referee' ? 'whistle' : 'powerplay', family: 'superiorite', name_fr: 'Supériorité', name_en: 'Powerplay', explanation_fr: 'Marque en supériorité.', explanation_en: 'Scores in power play.', icon: 'x', icon_svg: '<path/>', stars: 3, rate: 1.6 },
  badge: scope,
  holder: { scope, display_name: name, number: scope === 'player' ? 7 : null, team: { id: 1, number: 11, name: 'Acigné' } },
  game: { id: 11, date: '2027-03-13', time: '10:00', phase: 'Poule A', team_a: { id: 1, number: 11, name: 'Acigné' }, team_b: { id: 2, number: 12, name: 'Agen' }, score_a: 5, score_b: 2 },
  competition: { code: 'N1H', season: '2027', label: 'Nationale 1 Hommes', venue: 'Gravelines', event_id: null },
})
const SHARES: Record<string, unknown> = {
  tokP0001: attribution('tokP0001', 'player', 'Théo Marchand'),
  tokR0001: attribution('tokR0001', 'referee', 'Jean D.'),
  tokR0002: attribution('tokR0002', 'referee', 'Paul M.'),
  tokG0001: attribution('tokG0001', 'player', 'Théo Marchand'),
  tokG0002: attribution('tokG0002', 'player', 'Théo Marchand'),
}

const jpeg = new Blob(['jpeg'], { type: 'image/jpeg' })
const share = vi.fn(async (_data: ShareData) => {})
const writeText = vi.fn(async (_text: string) => {})

function setNavigator(abilities: Record<string, unknown>) {
  for (const [key, value] of Object.entries(abilities)) {
    Object.defineProperty(navigator, key, { value, configurable: true, writable: true })
  }
}

beforeEach(() => {
  events.length = 0
  share.mockClear()
  writeText.mockClear()
  vi.stubGlobal('fetch', vi.fn(async (url: string) => {
    const token = /\/medals\/shares\/(\w+)$/.exec(String(url))?.[1]
    return token ? new Response(JSON.stringify(SHARES[token] ?? { available: false })) : new Response(jpeg)
  }))
  setNavigator({ clipboard: { writeText }, canShare: undefined, share: undefined })
})
afterEach(() => vi.unstubAllGlobals())

const api = () => useRuntimeConfig().public.apiBaseUrl
const site = () => useRuntimeConfig().public.publicSiteUrl
const gameMedals = { reliable: true, labels: [], team: [], referee: [], player: [{ code: 'powerplay', side: 'A' as const, first_name: 'Théo', last_name: 'MARCHAND', number: 7, share_token: 'tokP0001' }] }
const mountMedals = () => mountSuspended(GameMedals, { props: { game: gameMedals, catalog, teamALabel: 'Acigné', teamBLabel: 'Agen' } })

async function click(wrapper: Awaited<ReturnType<typeof mountMedals>>, selector: string) {
  await wrapper.find(selector).trigger('click')
  await flushPromises()
}

describe('game sheet (§ 5.1)', () => {
  it('SHARE-01: touching a player shield opens the window: square preview, double name, explanation, Carré / Story, three actions', async () => {
    const wrapper = await mountMedals()
    const shield = wrapper.find('[data-medal="powerplay"]')
    expect(shield.element.tagName).toBe('BUTTON')
    expect(shield.attributes('aria-label')).toMatch(/^Powerplay\. .+ — share$/)
    await click(wrapper, '[data-medal="powerplay"]')
    const dialog = wrapper.find('[data-testid="medal-share-dialog"]')
    expect(dialog.attributes('open')).toBeDefined()
    expect(dialog.find(`#${dialog.attributes('aria-labelledby')}`).text()).toBe('Powerplay')
    expect(dialog.find('[data-testid="medal-share-preview"]').attributes('src')).toBe(`${api()}/medals/cards/tokP0001/square.jpg?lang=en&from=app2`)
    expect(dialog.find('[data-testid="medal-share-preview"]').attributes('alt')).toBe('Powerplay — Théo Marchand, Nationale 1 Hommes, 13 March 2027')
    expect(dialog.find('[data-testid="medal-share-explanation"]').text()).toBe('Scores in power play.')
    expect(dialog.findAll('input[type="radio"]').map(input => input.attributes('value'))).toEqual(['square', 'story'])
    for (const action of ['native', 'download', 'copy']) {
      expect(dialog.find(`[data-testid="medal-share-${action}"]`).exists()).toBe(true)
    }
    expect(events).toEqual([{ category: 'Médaille', action: 'ouvrir', name: 'powerplay' }])
  })

  it('SHARE-02: a browser sharing files gets the JPEG, the text and the share page of the public website', async () => {
    setNavigator({ canShare: () => true, share })
    const wrapper = await mountMedals()
    await click(wrapper, '[data-medal="powerplay"]')
    await click(wrapper, '[data-testid="medal-share-native"]')
    const data = share.mock.calls[0]![0]
    expect(data.files?.[0]?.name).toBe('kpi-medaille-powerplay-tokP0001-square.jpg')
    expect(data.text).toBe('🏅 Powerplay for Théo Marchand (Acigné) in Nationale 1 Hommes! #KPI #KPImedals #canoepolo')
    expect(data.url).toBe(`${site()}/en/medals/share/tokP0001?mtm_campaign=medailles&mtm_medium=partage&mtm_source=natif&mtm_content=powerplay&mtm_keyword=app2`)
    expect(events.at(-1)).toEqual({ category: 'Partage', action: 'natif', name: 'powerplay', value: 1 })
  })

  it('SHARE-03: otherwise the network links, the download and the copy, measured with the story value', async () => {
    const wrapper = await mountMedals()
    await click(wrapper, '[data-medal="powerplay"]')
    await wrapper.find('input[value="story"]').setValue(true)
    await click(wrapper, '[data-testid="medal-share-native"]')
    const links = wrapper.findAll('[data-testid="medal-share-networks"] a')
    expect(links.map(link => link.attributes('data-analytics-action'))).toEqual(['facebook', 'x', 'linkedin', 'whatsapp', 'email'])
    expect(links.every(link => link.attributes('data-analytics-value') === '2')).toBe(true)
    expect(wrapper.find('[data-testid="medal-share-download"]').attributes('download')).toBe('kpi-medaille-powerplay-tokP0001-story.jpg')
    await click(wrapper, '[data-testid="medal-share-copy"]')
    expect(writeText).toHaveBeenCalledWith(`${site()}/en/medals/share/tokP0001?mtm_campaign=medailles&mtm_medium=partage&mtm_source=copie&mtm_content=powerplay&mtm_keyword=app2`)
    expect(events.at(-1)).toEqual({ category: 'Partage', action: 'copie', name: 'powerplay', value: 2 })
  })

  it('§ 13: Close closes the window', async () => {
    const wrapper = await mountMedals()
    await click(wrapper, '[data-medal="powerplay"]')
    await click(wrapper, '[data-testid="medal-share-close"]')
    expect(wrapper.find('[data-testid="medal-share-dialog"]').attributes('open')).toBeUndefined()
  })

  it('a shield without token (api2 not yet updated) stays a plain shield', async () => {
    const { share_token: _, ...withoutToken } = gameMedals.player[0]!
    const wrapper = await mountSuspended(GameMedals, { props: { game: { ...gameMedals, player: [withoutToken] }, catalog, teamALabel: 'Acigné', teamBLabel: 'Agen' } })
    expect(wrapper.find('[data-medal="powerplay"]').element.tagName).toBe('SPAN')
  })

  it('referee line: one attribution per referee, chosen by name before the window', async () => {
    const matchData = {
      game: { g_referee_1: 'DUPONT Jean (FRA) INT-B', g_referee_2: 'MARTIN Paul (BEL) NAT', g_date: '2027-03-13', g_time: '10:00:00', g_status: 'END', g_score_a: 5, g_score_b: 2 },
      team_a: { id: 1, label: 'Acigné', logo: '', players: [] },
      team_b: { id: 2, label: 'Agen', logo: '', players: [] },
      medals: { reliable: true, labels: [], team: [], player: [], referee: [{ code: 'whistle', share_tokens: ['tokR0001', 'tokR0002'] }] },
    }
    const wrapper = await mountSuspended(GameSheet, { props: { matchData, gameId: 11, medalCatalog: catalog } })
    await click(wrapper, '[data-medal="whistle"]')
    const choices = wrapper.findAll('[data-testid="medal-share-choice"]')
    expect(choices.map(choice => choice.text())).toEqual(['Jean D.', 'Paul M.'])
    await choices[1]!.trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-testid="medal-share-preview"]').attributes('src')).toContain('/medals/cards/tokR0002/square.jpg')
  })
})

describe('team page (§ 5.1)', () => {
  it('a counter « ×n » first lists its games, each shareable', async () => {
    const game = (id: number, date: string, scoreA: number, token: string) => ({ id, competition: 'N1H', number: id, date, team_a: { label: 'Acigné' }, team_b: { label: 'Agen' }, score_a: scoreA, score_b: 2, share_tokens: [token] })
    const wrapper = await mountSuspended(TeamPlayerStats, {
      props: {
        players: [{ licence: 'A1', name: 'MARCHAND', firstname: 'Théo', number: 7, captain: null, goals: 3, green_cards: 0, yellow_cards: 0, red_cards: 0, exclusions: 0 }],
        medalPlayers: [{ first_name: 'Théo', last_name: 'MARCHAND', medals: [{ code: 'powerplay', count: 2, games: [game(11, '2027-03-13', 5, 'tokG0001'), game(12, '2027-03-14', 4, 'tokG0002')] }] }],
        catalog,
      },
    })
    await click(wrapper, '[data-medal="powerplay"]')
    const choices = wrapper.findAll('[data-testid="medal-share-choice"]')
    expect(choices.map(choice => choice.text())).toEqual(['13 March 2027 · Acigné 5–2 Agen', '14 March 2027 · Acigné 4–2 Agen'])
    await choices[1]!.trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-testid="medal-share-preview"]').attributes('src')).toContain('/medals/cards/tokG0002/square.jpg?lang=en&from=app2')
    expect(t('Medals.Share.Choose')).toBeTruthy()
  })
})
