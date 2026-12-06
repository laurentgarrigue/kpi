import { describe, expect, it } from 'vitest'
import { fixtureKey, fixturePath, fixturePlace, fixtureTitle, hasLiveView, homeAgenda, liveUrl, relativeWhen, type CompetitionFixture, type EventFixture, type GroupFixture } from '../../app/utils/fixtures'

const group: GroupFixture = {
  kind: 'group', season: '2026', code: 'N1H', libelle: 'Nationale 1 Hommes', libelle_en: 'National 1 Men',
  place: 'Saint-Omer', department: '62', logo: null, start: '2026-10-17', end: '2026-10-18',
}
const event: EventFixture = { kind: 'event', id: 77, libelle: 'Tournoi', place: 'Rivecity', logo: null, start: '2026-10-17', end: '2026-10-18', live: true }
const meeting: CompetitionFixture = {
  kind: 'competition', season: '2027', code: 'FORM', group: 'F', libelle: 'Formation arbitres', misc: true, place: 'Lille',
  department: '59', logo: null, start: '2027-01-16', end: '2027-01-17',
}
const championshipDay: CompetitionFixture = { ...meeting, code: 'N1H', group: 'N1', libelle: 'Journée 3 N1H', misc: false }

describe('fixtures (PAGE_HOME.md § 2)', () => {
  it('HOME-04 / HOME-09: an event leads to its event page, a group to its group page', () => {
    expect(fixturePath(event)).toBe('/events/77')
    expect(fixturePath(group)).toBe('/groups/2026/N1H')
  })

  it('HOME-09: a group is titled in the page language, falling back to its French label', () => {
    expect(fixtureTitle(group, 'fr')).toBe('Nationale 1 Hommes')
    expect(fixtureTitle(group, 'en')).toBe('National 1 Men')
    expect(fixtureTitle({ ...group, libelle_en: null }, 'en')).toBe('Nationale 1 Hommes')
    expect(fixtureTitle(event, 'en')).toBe('Tournoi')
  })

  it('HOME-09: a group place carries its department when known', () => {
    expect(fixturePlace(group)).toBe('Saint-Omer (62)')
    expect(fixturePlace({ ...group, department: null })).toBe('Saint-Omer')
    expect(fixturePlace(event)).toBe('Rivecity')
  })

  it('HOME-09b: a « Divers » competition is titled by itself, placed with its department, and leads to its Infos page', () => {
    expect(fixturePath(meeting)).toBe('/competitions/2027/FORM/info')
    expect(fixtureTitle(meeting, 'en')).toBe('Formation arbitres')
    expect(fixturePlace(meeting)).toBe('Lille (59)')
  })

  it('HOME-09: a CHPT gameday is titled by its name and leads to the games of its competition', () => {
    expect(fixturePath(championshipDay)).toBe('/competitions/2027/N1H')
    expect(fixtureTitle(championshipDay, 'en')).toBe('Journée 3 N1H')
  })

  it('HOME-09 / HOME-09b: events, groups and CHPT gamedays are followed live in app2, not « Divers » ones', () => {
    expect(hasLiveView(event)).toBe(true)
    expect(hasLiveView({ ...event, live: false }), 'AFF-12: event not open in the app').toBe(false)
    expect(hasLiveView(group)).toBe(true)
    expect(hasLiveView(championshipDay)).toBe(true)
    expect(hasLiveView(meeting)).toBe(false)
    expect(liveUrl(championshipDay, 'https://app.test')).toBe('https://app.test/group/2027/N1')
  })

  it('keys tell events, group days and competition days apart', () => {
    expect(fixtureKey(event)).toBe('event-77')
    expect(fixtureKey(group)).toBe('group-2026-N1H-2026-10-17-Saint-Omer')
    expect(fixtureKey(meeting)).toBe('competition-2027-FORM-2027-01-16-Lille')
  })
})

describe('next fixture of the home page (PAGE_HOME.md § 2 bis)', () => {
  // Thursday 22 October 2026.
  const today = '2026-10-22'

  it('HOME-11: ongoing, tomorrow, this weekend (within 6 days, starting on Saturday or Sunday), or in n days', () => {
    expect(relativeWhen('2026-10-21', '2026-10-23', today)).toEqual({ kind: 'now' })
    expect(relativeWhen('2026-10-23', '2026-10-24', today)).toEqual({ kind: 'tomorrow' })
    expect(relativeWhen('2026-10-24', '2026-10-25', today)).toEqual({ kind: 'weekend' })
    expect(relativeWhen('2026-10-27', '2026-10-27', today)).toEqual({ kind: 'days', days: 5 })
    expect(relativeWhen('2026-10-31', '2026-11-01', today)).toEqual({ kind: 'days', days: 9 })
  })

  it('HOME-12: the next fixture leads; groups on its very dates are its programme, not repeated after', () => {
    const next = { ...event, start: '2026-10-24', end: '2026-10-25' }
    const sameDates = { ...group, start: '2026-10-24', end: '2026-10-25' }
    const later = { ...group, code: 'N2H', start: '2026-11-07', end: '2026-11-08' }
    const agenda = homeAgenda([next, sameDates, later])
    expect(agenda.next).toBe(next)
    expect(agenda.programme).toEqual([sameDates])
    expect(agenda.after).toEqual([later])
    expect(homeAgenda([sameDates, later])).toEqual({ next: sameDates, programme: [], after: [later] })
    const meetingSameDates = { ...meeting, start: '2026-10-24', end: '2026-10-25' }
    expect(homeAgenda([next, sameDates, meetingSameDates, later]).programme).toEqual([sameDates, meetingSameDates])
    expect(homeAgenda([])).toEqual({ next: null, programme: [], after: [] })
  })

  it('HOME-11: live link of an event or a group in app2', () => {
    expect(liveUrl(event, 'https://app.test')).toBe('https://app.test/event/77')
    expect(liveUrl(group, 'https://app.test')).toBe('https://app.test/group/2026/N1H')
  })
})
