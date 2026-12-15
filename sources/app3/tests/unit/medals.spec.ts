// Match medals: pure rules of the display (FEATURE_MATCH_MEDALS.md § 7, § 8).
import { describe, expect, it } from 'vitest'
import { api2Fixture } from '../fixtures/api2'
import { byFamily, hiddenCommonCount, rarestMedals, statSections, tallyColumns, formatStatCell, goalTimingGroups, histogramRows, periodLabel, isTimelineStat, statSubject, statSubjectKind, medalExplanation, medalLabel, medalName, sportSpiritExplanation, starsText, svgWithUniqueIds, type MedalCatalog } from '../../app/utils/medals'

const catalog = api2Fixture('/medals/catalog?season=2998').body as MedalCatalog
const item = (code: string) => catalog.items.find(entry => entry.code === code)!

describe('medal names (§ 1.1)', () => {
  it('MED-42: double name in French, the English name alone in English', () => {
    expect(medalName(item('powerplay'), 'fr')).toEqual({ main: 'Supériorité', english: 'Powerplay' })
    expect(medalName(item('powerplay'), 'en')).toEqual({ main: 'Powerplay', english: null })
    expect(medalName({ ...item('opener'), name_fr: 'Marathon', name_en: 'Marathon' }, 'fr')).toEqual({ main: 'Marathon', english: null })
    expect(medalLabel(item('powerplay'), 'fr')).toBe('Supériorité · Powerplay')
    expect(medalLabel(item('powerplay'), 'en')).toBe('Powerplay')
  })

  it('MED-41: the explanation of the language, rendered by api2 with the thresholds of the season', () => {
    expect(medalExplanation(item('hat_trick'), 'fr')).toBe('Marque 3 buts dans le match (au-delà : Quadruplé, Quintuplé).')
    expect(medalExplanation(item('hat_trick'), 'en')).toBe('Scores 3 goals in the game (more: Four-goal Haul, Five-goal Haul).')
  })
})

describe('catalogue', () => {
  it('MED-48: elements grouped by family in the order of the catalogue, statistics apart', () => {
    const groups = byFamily(catalog.items.filter(entry => entry.type !== 'stat'))
    expect(groups[0]!.family).toBe('elan')
    expect(groups[0]!.items.map(entry => entry.code)).toEqual(['opener'])
    expect(groups.map(group => group.family)).toContain('arbitrage')
  })

  it('a timeline statistic is recognised by the perimeter counts api2 adds to it', () => {
    expect(isTimelineStat({ kind: 'powerplay_rate', columns: [], rows: [], games_count: 4 })).toBe(true)
    expect(isTimelineStat({ kind: 'scorers', columns: [], rows: [] })).toBe(false)
  })
})

describe('pictograms (§ 7.1)', () => {
  it('the masks of a composed pictogram get ids unique in the page', () => {
    const svg = '<mask id="m-ref_knockout"><rect/></mask><g mask="url(#m-ref_knockout)"></g>'
    expect(svgWithUniqueIds(svg, 'x1')).toBe('<mask id="m-ref_knockout-x1"><rect/></mask><g mask="url(#m-ref_knockout-x1)"></g>')
  })
})

describe('season 2027 (§ 13)', () => {
  it('MED-97: the stars of an element, five at most, nothing without a measure', () => {
    expect(starsText(3)).toBe('★★★')
    expect(starsText(7)).toBe('★★★★★')
    expect(starsText(null)).toBe('')
    expect(starsText(undefined)).toBe('')
  })

  it('MED-89: the « Esprit sportif » explanation in the language of the page', () => {
    expect(sportSpiritExplanation(catalog.sport_spirit, 'fr')).toMatch(/^Compétition Esprit sportif : pas de médaille .*Quintuplé/)
    expect(sportSpiritExplanation(catalog.sport_spirit, 'en')).toMatch(/^Sportsmanship competition: no /)
    expect(sportSpiritExplanation(undefined, 'fr')).toBe('')
  })
})

describe('statistics tables (§ 13.10)', () => {
  const vertou = { id: 1, number: 97, label: 'Vertou I' }
  const game = { id: 9, number: 79, team_a: vertou, team_b: { id: 2, number: 608, label: 'Saint-Domineuc I' }, score_a: 3, score_b: 4 }

  it('MED-106: the subject of a row says the team, the game, the slice of play or the referee', () => {
    expect(statSubjectKind([{ from: 0, to: 120, goals: 82 }])).toBe('slice')
    expect(statSubject({ from: 0, to: 120 })).toEqual({ main: '0–2′', detail: null })
    expect(statSubject({ from: 1200, to: null })).toEqual({ main: '20′ +', detail: null })
    expect(statSubjectKind([{ game, team: vertou, seconds: 4 }])).toBe('game')
    expect(statSubject({ game, team: vertou })).toEqual({ main: 'Vertou I', detail: 'n° 79 · Vertou I 3-4 Saint-Domineuc I' })
    expect(statSubject({ game })).toEqual({ main: 'n° 79 · Vertou I 3-4 Saint-Domineuc I', detail: null })
    expect(statSubjectKind([{ team: vertou, percent: 80 }])).toBe('team')
    expect(statSubject({ team: vertou })).toEqual({ main: 'Vertou I', detail: null })
    expect(statSubjectKind([{ referee: { first_name: 'Ana', last_name: 'REF' } }])).toBe('referee')
    expect(statSubjectKind([])).toBe('team')
  })

  it('MED-106: durations in minutes and seconds, shares in %, nothing as « — »', () => {
    expect(formatStatCell(4, 'seconds')).toBe('0:04')
    expect(formatStatCell(113, 'seconds')).toBe('1:53')
    expect(formatStatCell(80, 'percent')).toBe('80 %')
    expect(formatStatCell(null, 'percent')).toBe('—')
    expect(formatStatCell(12, 'integer')).toBe('12')
    expect(formatStatCell(undefined, 'integer')).toBe('—')
  })
})

describe('goal timing chart (§ 13.15)', () => {
  it('MED-115: groups the slices by period, the highest bar at 100 %', () => {
    const groups = goalTimingGroups([
      { period: 'M1', from: 0, to: 240, goals: 10 },
      { period: 'M1', from: 240, to: 480, goals: 20 },
      { period: 'M2', from: 600, to: 840, goals: 5 },
      { period: 'P', from: 1200, to: null, goals: 0 },
    ])
    expect(groups.map(group => group.period)).toEqual(['M1', 'M2', 'P'])
    expect(groups[0]!.bars).toEqual([{ label: '0–4′', goals: 10, percent: 50 }, { label: '4–8′', goals: 20, percent: 100 }])
    expect(groups[2]!.bars).toEqual([{ label: '20′ +', goals: 0, percent: 0 }])
  })

  it('MED-115: no bar is higher than nothing when there is no goal', () => {
    expect(goalTimingGroups([{ period: 'M1', from: 0, to: 120, goals: 0 }])[0]!.bars[0]!.percent).toBe(0)
  })
})

describe('statistics, second pass (§ 13.16)', () => {
  it('MED-119: a pair of referees is named by both', () => {
    const row = { referees: [{ last_name: 'MARTIN', first_name: 'Anne' }, { last_name: 'DURAND', first_name: 'Paul' }], games: 2 }
    expect(statSubjectKind([row])).toBe('pair')
    expect(statSubject(row).main).toBe('MARTIN Anne & DURAND Paul')
  })

  it('MED-119: the card histogram becomes the rows of a chart, by half, the last slice for overtime', () => {
    expect(histogramRows([1, 2, 3, 0, 5], 300, 600)).toEqual([
      { period: 'M1', from: 0, to: 300, goals: 1 },
      { period: 'M1', from: 300, to: 600, goals: 2 },
      { period: 'M2', from: 600, to: 900, goals: 3 },
      { period: 'M2', from: 900, to: 1200, goals: 0 },
      { period: 'P', from: 1200, to: null, goals: 5 },
    ])
  })

  it('MED-118: names every overtime', () => {
    const t = (key: string, params?: Record<string, unknown>) => `${key}${params ? JSON.stringify(params) : ''}`
    expect(periodLabel('M1', t)).toBe('medals.period.M1')
    expect(periodLabel('P', t)).toBe('medals.period.P')
    expect(periodLabel('P2', t)).toBe('medals.periodN{"n":2}')
  })
})

describe('statistics by section (§ 13.18)', () => {
  it('MED-122: groups the statistics by section, in a fixed order, without empty sections', () => {
    expect(statSections(['referee_cards', 'goal_timing', 'future_kind', 'discipline', 'scorers', 'medals_referees'])).toEqual([
      { section: 'players', kinds: ['scorers'] },
      { section: 'teams', kinds: ['discipline'] },
      { section: 'games', kinds: ['goal_timing'] },
      { section: 'referees', kinds: ['referee_cards', 'medals_referees'] },
      { section: 'other', kinds: ['future_kind'] },
    ])
    expect(statSections(['scorers'])).toEqual([{ section: 'players', kinds: ['scorers'] }])
  })
})

describe('medal tallies (§ 13.21)', () => {
  const starred = (code: string, stars: number | null) => ({ ...item(code), stars })
  const byCode = new Map([
    ['opener', starred('opener', 1)], ['golden_goal', starred('golden_goal', 4)], ['hat_trick', starred('hat_trick', 3)],
    ['clean_sheet', starred('clean_sheet', 5)], ['fair_play', starred('fair_play', null)], ['powerplay', starred('powerplay', 2)],
  ])
  const codes = ['opener', 'golden_goal', 'powerplay', 'hat_trick', 'clean_sheet', 'fair_play']
  const rows = [{ medals: { opener: 2, hat_trick: 1, clean_sheet: 2, fair_play: 4 } }, { medals: { opener: 1, fair_play: 3 } }]

  it('MED-127: the common medals (★) and the medals nobody shown has are left out, unless asked', () => {
    expect(tallyColumns(codes, rows, byCode, false).map(column => column.code)).toEqual(['hat_trick', 'clean_sheet', 'fair_play'])
    expect(tallyColumns(codes, rows, byCode, true).map(column => column.code)).toContain('opener')
  })

  it('MED-128: columns by family in catalogue order, the rarest first in a family, a separator between families', () => {
    const family = new Map([...byCode].map(([code, entry]) => [code, { ...entry, family: 'defense' as const }]))
    family.set('opener', { ...family.get('opener')!, family: 'elan' })
    const columns = tallyColumns(['opener', 'hat_trick', 'clean_sheet', 'fair_play'], rows, family, true)
    expect(columns.map(column => [column.code, column.separated])).toEqual([['opener', false], ['clean_sheet', true], ['hat_trick', false], ['fair_play', false]])
  })

  it('MED-129: the medals of a person rarest first, and the count of the common ones left out', () => {
    expect(rarestMedals(rows[0]!.medals, byCode, false).map(([code]) => code)).toEqual(['clean_sheet', 'hat_trick', 'fair_play'])
    expect(rarestMedals(rows[0]!.medals, byCode, true).map(([code]) => code)).toEqual(['clean_sheet', 'hat_trick', 'opener', 'fair_play'])
    expect(hiddenCommonCount(rows[0]!.medals, byCode, false)).toBe(2)
    expect(hiddenCommonCount(rows[0]!.medals, byCode, true)).toBe(0)
  })
})
