// Pure helpers of the games page « Pitches » view (PAGE_MATCHS.md § 2.7) and of the pitch
// double-booking check of the planning bar (§ 2.6): no Nuxt, no state, unit-tested.

/** Minimum gap (minutes) between the start times of two games on the same pitch, by default. */
export const DEFAULT_PITCH_MIN_INTERVAL = 30

/** Virtual phases: their games are placeholders showing an empty slot (no teams, referees nor number). */
const BREAK_PHASES = ['Pause', 'Break']

export const isBreakGame = (game: { phase?: string | null }): boolean =>
  !!game.phase && BREAK_PHASES.includes(game.phase)

/** Fields of a game this module reads (structurally compatible with `Game`). */
export interface PitchGame {
  id: number
  dateMatch: string | null
  heureMatch: string | null
  terrain: string | null
  lieu: string | null
  codeTypeclt: string | null
}

export interface PlanningSection<G> {
  /** '' when undated, or when the games are not split. */
  date: string
  /** Venue of a championship block, null otherwise. */
  venue: string | null
  games: G[]
}

export interface PitchRow<G> {
  time: string
  /** Games of the slot, per pitch (several games = double-booked slot). */
  cells: Record<string, G[]>
}

export interface PitchDay<G> {
  date: string
  pitches: string[]
  rows: PitchRow<G>[]
}

/** "HH:MM[:SS]" → "HH:MM", or null when not a time. */
export function normalizeTime(time: string | null): string | null {
  const match = /^(\d{1,2}):(\d{2})/.exec(time ?? '')
  return match ? `${match[1]!.padStart(2, '0')}:${match[2]}` : null
}

function toMinutes(time: string): number {
  const [hours, minutes] = time.split(':').map(Number)
  return hours! * 60 + minutes!
}

/** Pitch key: games on « 1 » and « 1 » are on the same pitch; an empty pitch stays empty. */
function pitchKey(pitch: string | null): string {
  return (pitch ?? '').trim()
}

/** Venue key: pitch numbers are only unique within a venue. */
function venueKey(venue: string | null): string {
  return (venue ?? '').trim().toLowerCase()
}

/** True when at least two of these games are played at the same venue. */
export function sharesVenue(games: readonly PitchGame[]): boolean {
  return new Set(games.map(game => venueKey(game.lieu))).size < games.length
}

/** Dates and times in chronological order, the empty one last. */
function compareEmptyLast(a: string, b: string): number {
  if (a === '' || b === '') return (a === '' ? 1 : 0) - (b === '' ? 1 : 0)
  return a.localeCompare(b)
}

const isChampionship = (game: PitchGame): boolean => game.codeTypeclt === 'CHPT'

/**
 * Championship games are played per venue: one block per date and venue, in that order, the
 * input order kept inside a block. Without any championship game the list is left as it is.
 */
export function planningSections<G extends PitchGame>(games: readonly G[]): PlanningSection<G>[] {
  if (!games.some(isChampionship)) return [{ date: '', venue: null, games: [...games] }]
  const sections = new Map<string, PlanningSection<G>>()
  for (const game of games) {
    const date = game.dateMatch ?? ''
    const venue = isChampionship(game) ? (game.lieu ?? '').trim() : null
    const key = `${date}|${venue === null ? '' : `@${venueKey(venue)}`}`
    const section = sections.get(key) ?? { date, venue, games: [] }
    section.games.push(game)
    sections.set(key, section)
  }
  return [...sections.values()].sort((a, b) =>
    compareEmptyLast(a.date, b.date) || (a.venue ?? '').localeCompare(b.venue ?? ''))
}

/** Numeric pitches first in numeric order, then the others alphabetically, the unassigned one last. */
export function comparePitches(a: string, b: string): number {
  if (a === '' || b === '') return a === b ? 0 : a === '' ? 1 : -1
  const [na, nb] = [Number(a), Number(b)]
  const [ia, ib] = [Number.isFinite(na), Number.isFinite(nb)]
  if (ia && ib) return na - nb
  if (ia !== ib) return ia ? -1 : 1
  return a.localeCompare(b)
}

/**
 * Ids of the games whose pitch is double-booked: on the same date, venue and pitch, two consecutive
 * games start less than `minInterval` minutes apart (a same-slot clash is the 0-minute case).
 * Games without a pitch, a date or a time are ignored.
 */
export function pitchConflictIds(games: readonly PitchGame[], minInterval = DEFAULT_PITCH_MIN_INTERVAL): Set<number> {
  const groups = new Map<string, { id: number, minutes: number }[]>()
  for (const game of games) {
    const pitch = pitchKey(game.terrain).toLowerCase()
    const time = normalizeTime(game.heureMatch)
    if (!pitch || !game.dateMatch || !time) continue
    const key = `${game.dateMatch}|${venueKey(game.lieu)}|${pitch}`
    groups.set(key, [...(groups.get(key) ?? []), { id: game.id, minutes: toMinutes(time) }])
  }
  const conflicted = new Set<number>()
  for (const list of groups.values()) {
    list.sort((a, b) => a.minutes - b.minutes)
    for (let i = 1; i < list.length; i++) {
      if (list[i]!.minutes - list[i - 1]!.minutes < minInterval) {
        conflicted.add(list[i - 1]!.id)
        conflicted.add(list[i]!.id)
      }
    }
  }
  return conflicted
}

/**
 * One time × pitch grid per date, dates and times in chronological order. Games without a date
 * are grouped under the '' date, games without a time under the '' row (shown last).
 */
export function pitchDays<G extends PitchGame>(games: readonly G[]): PitchDay<G>[] {
  const byDate = new Map<string, G[]>()
  for (const game of games) {
    const date = game.dateMatch ?? ''
    byDate.set(date, [...(byDate.get(date) ?? []), game])
  }
  return [...byDate.keys()].sort(compareEmptyLast).map((date) => {
    const dayGames = byDate.get(date)!
    const pitches = [...new Set(dayGames.map(game => pitchKey(game.terrain)))].sort(comparePitches)
    const rows = new Map<string, Record<string, G[]>>()
    for (const game of dayGames) {
      const time = normalizeTime(game.heureMatch) ?? ''
      const cells = rows.get(time) ?? {}
      const pitch = pitchKey(game.terrain)
      cells[pitch] = [...(cells[pitch] ?? []), game]
      rows.set(time, cells)
    }
    return {
      date,
      pitches,
      rows: [...rows.keys()].sort(compareEmptyLast).map(time => ({ time, cells: rows.get(time)! })),
    }
  })
}
