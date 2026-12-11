// Admin page of the match medals (FEATURE_MATCH_MEDALS.md § 9.3): pure display rules of the statistics.
import { describe, expect, it } from 'vitest'
import { auditAwardText, awardsBasis, awardsPerGame, changedThresholds, thresholdChanges, formatStatValue, formatThreshold, humanizeKey, isRefereeKind, matchesQuery, sortCatalog, starsText, statRowText, statSubject, gameSheetUrl, thresholdsUsed, type AdminMedalItem } from '../../utils/medals'

describe('statistics of the admin page', () => {
  it('names the subject of a row: team, referee, pair, player or game', () => {
    expect(statSubject({ team: { label: 'Medal Oscar' } })).toBe('Medal Oscar')
    expect(statSubject({ referee: { first_name: 'One', last_name: 'REFEREE' } })).toBe('REFEREE One')
    expect(statSubject({ referees: [{ first_name: 'One', last_name: 'REFEREE' }, { first_name: 'Two', last_name: 'REFEREE' }] })).toBe('REFEREE One + REFEREE Two')
    expect(statSubject({ first_name: 'Ana', last_name: 'MEDAL', team: { label: 'Medal Oscar' } })).toBe('MEDAL Ana (Medal Oscar)')
    expect(statSubject({ game: { number: 61, team_a: { label: 'A' }, team_b: { label: 'B' }, score_a: 4, score_b: 3 } })).toBe('n° 61 · A 4-3 B')
    expect(statSubject({ from: 120, to: 240 })).toBe('2–4′')
    expect(statSubject({ from: 1200, to: null })).toBe('1200 s +')
  })

  it('MED-54: a missing indicator (too few games) reads « — », a rate « % », nested counts inline', () => {
    expect(formatStatValue(null, 'decimal')).toBe('—')
    expect(formatStatValue(67, 'percent')).toBe('67 %')
    expect(formatStatValue({ V: 2, J: 1 }, 'integer')).toBe('V 2 · J 1')
    expect(formatStatValue([0, 2, 1], 'histogram')).toBe('0 2 1')
    expect(formatStatValue(2.5, 'decimal')).toBe('2.5')
  })

  it('referee statistics are shown in their own tab', () => {
    expect(isRefereeKind('referee_cards')).toBe(true)
    expect(isRefereeKind('medals_referees')).toBe(true)
    expect(isRefereeKind('powerplay_rate')).toBe(false)
  })
})

describe('search of the admin page (front-end only)', () => {
  it('matches without case or accents, every word of the query', () => {
    expect(matchesQuery('supériorite', 'Supériorité · Powerplay')).toBe(true)
    expect(matchesQuery('POWER sup', 'Supériorité · Powerplay')).toBe(true)
    expect(matchesQuery('triplé', 'Supériorité', 'Powerplay')).toBe(false)
    expect(matchesQuery('', 'anything')).toBe(true)
    expect(matchesQuery('  ', 'anything')).toBe(true)
  })

  it('searches a statistic row on its subject and on its values', () => {
    const row = { team: { label: 'Medal Oscar' }, opened: 3, percent: 67 }
    const columns = [{ key: 'opened', type: 'integer' }, { key: 'percent', type: 'percent' }]
    expect(statRowText(row, columns)).toContain('Medal Oscar')
    expect(matchesQuery('67 %', statRowText(row, columns))).toBe(true)
  })
})

describe('thresholds of the admin page', () => {
  it('lists the current thresholds an element uses, from the variables of its explanation', () => {
    const current = { bounceBackSeconds: 60, comebackDeficit: 3, permanentCards: ['D'] }
    expect(thresholdsUsed('Marque moins de {bounceBackSeconds} secondes après {bounceBackSeconds} ou {comebackDeficit}.', current))
      .toEqual([{ key: 'bounceBackSeconds', value: 60 }, { key: 'comebackDeficit', value: 3 }])
    expect(thresholdsUsed('Le match va en prolongation.', current)).toEqual([])
    expect(thresholdsUsed('{unknown}', current)).toEqual([])
  })

  it('shows what a season froze differently from the current thresholds', () => {
    expect(changedThresholds({ a: 1, b: 2, c: ['D'] }, { a: 1, b: 3, c: ['D'] })).toEqual([{ key: 'b', frozen: 2, current: 3 }])
    expect(changedThresholds({ a: 1 }, { a: 1 })).toEqual([])
  })

  it('reads a threshold key and value', () => {
    expect(humanizeKey('bounceBackSeconds')).toBe('Bounce back seconds')
    expect(formatThreshold(['D', 'R'])).toBe('D, R')
    expect(formatThreshold(60)).toBe('60')
  })
})

describe('editing the default thresholds', () => {
  const current = { bounceBackSeconds: 30, hatTrickGoals: 3, permanentCards: ['D'] }

  it('sends only what differs from the current thresholds', () => {
    expect(thresholdChanges({ bounceBackSeconds: 45, hatTrickGoals: 3, permanentCards: ['D'] }, current)).toEqual({ bounceBackSeconds: 45 })
    expect(thresholdChanges({ bounceBackSeconds: 30, hatTrickGoals: 3, permanentCards: ['D'] }, current)).toEqual({})
  })

  it('reads a typed number, and keeps cards in their order', () => {
    expect(thresholdChanges({ bounceBackSeconds: '45', hatTrickGoals: 3, permanentCards: ['D'] }, current)).toEqual({ bounceBackSeconds: 45 })
    expect(thresholdChanges({ bounceBackSeconds: 30, hatTrickGoals: 3, permanentCards: ['D', 'R'] }, current)).toEqual({ permanentCards: ['R', 'D'] })
    expect(thresholdChanges({ bounceBackSeconds: 30, hatTrickGoals: 3, permanentCards: ['R', 'D'] }, { ...current, permanentCards: ['R', 'D'] })).toEqual({})
  })

  it('leaves an empty field out (the form shows it as invalid)', () => {
    expect(thresholdChanges({ bounceBackSeconds: '', hatTrickGoals: 3, permanentCards: ['D'] }, current)).toEqual({})
  })
})

describe('proportion of awards in the catalogue', () => {
  const season = { games_count: 2024, reliable_games_count: 1819 }

  it('counts against the complete sheets for a timeline element, the validated games otherwise', () => {
    expect(awardsBasis('T', season)).toEqual({ games: 1819, reliable: true })
    expect(awardsBasis('S', season)).toEqual({ games: 2024, reliable: false })
    expect(awardsBasis('T', undefined)).toBeNull()
  })

  it('gives the awards per game, which can exceed 1 (one per player, one per team)', () => {
    expect(awardsPerGame(3611, 1819)).toBeCloseTo(1.985, 3)
    expect(awardsPerGame(0, 1819)).toBe(0)
    expect(awardsPerGame(5, 0)).toBeNull()
    expect(awardsPerGame(null, 100)).toBeNull()
  })
})

describe('games behind the figures (MED-80)', () => {
  it('names a player award with the time of the fact, a team award with its side', () => {
    expect(auditAwardText({ scope: 'player', side: 'A', first_name: 'Ana', last_name: 'MEDAL', period: 'M1', remaining: 585 })).toBe('MEDAL Ana · M1 09:45')
    expect(auditAwardText({ scope: 'team', side: 'B', first_name: null, last_name: null, period: 'M2', remaining: 0 })).toBe('B · M2 00:00')
    expect(auditAwardText({ scope: 'player', side: 'A', first_name: 'Ana', last_name: 'MEDAL', period: null, remaining: null })).toBe('MEDAL Ana')
  })

  it('opens the sheet of a game in app2', () => {
    expect(gameSheetUrl('https://app.kpi.localhost', 9461)).toBe('https://app.kpi.localhost/game/9461')
    expect(gameSheetUrl('https://app.kpi.localhost/', 9461)).toBe('https://app.kpi.localhost/game/9461')
  })
})

describe('season 2027 of the catalogue (§ 13)', () => {
  const item = (code: string, extra: Partial<AdminMedalItem>): AdminMedalItem => ({
    code, type: 'medal', scopes: ['T'], family: 'elan', data_level: 'T', name_fr: code, name_en: code, explanation_fr: '', explanation_en: '',
    explanation_fr_template: '', explanation_en_template: '', icon_svg: '', status: 'active', published_app2: false, published_app3: false,
    sort_order: 0, awards: 0, updated_at: null, updated_by: null, stars: null, rate: null, sport_spirit_withheld: false, ...extra,
  })
  const items = [
    item('a', { type: 'stat', awards: null, stars: null, sort_order: 1, status: 'active', data_level: 'S' }),
    item('b', { type: 'medal', awards: 12, stars: 2, sort_order: 2, status: 'retired', data_level: 'T' }),
    item('c', { type: 'label', awards: 40, stars: 1, sort_order: 3, status: 'active', data_level: 'T' }),
    item('d', { type: 'medal', awards: 3, stars: 5, sort_order: 4, status: 'active', data_level: 'S' }),
  ]
  const codes = (list: AdminMedalItem[]) => list.map(entry => entry.code)

  it('MED-98: sorts by awards, most first by default, and both ways on type, data, status and stars', () => {
    expect(codes(sortCatalog(items, 'awards', 'desc'))).toEqual(['c', 'b', 'd', 'a'])
    expect(codes(sortCatalog(items, 'awards', 'asc'))).toEqual(['d', 'b', 'c', 'a'])
    expect(codes(sortCatalog(items, 'stars', 'desc'))).toEqual(['d', 'b', 'c', 'a'])
    expect(codes(sortCatalog(items, 'stars', 'asc'))).toEqual(['c', 'b', 'd', 'a'])
    expect(codes(sortCatalog(items, 'type', 'asc'))).toEqual(['b', 'd', 'c', 'a'])
    expect(codes(sortCatalog(items, 'status', 'asc'))).toEqual(['a', 'c', 'd', 'b'])
    expect(codes(sortCatalog(items, 'data_level', 'desc'))).toEqual(['b', 'c', 'a', 'd'])
    expect(codes(items), 'the list itself is not changed').toEqual(['a', 'b', 'c', 'd'])
  })

  it('MED-97: writes the stars, five at most, nothing without a measure', () => {
    expect(starsText(3)).toBe('★★★')
    expect(starsText(null)).toBe('')
  })

  it('MED-88: sends the « Esprit sportif » list when it changes, unfiltered by the card order', () => {
    const current = { permanentCards: ['D'], sportSpiritCompetitions: ['N15'] }
    expect(thresholdChanges({ permanentCards: ['D'], sportSpiritCompetitions: ['N15', 'N2D'] }, current)).toEqual({ sportSpiritCompetitions: ['N15', 'N2D'] })
    expect(thresholdChanges({ permanentCards: ['D'], sportSpiritCompetitions: ['N15'] }, current)).toEqual({})
  })
})
