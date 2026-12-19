import { joinURL } from 'ufo'
import type { PublicEvent } from './events'

/** Fixture of the home page « Coming up » / « Recently » (PAGE_HOME.md § 2, API_PUBLIC_TRANSVERSE.md § 3.7). */
export interface EventFixture extends PublicEvent {
  kind: 'event'
  /** Open in the app: « Follow live » shown (PUBLIC_DISPLAY_RULES.md AFF-12). */
  live: boolean
}

/** Gamedays outside any event, of one competition group, on the same dates and place. */
export interface GroupFixture {
  kind: 'group'
  season: string
  code: string
  libelle: string
  libelle_en: string | null
  place: string | null
  department: string | null
  logo: string | null
  start: string | null
  end: string | null
}

/**
 * Gamedays outside any event of one competition other than CP (championship, « Divers » meeting…), with the same
 * name, dates and place; `misc` = « Divers » section, a meeting with no game.
 */
export interface CompetitionFixture {
  kind: 'competition'
  season: string
  code: string
  group: string
  /** Gameday name, or the competition title when it has none. */
  libelle: string
  misc: boolean
  place: string | null
  department: string | null
  logo: string | null
  start: string | null
  end: string | null
}

export type Fixture = EventFixture | GroupFixture | CompetitionFixture

/** Fixtures shown under the next event, on its very dates (HOME-12). */
export type ProgrammeFixture = GroupFixture | CompetitionFixture

/** api2 `GET /fixtures/site`: split on api2's « today » (Europe/Paris), sorted, 9 at most each. */
export interface HomeFixtures {
  today: string
  upcoming: Fixture[]
  recent: Fixture[]
}

/** Site page of the fixture: the event page, the group page, the competition games, or the Infos page of a « Divers » meeting. */
export function fixturePath(fixture: Fixture): string {
  switch (fixture.kind) {
    case 'event': return `/events/${fixture.id}`
    case 'group': return `/groups/${fixture.season}/${fixture.code}`
    case 'competition': return `/competitions/${fixture.season}/${fixture.code}${fixture.misc ? '/info' : ''}`
  }
}

/** Event or competition name, or group label in the page language (French label when there is no English one). */
export function fixtureTitle(fixture: Fixture, locale: string): string {
  return fixture.kind === 'group' && locale === 'en' && fixture.libelle_en ? fixture.libelle_en : fixture.libelle
}

/** Place, with the department of a gameday when known (« Saint-Omer (62) »). */
export function fixturePlace(fixture: Fixture): string {
  const place = fixture.place ?? ''
  return fixture.kind !== 'event' && fixture.department ? `${place} (${fixture.department})` : place
}

export function fixtureKey(fixture: Fixture): string {
  return fixture.kind === 'event'
    ? `event-${fixture.id}`
    : `${fixture.kind}-${fixture.season}-${fixture.code}-${fixture.start}-${fixture.place}`
}

/** Followed live in app2: an event open in the app (AFF-12), any group or gameday but a « Divers » meeting (HOME-09b). */
export function hasLiveView(fixture: Fixture): boolean {
  switch (fixture.kind) {
    case 'event': return fixture.live
    case 'group': return true
    case 'competition': return !fixture.misc
  }
}

/** When the next fixture takes place, relative to today (HOME-11). */
export type RelativeWhen = { kind: 'now' | 'tomorrow' | 'weekend' } | { kind: 'days', days: number }

const DAY_MS = 86_400_000
const WEEK_DAYS = 6
const WEEKEND_DAYS = new Set([0, 6])

/** « En ce moment », « Demain », « Ce week-end » (within 6 days, starting on Saturday or Sunday), « Dans n jours ». */
export function relativeWhen(start: string, end: string | null, today: string): RelativeWhen {
  if (start <= today && today <= (end ?? start)) {
    return { kind: 'now' }
  }
  const days = Math.round((Date.parse(start) - Date.parse(today)) / DAY_MS)
  if (days === 1) {
    return { kind: 'tomorrow' }
  }
  return days <= WEEK_DAYS && WEEKEND_DAYS.has(new Date(start).getUTCDay()) ? { kind: 'weekend' } : { kind: 'days', days }
}

/**
 * Upcoming fixtures as the home page shows them (HOME-12): the next one leads; group and competition days held on
 * its very dates are its programme, not repeated in the rest of the agenda.
 */
export function homeAgenda(upcoming: readonly Fixture[]): { next: Fixture | null, programme: ProgrammeFixture[], after: Fixture[] } {
  const [next, ...rest] = upcoming
  if (!next) {
    return { next: null, programme: [], after: [] }
  }
  const programme = next.kind === 'event'
    ? rest.filter((item): item is ProgrammeFixture => item.kind !== 'event' && item.start === next.start && item.end === next.end)
    : []
  return { next, programme, after: rest.filter(item => !programme.includes(item as ProgrammeFixture)) }
}

/** Live view of a fixture in app2: its event, or the group of its competitions. */
export function liveUrl(fixture: Fixture, app2BaseUrl: string): string {
  switch (fixture.kind) {
    case 'event': return joinURL(app2BaseUrl, 'event', String(fixture.id))
    case 'group': return joinURL(app2BaseUrl, 'group', fixture.season, fixture.code)
    case 'competition': return joinURL(app2BaseUrl, 'group', fixture.season, fixture.group)
  }
}
