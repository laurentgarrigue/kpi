/**
 * Match medals: pure display rules (DOC/specs/public/FEATURE_MATCH_MEDALS.md § 7, § 8). Names, explanations and
 * pictograms come from the api2 catalogue (`/medals/catalog`), never from the code: publishing a new element needs
 * no deployment of the site.
 */

export type MedalFamily = 'elan' | 'reaction' | 'endurance' | 'superiorite' | 'finition' | 'defense' | 'esprit' | 'arbitrage' | 'match' | 'analyse'

export interface MedalItem {
  code: string
  type: 'medal' | 'label' | 'stat' | 'group'
  /** T team, P player, R referee. */
  scopes: string[]
  family: MedalFamily
  data_level: 'S' | 'T'
  name_fr: string
  name_en: string
  explanation_fr: string
  explanation_en: string
  icon: string
  /** Inner markup of the 24 × 24 pictogram, in `currentColor`. */
  icon_svg: string
  surfaces?: ('app2' | 'app3')[]
  /** Rarity of the season (§ 13.6): 1 to 5 stars and the share of the possible awards, in %; null without a measure. */
  stars?: number | null
  rate?: number | null
  /** Not awarded in the « Esprit sportif » competitions (§ 13.4). */
  sport_spirit_withheld?: boolean
}

/** What a shield, its stars and its pictogram need: a catalogue item or the medal of a shared attribution. */
export type MedalVisual = Pick<MedalItem, 'code' | 'family' | 'icon_svg' | 'stars'> & Partial<Pick<MedalItem, 'rate'>>

/** « Esprit sportif » competitions of the season and the generated explanation of their badge (§ 13.4). */
export interface SportSpirit {
  competitions: string[]
  withheld: string[]
  explanation_fr: string
  explanation_en: string
}

export interface MedalCatalog {
  season: string | null
  seasons: string[]
  sport_spirit?: SportSpirit
  items: MedalItem[]
}

export interface MedalName {
  main: string
  /** The English name next to the French one, until the vocabulary settles (§ 1.1); null when identical. */
  english: string | null
}

const ENGLISH = 'en'
const MAX_STARS = 5

/** Family colour (pictogram, counter) and tinted disc; literal classes so that Tailwind generates them. */
export const FAMILY_CLASSES: Record<MedalFamily, { text: string, disc: string }> = {
  elan: { text: 'text-fam-elan', disc: 'bg-fam-elan/15 ring-fam-elan/35' },
  reaction: { text: 'text-fam-reaction', disc: 'bg-fam-reaction/15 ring-fam-reaction/35' },
  endurance: { text: 'text-fam-endurance', disc: 'bg-fam-endurance/15 ring-fam-endurance/35' },
  superiorite: { text: 'text-fam-superiorite', disc: 'bg-fam-superiorite/15 ring-fam-superiorite/35' },
  finition: { text: 'text-fam-finition', disc: 'bg-fam-finition/15 ring-fam-finition/35' },
  defense: { text: 'text-fam-defense', disc: 'bg-fam-defense/15 ring-fam-defense/35' },
  esprit: { text: 'text-fam-esprit', disc: 'bg-fam-esprit/15 ring-fam-esprit/35' },
  arbitrage: { text: 'text-fam-arbitrage', disc: 'bg-fam-arbitrage/15 ring-fam-arbitrage/35' },
  match: { text: 'text-fam-match', disc: 'bg-fam-match/15 ring-fam-match/35' },
  analyse: { text: 'text-fam-analyse', disc: 'bg-fam-analyse/15 ring-fam-analyse/35' },
}

export function medalName(item: Pick<MedalItem, 'name_fr' | 'name_en'>, locale: string): MedalName {
  if (locale === ENGLISH) {
    return { main: item.name_en, english: null }
  }
  return { main: item.name_fr, english: item.name_fr === item.name_en ? null : item.name_en }
}

/** « Supériorité · Powerplay » in French, « Powerplay » in English: for labels and accessible names. */
export function medalLabel(item: Pick<MedalItem, 'name_fr' | 'name_en'>, locale: string): string {
  const { main, english } = medalName(item, locale)
  return english ? `${main} · ${english}` : main
}

export function medalExplanation(item: Partial<Pick<MedalItem, 'explanation_fr' | 'explanation_en'>>, locale: string): string {
  return (locale === ENGLISH ? item.explanation_en : item.explanation_fr) ?? ''
}

/** « ★★★ » (MED-97); nothing without a measure. */
export function starsText(stars: number | null | undefined): string {
  return stars ? '★'.repeat(Math.min(stars, MAX_STARS)) : ''
}

export function sportSpiritExplanation(sportSpirit: SportSpirit | undefined, locale: string): string {
  return (locale === ENGLISH ? sportSpirit?.explanation_en : sportSpirit?.explanation_fr) ?? ''
}

/** @returns families in the order of their first element in the catalogue */
export function byFamily(items: MedalItem[]): { family: MedalFamily, items: MedalItem[] }[] {
  const groups = new Map<MedalFamily, MedalItem[]>()
  for (const item of items) {
    groups.set(item.family, [...(groups.get(item.family) ?? []), item])
  }
  return [...groups].map(([family, members]) => ({ family, items: members }))
}

/** Timeline statistics carry the counts of their perimeter (§ 3.4); the historical ones (scorers) do not. */
export function isTimelineStat(stat: { games_count?: number }): boolean {
  return stat.games_count !== undefined
}

/** Composed pictograms hold a mask: its id must be unique in the page, the pictogram being drawn many times. */
export function svgWithUniqueIds(svg: string, suffix: string): string {
  return svg.replace(/(id="|url\(#)(m-[a-z_]+)/g, `$1$2-${suffix}`)
}

interface StatTeam { label: string }
interface StatGame { number: number | null, team_a: StatTeam, team_b: StatTeam, score_a: number | null, score_b: number | null }
interface StatPerson { first_name?: string | null, last_name?: string | null }
/** A row of a timeline statistic: its subject (team, game, slice of play, referee) and its columns. */
export type StatRow = Record<string, unknown> & StatPerson & { team?: StatTeam, game?: StatGame, referee?: StatPerson, referees?: StatPerson[], from?: number, to?: number | null }
export type StatSubjectKind = 'slice' | 'referee' | 'pair' | 'game' | 'team'

const SECONDS_PER_MINUTE = 60
const EMPTY_CELL = '—'

/** What the rows of a statistic are about, for the header of their first column (§ 13.10). */
export function statSubjectKind(rows: StatRow[]): StatSubjectKind {
  const row = rows[0] ?? {}
  if ('from' in row) return 'slice'
  if (row.referee) return 'referee'
  if (row.referees) return 'pair'
  return row.game ? 'game' : 'team'
}

const gameText = (game: StatGame) => `n° ${game.number ?? '?'} · ${game.team_a.label} ${game.score_a ?? ''}-${game.score_b ?? ''} ${game.team_b.label}`
const personText = (person: StatPerson) => [person.last_name, person.first_name].filter(Boolean).join(' ') || EMPTY_CELL

/** The subject of a row (§ 13.10, MED-106): the team concerned first, the game under it; « 0–2′ » for a slice of play. */
export function statSubject(row: StatRow): { main: string, detail: string | null } {
  if (row.from !== undefined) {
    const from = row.from / SECONDS_PER_MINUTE
    return { main: row.to === null || row.to === undefined ? `${from}′ +` : `${from}–${row.to / SECONDS_PER_MINUTE}′`, detail: null }
  }
  if (row.referee) return { main: personText(row.referee), detail: null }
  if (row.referees) return { main: row.referees.map(personText).join(' & '), detail: null }
  if (row.game) return row.team ? { main: row.team.label, detail: gameText(row.game) } : { main: gameText(row.game), detail: null }
  return { main: row.team?.label ?? personText(row), detail: null }
}

/** Sections of the « Stats » tab, in display order (§ 13.18, MED-122). */
export const STAT_SECTIONS = ['players', 'teams', 'games', 'referees', 'other'] as const
export type StatSection = typeof STAT_SECTIONS[number]
const SECTION_OF: Record<string, StatSection> = {
  scorers: 'players', medals_players: 'players',
  medals_teams: 'teams', medals_collection: 'teams', opener_wins: 'teams', powerplay_rate: 'teams', penalty_kill_rate: 'teams', comebacks: 'teams', discipline: 'teams',
  goal_timing: 'games', first_goal_time: 'games', overtimes: 'games', highlights: 'games',
  medals_referees: 'referees',
}
const REFEREE_PREFIX = 'referee_'

/** The statistics grouped by section, in the order of the sections then of the list; no empty section. */
export function statSections(kinds: string[]): { section: StatSection, kinds: string[] }[] {
  const sectionOf = (kind: string): StatSection => SECTION_OF[kind] ?? (kind.startsWith(REFEREE_PREFIX) ? 'referees' : 'other')
  return STAT_SECTIONS
    .map(section => ({ section, kinds: kinds.filter(kind => sectionOf(kind) === section) }))
    .filter(group => group.kinds.length > 0)
}

export interface GoalTimingBar { label: string, goals: number, percent: number }
/** A period of the goal timing chart (§ 13.15): M1, M2 or P (overtime). */
export interface GoalTimingGroup { period: string, bars: GoalTimingBar[] }

/** Bars of « Minutes des buts » grouped by period, in the order of the rows; height in % of the highest (MED-115). */
export function goalTimingGroups(rows: StatRow[]): GoalTimingGroup[] {
  const most = Math.max(0, ...rows.map(row => Number(row.goals ?? 0)))
  const groups: GoalTimingGroup[] = []
  for (const row of rows) {
    const period = String(row.period ?? '')
    if (groups.at(-1)?.period !== period) groups.push({ period, bars: [] })
    const goals = Number(row.goals ?? 0)
    groups.at(-1)!.bars.push({ label: statSubject(row).main, goals, percent: most === 0 ? 0 : Math.round(100 * goals / most) })
  }
  return groups
}

/** « 1re mi-temps », « Prolongation », « Prolongation 2 » (§ 13.16): `t` is the translator of the page. */
export function periodLabel(period: string, t: (key: string, params?: Record<string, unknown>) => string): string {
  const overtime = /^P(\d+)$/.exec(period)
  return overtime ? t('medals.periodN', { n: Number(overtime[1]) }) : t(`medals.period.${period}`)
}

/**
 * Rows of a chart from a histogram of slices of play (Moment des cartons, § 13.16): halves of `periodSeconds`, the
 * last slice gathering overtime.
 */
export function histogramRows(slices: number[], sliceSeconds: number, periodSeconds: number): StatRow[] {
  return slices.map((count, i) => {
    const from = i * sliceSeconds
    const isLast = i === slices.length - 1
    return { period: isLast ? 'P' : from < periodSeconds ? 'M1' : 'M2', from, to: isLast ? null : from + sliceSeconds, goals: count }
  })
}

/** « 1:53 » for a duration, « 80 % » for a share, « — » for nothing (§ 13.10). */
export function formatStatCell(value: unknown, type: string): string {
  if (value === null || value === undefined) return EMPTY_CELL
  if (type === 'seconds') {
    const seconds = Number(value)
    return `${Math.floor(seconds / SECONDS_PER_MINUTE)}:${String(seconds % SECONDS_PER_MINUTE).padStart(2, '0')}`
  }
  return type === 'percent' ? `${value} %` : String(value)
}

/** Stars of the most common medals (§ 13.21): hidden by default in the medal tallies. */
const COMMON_STARS = 1
const isShown = (item: MedalItem | undefined, showCommon: boolean): item is MedalItem => item !== undefined && (showCommon || item.stars !== COMMON_STARS)
/** More stars first, without stars last; the catalogue order otherwise (stable sort). */
const byRarity = (a: MedalItem, b: MedalItem) => (b.stars ?? 0) - (a.stars ?? 0)

export interface TallyColumn { code: string, item: MedalItem, separated: boolean }

/**
 * Columns of « Médailles des équipes » (§ 13.21, MED-127, MED-128): the medals some row has, the common ones (★) only
 * when asked; by family in the order of `codes` (catalogue), the rarest first in a family, `separated` on the first
 * column of each family but the first.
 */
export function tallyColumns(codes: string[], rows: { medals?: Record<string, number> }[], byCode: Map<string, MedalItem>, showCommon: boolean): TallyColumn[] {
  const items = codes
    .filter(code => rows.some(row => (row.medals?.[code] ?? 0) > 0))
    .map(code => byCode.get(code))
    .filter(item => isShown(item, showCommon))
  return byFamily(items).flatMap(group => [...group.items].sort(byRarity)
    .map((item, index) => ({ code: item.code, item, separated: index === 0 && item.family !== items[0]!.family })))
}

/** The medals of a person or team, the rarest first, the common ones (★) only when asked (MED-129). */
export function rarestMedals(medals: Record<string, number>, byCode: Map<string, MedalItem>, showCommon: boolean): [string, number][] {
  return Object.entries(medals)
    .filter(([code]) => isShown(byCode.get(code), showCommon))
    .sort(([a], [b]) => byRarity(byCode.get(a)!, byCode.get(b)!))
}

/** How many common medals (★) a person has that are left out (« + N ★ », MED-129). */
export function hiddenCommonCount(medals: Record<string, number>, byCode: Map<string, MedalItem>, showCommon: boolean): number {
  if (showCommon) return 0
  return Object.entries(medals).reduce((sum, [code, count]) => sum + (byCode.get(code)?.stars === COMMON_STARS ? count : 0), 0)
}
