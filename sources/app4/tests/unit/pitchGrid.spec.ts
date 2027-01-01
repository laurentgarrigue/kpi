import { describe, expect, it } from 'vitest'
import { comparePitches, isBreakGame, normalizeTime, pitchConflictIds, pitchDays, planningSections, sharesVenue, type PitchGame } from '../../utils/pitchGrid'

const game = (id: number, dateMatch: string | null, heureMatch: string | null, terrain: string | null, lieu: string | null = null, codeTypeclt: string | null = null): PitchGame =>
  ({ id, dateMatch, heureMatch, terrain, lieu, codeTypeclt })

describe('pitch grid', () => {
  it('GAM-PIT-01: one grid per date, one column per pitch, one row per time, in order', () => {
    const days = pitchDays([
      game(1, '2026-06-02', '10:00:00', '2'),
      game(2, '2026-06-01', '11:00', '1'),
      game(3, '2026-06-01', '09:00', '10'),
      game(4, '2026-06-01', '09:00', '1'),
    ])
    expect(days.map(d => d.date)).toEqual(['2026-06-01', '2026-06-02'])
    expect(days[0]!.pitches).toEqual(['1', '10'])
    expect(days[0]!.rows.map(r => r.time)).toEqual(['09:00', '11:00'])
    expect(days[0]!.rows[0]!.cells['1']!.map(g => g.id)).toEqual([4])
    expect(days[1]!.rows[0]!.time).toBe('10:00')
  })

  it('GAM-PIT-01: several games on the same slot and pitch share the cell', () => {
    const [day] = pitchDays([game(1, '2026-06-01', '09:00', '1'), game(2, '2026-06-01', '09:00', ' 1 ')])
    expect(day!.rows[0]!.cells['1']!.map(g => g.id)).toEqual([1, 2])
  })

  it('GAM-PIT-01: games without pitch, time or date are kept, shown last', () => {
    const days = pitchDays([game(1, null, null, null), game(2, '2026-06-01', null, 'A'), game(3, '2026-06-01', '09:00', '')])
    expect(days.map(d => d.date)).toEqual(['2026-06-01', ''])
    expect(days[0]!.pitches).toEqual(['A', ''])
    expect(days[0]!.rows.map(r => r.time)).toEqual(['09:00', ''])
  })

  it('sorts numeric pitches numerically, before named ones', () => {
    expect(['B', '', '10', '2', 'A'].sort(comparePitches)).toEqual(['2', '10', 'A', 'B', ''])
  })

  it('normalizes times', () => {
    expect(normalizeTime('9:05:00')).toBe('09:05')
    expect(normalizeTime('')).toBeNull()
    expect(normalizeTime(null)).toBeNull()
  })
})

describe('pitch conflicts', () => {
  it('GAM-PIT-04: two games on the same slot and pitch are both flagged', () => {
    expect(pitchConflictIds([game(1, '2026-06-01', '09:00', '1'), game(2, '2026-06-01', '09:00', '1')])).toEqual(new Set([1, 2]))
  })

  it('GAM-PIT-04: games less than 30 minutes apart on the same pitch are flagged, 30 minutes is fine', () => {
    const ids = pitchConflictIds([
      game(1, '2026-06-01', '09:00', '1'),
      game(2, '2026-06-01', '09:20', '1'),
      game(3, '2026-06-01', '10:00', '1'),
      game(4, '2026-06-01', '10:30', '1'),
    ])
    expect(ids).toEqual(new Set([1, 2]))
  })

  it('GAM-PIT-04: other pitch, other date or missing data never conflict', () => {
    expect(pitchConflictIds([
      game(1, '2026-06-01', '09:00', '1'),
      game(2, '2026-06-01', '09:00', '2'),
      game(3, '2026-06-02', '09:00', '1'),
      game(4, '2026-06-01', '09:00', null),
      game(5, '2026-06-01', null, '1'),
    ]).size).toBe(0)
  })

  it('GAM-PIT-04: the same pitch number at two venues is two different pitches', () => {
    expect(pitchConflictIds([
      game(1, '2026-03-07', '12:00', '1', 'Sucé-sur-Erdre'),
      game(2, '2026-03-07', '12:00', '1', 'Avion'),
      game(3, '2026-03-07', '12:15', '1', 'Avion'),
    ])).toEqual(new Set([2, 3]))
  })

  it('GAM-PIT-04: venue spelling differences in case and spaces are the same venue', () => {
    expect(pitchConflictIds([
      game(1, '2026-03-07', '12:00', '1', 'Avion'),
      game(2, '2026-03-07', '12:00', '1', ' AVION '),
    ])).toEqual(new Set([1, 2]))
  })

  it('GAM-PIT-04: a slot is shared only by games of the same venue', () => {
    const sucé = game(1, '2026-03-07', '12:00', '1', 'Sucé-sur-Erdre')
    const avion = game(2, '2026-03-07', '12:00', '1', 'Avion')
    expect(sharesVenue([sucé, avion])).toBe(false)
    expect(sharesVenue([sucé, avion, game(3, '2026-03-07', '12:00', '1', 'Avion')])).toBe(true)
  })

  it('honours a custom interval', () => {
    expect(pitchConflictIds([game(1, '2026-06-01', '09:00', '1'), game(2, '2026-06-01', '09:40', '1')], 45)).toEqual(new Set([1, 2]))
  })

  it('GAM-PIT-06: Pause and Break phases are virtual placeholder games', () => {
    expect(isBreakGame({ phase: 'Pause' })).toBe(true)
    expect(isBreakGame({ phase: 'Break' })).toBe(true)
    expect(isBreakGame({ phase: 'Poule A' })).toBe(false)
    expect(isBreakGame({ phase: null })).toBe(false)
  })
})

describe('planning sections', () => {
  const chpt = (id: number, date: string | null, time: string, lieu: string) => game(id, date, time, '1', lieu, 'CHPT')
  const summary = (games: PitchGame[]) =>
    planningSections(games).map(s => [s.date, s.venue, s.games.map(g => g.id)])

  it('GAM-PIT-07: championship games are split by date then venue, keeping their order', () => {
    expect(summary([
      chpt(1, '2026-03-07', '11:15', 'Sucé-sur-Erdre'),
      chpt(16, '2026-03-07', '12:00', 'Avion'),
      chpt(2, '2026-03-07', '12:00', 'Sucé-sur-Erdre'),
      chpt(30, '2026-03-08', '09:00', 'Avion'),
      chpt(17, '2026-03-07', '13:15', ' avion '),
    ])).toEqual([
      ['2026-03-07', 'Avion', [16, 17]],
      ['2026-03-07', 'Sucé-sur-Erdre', [1, 2]],
      ['2026-03-08', 'Avion', [30]],
    ])
  })

  it('GAM-PIT-07: other competition types are left as they are', () => {
    const cup = [game(2, '2026-03-08', '09:00', '1', 'B', 'CP'), game(1, '2026-03-07', '09:00', '1', 'A', 'CP')]
    expect(summary(cup)).toEqual([['', null, [2, 1]]])
  })

  it('GAM-PIT-07: mixed types keep the other games of a date together, undated games last', () => {
    expect(summary([
      chpt(1, null, '09:00', 'Avion'),
      chpt(2, '2026-03-07', '09:00', 'Avion'),
      game(3, '2026-03-07', '10:00', '1', 'Caen', 'CP'),
      game(4, '2026-03-07', '11:00', '1', 'Brest', 'CP'),
    ])).toEqual([
      ['2026-03-07', null, [3, 4]],
      ['2026-03-07', 'Avion', [2]],
      ['', 'Avion', [1]],
    ])
  })
})
