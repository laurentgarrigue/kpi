// Match medals on the public website (FEATURE_MATCH_MEDALS.md § 7 to § 9.2), on real api2 responses of the MED
// competition (season 2998) captured after computing its medals.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import MedalShield from '~/components/medal/MedalShield.vue'
import type { MedalItem } from '~/utils/medals'
import { fakeApi2 } from '../fixtures/api2'
import { mountRoute } from './results-setup'

/** A fixture body, the parts the season-2027 cases change (the 2998 fixtures do not hold them). */
interface Body { items: MedalItem[], medals: { code: string, count: number, games: unknown[] }[], summary: Record<string, unknown> }

const { api2 } = vi.hoisted(() => ({ api2: vi.fn() }))
mockNuxtImport('useApi2', () => () => api2)
beforeEach(() => {
  api2.mockReset()
  api2.mockImplementation(fakeApi2)
  clearNuxtData()
})

describe('stats tab (§ 9.2)', () => {
  it('MED-45: the timeline statistics published on app3 are listed by their catalogue name, by section (MED-122)', async () => {
    const wrapper = await mountRoute('/competitions/2998/MED/stats')
    const kinds = wrapper.findAll('[data-testid="stat-kinds"] a').map(link => link.text())
    expect(kinds).toEqual([
      'Meilleurs buteurs',
      'Médailles des joueurs · Player Medals',
      'Médailles des équipes · Team Medals',
      'Premier but gagnant · First Goal Wins',
      'Supériorité % · Powerplay %',
      'Matchs arbitrés · Games Officiated',
      'Médailles des arbitres · Referee Medals',
    ])
  })

  it('MED-45: a statistic shows its explanation and the games it is computed on, with a link to the explanations', async () => {
    const wrapper = await mountRoute('/competitions/2998/MED/stats?stat=powerplay_rate')
    const stat = wrapper.find('[data-testid="medal-stat"]')
    expect(stat.find('h2').text()).toBe('Supériorité % · Powerplay %')
    expect(stat.text()).toContain('Buts marqués en supériorité numérique, rapportés aux exclusions des adversaires.')
    expect(stat.find('[data-testid="medal-stat-basis"]').text()).toContain('Calculé sur 3 matchs à feuille complète (sur 4 validés).')
    expect(stat.find('[data-testid="medal-stat-basis"] a').attributes('href')).toBe('/medals')
    const oscar = stat.findAll('[data-testid="medal-row"]').find(row => row.text().includes('Medal Oscar'))!
    expect(oscar.text()).toContain('100 %')
    expect(oscar.text()).toContain('1 buts / 1 exclusions adverses')
  })

  it('team medals: one column per shield, named in the legend (§ 13.21)', async () => {
    const wrapper = await mountRoute('/competitions/2998/MED/stats?stat=medals_teams')
    const table = wrapper.find('[data-testid="medal-table"]')
    expect(table.find('thead [data-testid="medal-pill"][data-medal="clean_sheet"]').attributes('aria-label')).toContain('Cage inviolée · Clean Sheet')
    expect(wrapper.find('[data-testid="medal-legend"]').text()).toContain('Cage inviolée · Clean Sheet')
    expect(table.findAll('[data-testid="medal-row"]')[0]!.text()).toContain('Medal Oscar')
  })

  it('first goal wins: the figure of the competition first', async () => {
    const wrapper = await mountRoute('/competitions/2998/MED/stats?stat=opener_wins')
    expect(wrapper.find('[data-testid="medal-lead"]').text()).toContain('L’équipe qui ouvre le score gagne')
  })

  it('MED-51, MED-55: referees sorted by games, the cards of a game counting for both', async () => {
    const wrapper = await mountRoute('/competitions/2998/MED/stats?stat=referee_games')
    const rows = wrapper.findAll('[data-testid="medal-row"]').map(row => row.find('td').text())
    expect(rows).toEqual(['REFEREE One', 'REFEREE Two'])
    expect(wrapper.find('[data-testid="medal-referee-note"]').text()).toContain('2 matchs sans arbitre désigné')
  })

  it('MED-42, MED-43: player medals as pills with a written name and an accessible explanation', async () => {
    const wrapper = await mountRoute('/competitions/2998/MED/stats?stat=medals_players')
    const pill = wrapper.find('[data-testid="medal-pill"][data-medal="hat_trick"]')
    expect(pill.text()).toContain('Triplé')
    expect(pill.attributes('aria-label')).toBe('Triplé · Hat-trick. Marque 3 buts dans le match (au-delà : Quadruplé, Quintuplé).')
    expect(pill.attributes('tabindex')).toBe('0')
  })

  it('player medals: the team and the shirt number under the name', async () => {
    const wrapper = await mountRoute('/competitions/2998/MED/stats?stat=medals_players')
    expect(wrapper.find('[data-testid="medal-row"]').text()).toContain('Medal Oscar, n° 1')
  })

  it('MED-42: in English, the English name alone', async () => {
    const wrapper = await mountRoute('/en/competitions/2998/MED/stats?stat=medals_players')
    expect(wrapper.find('[data-testid="medal-pill"][data-medal="hat_trick"]').attributes('aria-label')).toBe('Hat-trick. Scores 3 goals in the game (more: Four-goal Haul, Five-goal Haul).')
  })
})

describe('explanation page (§ 8)', () => {
  it('MED-48: every published element, by family, with its two names and its explanation', async () => {
    const wrapper = await mountRoute('/medals')
    const codes = wrapper.findAll('[data-testid="medal-explained"]').map(item => item.attributes('data-medal'))
    expect(codes).toContain('fair_play')
    expect(codes).toContain('game_winner')
    expect(codes).toContain('referee_games')
    expect(codes).not.toContain('wire_to_wire')
    const powerplay = wrapper.find('[data-testid="medal-explained"][data-medal="powerplay"]')
    expect(powerplay.find('h3').text()).toBe('Supériorité · Powerplay')
    expect(powerplay.text()).toContain('Marque pendant qu’un adversaire est exclu (supériorité numérique).')
    expect(wrapper.find('[data-testid="medal-principles"]').text()).toContain('Seuils de la saison 2998')
  })
})

describe('team page (§ 9.2)', () => {
  it('MED-49: the game medals of the season, each counter leading to its games', async () => {
    const wrapper = await mountRoute('/teams/161')
    const section = wrapper.find('[data-testid="team-match-medals"]')
    const hatTrick = section.find('[data-testid="team-medal"][data-medal="hat_trick"]')
    expect(hatTrick.find('[data-testid="team-medal-count"]').text()).toBe('1')
    expect(hatTrick.find('[data-testid="team-medal-game"]').attributes('href')).toMatch(/\/game\/9463$/)
    expect(hatTrick.find('[data-testid="team-medal-game"]').attributes('target')).toBe('_blank')
    expect(section.find('[data-medal="game_winner"]').exists()).toBe(false)
  })

  it('MED-130: only the computed seasons are offered, and a season without medal keeps the way back', async () => {
    /** Team 161 played 2998, 2997 and 2996; `computed` are the seasons computed by api2. */
    const serve = (computed: string[]) => api2.mockImplementation(async (path: string) => {
      if (path === '/team/161/medals?season=2997') return { medals: [] }
      const body = structuredClone(await fakeApi2<Record<string, unknown>>(path.replace(/season=2997/, 'season=2998')))
      if (path === '/team/161') body.seasons = ['2998', '2997', '2996'].map(season => ({ season, competitions: [] }))
      if (path.startsWith('/medals/catalog')) body.seasons = computed
      return body
    })
    serve(['2998'])
    const alone = await mountRoute('/teams/161')
    expect(alone.find('[data-testid="team-match-medals"] nav').exists()).toBe(false)
    expect(alone.find('[data-testid="team-medals-season"]').text()).toBe('2998')

    clearNuxtData()
    serve(['2998', '2997'])
    const empty = (await mountRoute('/teams/161?medals=2997')).find('[data-testid="team-match-medals"]')
    expect(empty.findAll('nav a').map(link => link.text())).toEqual(['2998', '2997'])
    expect(empty.find('[data-testid="team-medals-none"]').exists()).toBe(true)
    expect(empty.find('[data-testid="team-medals-season"]').exists()).toBe(false)
  })
})

describe('games list (§ 9.2)', () => {
  it('a labelled game shows its label as a pictogram, named in its tooltip', async () => {
    const wrapper = await mountRoute('/competitions/2998/MED/games')
    const row = wrapper.find('[data-game="9461"]')
    expect(row.find('[data-testid="game-labels"] [data-medal="thriller"]').attributes('aria-label')).toContain('Suspense · Thriller')
    expect(wrapper.find('[data-game="9462"] [data-testid="game-labels"]').exists()).toBe(false)
  })
})

describe('shield (§ 7.3)', () => {
  const item = { code: 'powerplay', type: 'medal', scopes: ['T', 'P'], family: 'superiorite', data_level: 'T', name_fr: 'Supériorité', name_en: 'Powerplay', explanation_fr: '', explanation_en: '', icon: 'powerplay', icon_svg: '<path d="M13 2 4 14h7l-1 8 9-12h-7z"/>' } as MedalItem

  it('MED-62: the pictogram is in a family-coloured shield with the KPI watermark, and the counter from 2', async () => {
    const one = await mountSuspended(MedalShield, { props: { item } })
    expect(one.classes()).toContain('text-fam-superiorite')
    expect(one.find('svg text').text()).toBe('KPI')
    expect(one.find('[data-testid="medal-shield-count"]').exists()).toBe(false)
    const three = await mountSuspended(MedalShield, { props: { item, count: 3, size: 40 } })
    expect(three.find('[data-testid="medal-shield-count"]').text()).toBe('×3')
    expect(three.find('[data-testid="medal-shield-body"]').attributes('style')).toContain('width: 40px')
  })

  it('MED-62: every element of the explanations page has its shield', async () => {
    const wrapper = await mountRoute('/medals')
    const items = wrapper.findAll('[data-testid="medal-explained"]')
    expect(items.length).toBeGreaterThan(0)
    for (const element of items) expect(element.find('[data-testid="medal-shield"]').exists()).toBe(true)
  })
})

describe('season 2027 (§ 13)', () => {
  const catalogPaths = ['/medals/catalog', '/medals/catalog?season=2998']
  /** Serves the fixtures, each body changed by `change` first. */
  const respondWith = (change: (path: string, body: Body) => void) => api2.mockImplementation(async (path: string) => {
    const body = structuredClone(await fakeApi2<Body>(path))
    change(path, body)
    return body
  })

  it('MED-97: the stars of a medal under its shield, on the explanations page and the team page', async () => {
    respondWith((path, body) => {
      if (catalogPaths.includes(path)) Object.assign(body.items.find(item => item.code === 'hat_trick')!, { stars: 3, rate: 4.2 })
    })
    const page = await mountRoute('/medals')
    const stars = page.find('[data-testid="medal-explained"][data-medal="hat_trick"] [data-testid="medal-stars"]')
    expect(stars.text()).toBe('★★★')
    expect(stars.attributes('aria-label')).toBe('3 étoiles sur 5, obtenue dans 4,2 % des cas possibles')
    expect(page.find('[data-testid="medal-explained"][data-medal="powerplay"] [data-testid="medal-stars"]').exists()).toBe(false)
    const team = await mountRoute('/teams/161')
    expect(team.find('[data-testid="team-medal"][data-medal="hat_trick"] [data-testid="medal-stars"]').text()).toBe('★★★')
  })

  it('MED-89: the explanations page lists the « Esprit sportif » competitions and why', async () => {
    const section = (await mountRoute('/medals')).find('[data-testid="medal-sport-spirit"]')
    expect(section.text()).toContain('N15')
    expect(section.text()).toContain('N2D')
    expect(section.text()).toContain('On y récompense le jeu, pas l’écart.')
  })

  it('MED-91: a statistic of an « Esprit sportif » perimeter carries the badge, with its explanation', async () => {
    const normal = await mountRoute('/competitions/2998/MED/stats?stat=medals_teams')
    expect(normal.find('[data-testid="sport-spirit-badge"]').exists()).toBe(false)
    clearNuxtData()
    respondWith((path, body) => {
      if (path === '/competition/2998/MED/stats/medals_teams?limit=20') body.summary.sport_spirit = true
    })
    const badge = (await mountRoute('/competitions/2998/MED/stats?stat=medals_teams')).find('[data-testid="sport-spirit-badge"]')
    expect(badge.text()).toContain('Esprit sportif')
    expect(badge.find('button').attributes('aria-expanded')).toBe('false')
    await badge.find('button').trigger('click')
    expect(badge.text()).toContain('On y récompense le jeu, pas l’écart.')
  })

  it('§ 13.5: a group medal of the team shows with its count and no games', async () => {
    respondWith((path, body) => {
      if (path === '/team/161/medals?season=2998') body.medals.push({ code: 'group_fair_play', count: 1, games: [] })
      if (catalogPaths.includes(path)) body.items.push({ ...body.items.find(item => item.code === 'fair_play')!, code: 'group_fair_play', type: 'group', scopes: ['T'], data_level: 'S', name_fr: 'Fair-play du groupe', name_en: 'Group Fair Play' })
    })
    const medal = (await mountRoute('/teams/161')).find('[data-testid="team-medal"][data-medal="group_fair_play"]')
    expect(medal.find('[data-testid="team-medal-count"]').text()).toBe('1')
    expect(medal.find('details').exists()).toBe(false)
  })
})

describe('public readability (§ 13.10)', () => {
  const STATS = '/competition/2998/MED/stats'
  const vertou = { id: 9361, number: 161, label: 'Vertou I', logo: null }
  const game = { id: 9461, competition: 'MED', number: 79, date: '2998-05-10', team_a: vertou, team_b: { id: 9362, number: 162, label: 'Saint-Domineuc I', logo: null }, score_a: 3, score_b: 4 }
  const basis = { summary: { sport_spirit: false }, games_count: 4, reliable_games_count: 3, needs_reliable_timeline: true }
  /** The fixtures, plus statistics the 2998 captures do not hold. */
  const withStats = (stats: Record<string, unknown>) => api2.mockImplementation(async (path: string) => {
    if (path === STATS) return { kinds: ['scorers', ...Object.keys(stats)] }
    const kind = Object.keys(stats).find(code => path.startsWith(`${STATS}/${code}?`))
    return kind ? stats[kind] : fakeApi2(path)
  })

  it('MED-105: the stars stand above the shield, in a pill too, and its accessible name says them', async () => {
    api2.mockImplementation(async (path: string) => {
      const body = structuredClone(await fakeApi2<Body>(path))
      if (path.startsWith('/medals/catalog')) Object.assign(body.items.find(item => item.code === 'hat_trick')!, { stars: 3, rate: 4.2 })
      return body
    })
    const page = await mountRoute('/medals')
    const shield = page.find('[data-testid="medal-explained"][data-medal="hat_trick"] [data-testid="medal-shield"]')
    expect(shield.element.firstElementChild?.getAttribute('data-testid')).toBe('medal-stars')
    clearNuxtData()
    const players = await mountRoute(`${STATS.replace('/competition', '/competitions')}?stat=medals_players`)
    const pill = players.find('[data-testid="medal-pill"][data-medal="hat_trick"]')
    expect(pill.find('[data-testid="medal-stars"]').text()).toBe('★★★')
    expect(pill.attributes('aria-label')).toContain('3 étoiles sur 5')
    expect(players.find('[data-testid="medal-pill"][data-medal="powerplay"] [data-testid="medal-stars"]').exists()).toBe(false)
  })

  it('MED-106: every statistic table has its headers and the subject of each row', async () => {
    withStats({
      goal_timing: { kind: 'goal_timing', columns: [{ key: 'goals', type: 'integer' }], rows: [{ from: 0, to: 120, goals: 82 }], ...basis },
      first_goal_time: { kind: 'first_goal_time', columns: [{ key: 'seconds', type: 'seconds' }], rows: [{ game, team: vertou, seconds: 4 }], ...basis, summary: { average: 180, median: 113, sport_spirit: false } },
    })
    const timing = (await mountRoute('/competitions/2998/MED/stats?stat=goal_timing')).find('[data-testid="medal-table"]')
    expect(timing.findAll('th').map(cell => cell.text())).toEqual(['Tranche de jeu', 'Buts'])
    expect(timing.find('[data-testid="medal-row"]').text()).toContain('0–2′')
    clearNuxtData()
    const first = (await mountRoute('/competitions/2998/MED/stats?stat=first_goal_time')).find('[data-testid="medal-stat"]')
    expect(first.find('[data-testid="medal-table"]').findAll('th').map(cell => cell.text())).toEqual(['Match', 'Délai'])
    const row = first.find('[data-testid="medal-row"]').text()
    expect(row).toContain('Vertou I')
    expect(row).toContain('n° 79 · Vertou I 3-4 Saint-Domineuc I')
    expect(row).toContain('0:04')
    expect(first.find('[data-testid="medal-summary"]').text()).toContain('3:00')
    expect(first.find('[data-testid="medal-summary"]').text()).toContain('1:53')
  })

  it('MED-115: goal timing is drawn as bars, one group per period, above its table', async () => {
    withStats({
      goal_timing: {
        kind: 'goal_timing', columns: [{ key: 'goals', type: 'integer' }], ...basis,
        rows: [{ period: 'M1', from: 0, to: 300, goals: 8 }, { period: 'M1', from: 300, to: 600, goals: 4 }, { period: 'M2', from: 600, to: 900, goals: 6 }, { period: 'M2', from: 900, to: 1200, goals: 2 }, { period: 'P', from: 1200, to: null, goals: 1 }],
      },
    })
    const stat = (await mountRoute('/competitions/2998/MED/stats?stat=goal_timing')).find('[data-testid="medal-stat"]')
    const chart = stat.find('[data-testid="goal-timing-chart"]')
    expect(chart.findAll('[data-testid="goal-timing-period"]').map(group => group.find('figcaption').text())).toEqual(['1re mi-temps', '2e mi-temps', 'Prolongation'])
    expect(chart.findAll('[data-testid="goal-timing-bar"]')).toHaveLength(5)
    expect(chart.find('[data-testid="goal-timing-bar"] span:last-child').attributes('style')).toContain('height: 100%')
    expect(stat.find('[data-testid="medal-table"]').exists(), 'the table stays').toBe(true)
  })

  it('MED-119: games to watch open their sheet on app2, pairs name both referees, card timing is drawn', async () => {
    const referee = (last_name: string, first_name: string) => ({ last_name, first_name })
    withStats({
      // any code of the catalogue stands for a label here: the pill is what is checked
      highlights: { kind: 'highlights', columns: [], rows: [{ game, labels: ['hat_trick', 'unknown_label'] }], ...basis },
      referee_pairs: { kind: 'referee_pairs', columns: [{ key: 'games', type: 'integer' }, { key: 'per_game', type: 'decimal' }], rows: [{ referees: [referee('MARTIN', 'Anne'), referee('DURAND', 'Paul')], games: 2, per_game: null }], ...basis, summary: { sport_spirit: false, min_games: 5 } },
      referee_card_timing: {
        kind: 'referee_card_timing', columns: [{ key: 'games', type: 'integer' }, { key: 'slices', type: 'histogram' }], ...basis,
        rows: [{ referee: referee('MARTIN', 'Anne'), games: 6, slices: [1, 0, 2, 3, 0] }],
        summary: { sport_spirit: false, slices: [4, 1, 2, 3, 1], slice_seconds: 300, period_seconds: 600 },
      },
    })
    const highlights = (await mountRoute('/competitions/2998/MED/stats?stat=highlights')).find('[data-testid="medal-stat"]')
    const link = highlights.find('[data-testid="medal-game-link"]')
    expect(link.attributes('href')).toBe('https://app.kpi.localhost/game/9461')
    expect(link.attributes('target')).toBe('_blank')
    expect(highlights.findAll('[data-testid="medal-row"] [data-testid="medal-pill"]')).toHaveLength(1)
    clearNuxtData()
    const pairs = (await mountRoute('/competitions/2998/MED/stats?stat=referee_pairs')).find('[data-testid="medal-table"]')
    expect(pairs.find('th').text()).toBe('Binôme')
    expect(pairs.find('[data-testid="medal-row"]').text()).toContain('MARTIN Anne & DURAND Paul')
    expect(pairs.findAll('th').map(cell => cell.text())).toEqual(['Binôme', 'Matchs', 'Cartons par match'])
    expect((await mountRoute('/competitions/2998/MED/stats?stat=referee_pairs')).find('[data-testid="medal-pairs-note"]').text()).toContain('moins de 5 matchs')
    clearNuxtData()
    const timing = (await mountRoute('/competitions/2998/MED/stats?stat=referee_card_timing')).find('[data-testid="medal-stat"]')
    expect(timing.findAll('[data-testid="goal-timing-period"]').map(group => group.find('figcaption').text())).toEqual(['1re mi-temps', '2e mi-temps', 'Prolongation'])
    expect(timing.findAll('[data-testid="medal-row"] [data-testid="medal-mini-bars"] > span')).toHaveLength(5)
  })

  it('MED-121: card reasons are broken down for the perimeter, and the share of precise reasons has a header', async () => {
    const referee = { last_name: 'MARTIN', first_name: 'Anne' }
    withStats({
      referee_card_reasons: {
        kind: 'referee_card_reasons', columns: [{ key: 'games', type: 'integer' }, { key: 'recorded', type: 'percent' }], ...basis,
        rows: [{ referee, games: 6, reasons: { r_pad: 2 }, recorded: 50 }],
        summary: { sport_spirit: false, reasons: [{ code: 'r_pad', cards: 2, percent: 50 }, { code: 'none', cards: 1, percent: 25 }, { code: 'unknown', cards: 1, percent: 25 }], recorded: 50, cards: 4 },
      },
    })
    const stat = (await mountRoute('/competitions/2998/MED/stats?stat=referee_card_reasons')).find('[data-testid="medal-stat"]')
    expect(stat.find('[data-testid="medal-table"]').findAll('th').map(cell => cell.text())).toEqual(['Arbitre', 'Matchs', 'Motif précisé'])
    const first = stat.find('[data-testid="card-reason"]').text()
    expect(first).toContain('Pagaie')
    expect(first).toContain('2 · 50 %')
    expect(stat.findAll('[data-testid="card-reason"]')).toHaveLength(3)
    expect(stat.find('[data-testid="card-reasons"]').text()).toContain('Motif précisé pour 50 % des 4 cartons.')
  })

  it('MED-122: the statistics are grouped by section; MED-123: cards per game shows the average, never a ranking', async () => {
    const referee = (last_name: string) => ({ last_name, first_name: 'A' })
    withStats({
      discipline: { kind: 'discipline', columns: [{ key: 'cards', type: 'integer' }], rows: [], ...basis },
      goal_timing: { kind: 'goal_timing', columns: [{ key: 'goals', type: 'integer' }], rows: [], ...basis },
      referee_cards: {
        kind: 'referee_cards', columns: [{ key: 'games', type: 'integer' }, { key: 'per_game', type: 'decimal' }], ...basis,
        rows: [{ referee: referee('MARTIN'), games: 9, per_game: 1.2 }, { referee: referee('DURAND'), games: 6, per_game: 3.5 }],
        summary: { sport_spirit: false, average: 2.4 },
      },
    })
    const page = await mountRoute('/competitions/2998/MED/stats?stat=referee_cards')
    expect(page.findAll('[data-testid="stat-section"]').map(title => title.text())).toEqual(['Joueurs', 'Équipes', 'Matchs', 'Arbitres'])
    const stat = page.find('[data-testid="medal-stat"]')
    expect(stat.find('[data-testid="medal-summary"]').text()).toContain('2,4 cartons par match en moyenne')
    expect(stat.find('[data-testid="medal-summary"]').text()).toContain('pas une note de l')
    expect(stat.findAll('[data-testid="medal-row"]').map(row => row.text().split(' ')[0])).toEqual(['MARTIN', 'DURAND'])
  })

  it('MED-107: the collection of a team, « collected / existing », with its shields', async () => {
    withStats({ medals_collection: { kind: 'medals_collection', columns: [{ key: 'collected', type: 'integer' }, { key: 'available', type: 'integer' }], rows: [{ rank: 1, team: vertou, collected: 1, available: 19, medals: { hat_trick: 2 } }], ...basis } })
    const stat = (await mountRoute('/competitions/2998/MED/stats?stat=medals_collection')).find('[data-testid="medal-stat"]')
    expect(stat.findAll('th').map(cell => cell.text())).toEqual(['Équipe', 'Collection'])
    const row = stat.find('[data-testid="medal-row"]')
    expect(row.text()).toContain('1 / 19')
    expect(row.find('[data-testid="medal-pill"][data-medal="hat_trick"]').exists()).toBe(true)
  })
})

describe('medal tallies: points and readability (§ 13.21)', () => {
  const catalogPaths = ['/medals/catalog', '/medals/catalog?season=2998']
  /** Opener common (★), Hat-trick ★★★, Cage inviolée ★★★★★, the others without stars. */
  const withStars = () => api2.mockImplementation(async (path: string) => {
    const body = structuredClone(await fakeApi2<Body>(path))
    if (catalogPaths.includes(path)) {
      for (const [code, stars] of [['opener', 1], ['hat_trick', 3], ['clean_sheet', 5]] as const) Object.assign(body.items.find(item => item.code === code)!, { stars, rate: 1 })
    }
    return body
  })
  const columns = (wrapper: Awaited<ReturnType<typeof mountRoute>>) => wrapper.findAll('[data-testid="medal-table"] thead [data-testid="medal-shield"]').map(shield => shield.attributes('data-medal'))

  it('MED-127: the common medals (★) have no column until asked, the headers are shields named by a legend', async () => {
    withStars()
    const wrapper = await mountRoute('/competitions/2998/MED/stats?stat=medals_teams')
    expect(columns(wrapper)).not.toContain('opener')
    expect(wrapper.find('[data-testid="medal-column-label"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="medal-legend"]').text()).toContain('Cage inviolée · Clean Sheet')
    await wrapper.find('[data-testid="medal-show-common"] input').setValue(true)
    expect(columns(wrapper)).toContain('opener')
  })

  it('MED-128: families apart, the rarest first, then points, medals and different medals', async () => {
    withStars()
    const wrapper = await mountRoute('/competitions/2998/MED/stats?stat=medals_teams')
    const separated = wrapper.findAll('[data-testid="medal-table"] thead th[data-separated="true"] [data-testid="medal-shield"]').map(shield => shield.attributes('data-medal'))
    expect(separated.length).toBeGreaterThan(0)
    expect(wrapper.findAll('[data-testid="medal-tally-header"]').map(header => header.text())).toEqual(['Points', 'Médailles', 'Différentes'])
    const oscar = wrapper.find('[data-testid="medal-row"]')
    expect(oscar.find('[data-testid="medal-points"]').text()).toBe('11')
  })

  it('MED-129: a player shows shields only, a click names his medals; only common ones: « + N ★ »', async () => {
    withStars()
    const wrapper = await mountRoute('/competitions/2998/MED/stats?stat=medals_players')
    const rows = wrapper.findAll('[data-testid="medal-row"]')
    const ana = rows.find(row => row.text().includes('Ana'))!
    expect(ana.find('[data-testid="medal-pill"][data-medal="hat_trick"] [data-testid="medal-pill-name"]').exists()).toBe(false)
    expect(ana.find('[data-testid="medal-names"]').exists()).toBe(false)
    const toggle = ana.find('button[aria-expanded]')
    expect(toggle.classes()).toContain('cursor-pointer')
    expect(toggle.find('[data-testid="medal-names-chevron"]').exists()).toBe(true)
    await toggle.trigger('click')
    expect(toggle.attributes('aria-expanded')).toBe('true')
    expect(ana.find('[data-testid="medal-names"]').text()).toContain('Triplé · Hat-trick')
    const cleo = rows.find(row => row.text().includes('Cleo'))!
    expect(cleo.find('[data-testid="medal-hidden-common"]').text()).toBe('+ 1 ★')
  })
})
