import { joinURL, withQuery } from 'ufo'
import { formatEventDates } from './events'
import { medalName, type MedalItem } from './medals'

/**
 * Shared medals and « Dernières médailles » (FEATURE_MEDAL_SHARING.md § 7, § 9): pure display rules of the attributions
 * served by api2 (`/medals/shares/{token}`, `/medals/latest`, common shape of § 11.2). Names are computed by api2:
 * a minor is already « Prénom I. » there (§ 10).
 */

export type AttributionScope = 'player' | 'team' | 'referee'

export interface AttributionTeam {
  id: number
  number: number
  name: string
  logo?: string
}

export interface MedalPeriod {
  kind: 'weekend' | 'week'
  start: string
  end: string
}

export interface MedalAttribution {
  share_token: string
  medal: Pick<MedalItem, 'code' | 'family' | 'name_fr' | 'name_en' | 'icon' | 'icon_svg' | 'stars'> & Partial<Pick<MedalItem, 'explanation_fr' | 'explanation_en' | 'rate'>>
  badge: 'player' | 'player_female' | 'team' | 'referee'
  holder: { scope: AttributionScope, display_name: string | null, number?: number | null, team: AttributionTeam }
  game: { id: number, date: string, time: string | null, phase: string | null, team_a: AttributionTeam, team_b: AttributionTeam, score_a: number | null, score_b: number | null }
  competition: { code: string, season: string, label: string, venue: string | null, event_id: number | null }
  period?: MedalPeriod
}

/** `GET /medals/shares/{token}`: the attribution, or only its token once withdrawn or unpublished (§ 7). */
export type SharedMedal = ({ available: true } & Omit<MedalAttribution, 'share_token'>) | { available: false }

export interface LatestPage {
  season: string | null
  seasons: string[]
  items: MedalAttribution[]
  next: string | null
}

export interface LatestFilters {
  season?: string
  scope?: AttributionScope
  rare?: boolean
  /** Instead of `rare`: another threshold (the home block, § 9.2) */
  minStars?: number
  before?: string
  /** Number of periods of the page (api2 default: 4 weekends) */
  limit?: number
}

export interface CompetitionGroup {
  competition: MedalAttribution['competition']
  items: MedalAttribution[]
}

export interface PeriodGroup {
  period: MedalPeriod
  competitions: CompetitionGroup[]
}

export const LATEST_SCOPES: readonly AttributionScope[] = ['player', 'team', 'referee']
/** « Rares seulement » (§ 9.1) and the home block (§ 9.2) */
export const RARE_STARS = 3
export const HOME_STARS = 4
const HOME_MAX = 6
const HOME_RECENT_DAYS = 14
/** Beyond this number of medals in a period, « Rares seulement » is checked for the load (LATEST-04) */
const CROWDED_PERIOD = 50
const DAY_MS = 86_400_000

/** api2 request of the page, with the filters chosen only (one fixture, one cache entry per choice). */
export function latestQuery(filters: LatestFilters): string {
  return withQuery('/medals/latest', {
    season: filters.season,
    scope: filters.scope,
    min_stars: filters.minStars ?? (filters.rare ? RARE_STARS : undefined),
    before: filters.before,
    limit: filters.limit,
  })
}

/** LATEST-04: the visitor's choice (`rare=1` / `rare=0`), else checked when a period holds more than 50 medals. */
export function wantsRareOnly(choice: unknown, items: readonly MedalAttribution[]): boolean {
  if (choice === '1' || choice === '0') {
    return choice === '1'
  }
  const perPeriod = new Map<string, number>()
  for (const item of items) {
    const key = item.period?.start ?? item.game.date
    perPeriod.set(key, (perPeriod.get(key) ?? 0) + 1)
  }
  return [...perPeriod.values()].some(count => count > CROWDED_PERIOD)
}

/** By period (latest first, as api2 sends them), then by competition, the rarest first then the catalogue order. */
export function latestGroups(items: readonly MedalAttribution[], catalogOrder: readonly string[]): PeriodGroup[] {
  const rank = (code: string) => {
    const index = catalogOrder.indexOf(code)
    return index === -1 ? catalogOrder.length : index
  }
  const periods = new Map<string, PeriodGroup>()
  for (const item of items) {
    const period = item.period ?? { kind: 'week', start: item.game.date, end: item.game.date }
    const group = periods.get(period.start) ?? { period, competitions: [] }
    periods.set(period.start, group)
    const key = `${item.competition.season}/${item.competition.code}`
    let competition = group.competitions.find(entry => `${entry.competition.season}/${entry.competition.code}` === key)
    if (!competition) {
      competition = { competition: item.competition, items: [] }
      group.competitions.push(competition)
    }
    competition.items.push(item)
  }
  const groups = [...periods.values()]
  for (const group of groups) {
    for (const competition of group.competitions) {
      competition.items.sort((a, b) => (b.medal.stars ?? 0) - (a.medal.stars ?? 0) || rank(a.medal.code) - rank(b.medal.code))
    }
  }
  return groups
}

/** i18n key and dates of a period heading: « Week-end des 13–14 mars 2027 », « Semaine du 15–19 mars 2027 ». */
export function periodTitle(period: MedalPeriod, languageTag: string): { key: string, dates: string } {
  return { key: `medals.latest.${period.kind}`, dates: formatEventDates(period.start, period.end, languageTag) }
}

/** LATEST-07: up to 6 medals of ★★★★ and more of the latest period, the rarest first, if it ended 14 days ago or less. */
export function homeWeekendMedals(items: readonly MedalAttribution[], today: string): MedalAttribution[] {
  const rare = items.filter(item => (item.medal.stars ?? 0) >= HOME_STARS)
  const last = rare[0]?.period?.end ?? rare[0]?.game.date
  if (!last || Date.parse(today) - Date.parse(last) > HOME_RECENT_DAYS * DAY_MS) {
    return []
  }
  return rare
    .filter(item => (item.period?.end ?? item.game.date) === last)
    .sort((a, b) => (b.medal.stars ?? 0) - (a.medal.stars ?? 0))
    .slice(0, HOME_MAX)
}

/** Shirt number and displayed name of a player with the team; a team or a referee alone. */
export function attributionHolder(item: Pick<MedalAttribution, 'holder'>): { number: number | null, name: string, team: string | null } {
  if (item.holder.scope === 'team') {
    return { number: null, name: item.holder.team.name, team: null }
  }
  if (item.holder.scope === 'referee') {
    return { number: null, name: item.holder.display_name ?? '', team: null }
  }
  return { number: item.holder.number ?? null, name: item.holder.display_name ?? '', team: item.holder.team.name }
}

/** Image card of an attribution, rendered by api2 (§ 4, § 11.2); `origin` is written in its QR code (§ 8). */
export function cardUrl(api2BaseUrl: string, token: string, format: 'square' | 'story' | 'og', lang: string, origin: 'app2' | 'app3' | 'dernieres'): string {
  return withQuery(joinURL(api2BaseUrl, 'medals/cards', token, `${format}.jpg`), { lang, from: origin })
}

/** Text alternative of the card (§ 6.1): « Supériorité — Ana M., Médailles Test, 1 mai 2998 ». */
export function cardAlt(item: Pick<MedalAttribution, 'holder' | 'medal' | 'competition' | 'game'>, locale: string, languageTag: string): string {
  return `${sharedTitle(item, locale)}, ${item.competition.label}, ${formatEventDates(item.game.date, item.game.date, languageTag)}`
}

/** `og:title` and title of the share page: « Supériorité — Ana M. » (§ 7, SHARE-13). */
export function sharedTitle(item: Pick<MedalAttribution, 'holder' | 'medal'>, locale: string): string {
  return `${medalName(item.medal, locale).main} — ${attributionHolder(item).name}`
}
