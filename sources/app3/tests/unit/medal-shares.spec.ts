import { describe, expect, it } from 'vitest'
import { shortLinkLocation } from '../../server/utils/medal-short-links'
import {
  attributionHolder,
  homeWeekendMedals,
  latestGroups,
  latestQuery,
  periodTitle,
  sharedTitle,
  wantsRareOnly,
  type MedalAttribution,
} from '../../app/utils/medal-shares'
import { api2Fixture } from '../fixtures/api2'

// FEATURE_MEDAL_SHARING.md § 7 to § 9, on the real api2 responses of season 2998 (game 9461 of 1 May 2998).
const latest = api2Fixture('/medals/latest?season=2998').body as { items: MedalAttribution[] }
const player = latest.items.find(item => item.share_token === 's68Srkwk')!
const team = latest.items.find(item => item.holder.scope === 'team')!
const referee = latest.items.find(item => item.holder.scope === 'referee')!

/** The same attribution in another game, competition, period and rarity. */
function variant(item: MedalAttribution, changes: { token: string, date?: string, competition?: string, stars?: number | null, code?: string, kind?: 'weekend' | 'week', start?: string, end?: string }): MedalAttribution {
  return {
    ...item,
    share_token: changes.token,
    medal: { ...item.medal, stars: changes.stars ?? item.medal.stars, code: changes.code ?? item.medal.code },
    game: { ...item.game, date: changes.date ?? item.game.date },
    competition: { ...item.competition, code: changes.competition ?? item.competition.code, label: changes.competition ?? item.competition.label },
    period: { kind: changes.kind ?? 'weekend', start: changes.start ?? item.period!.start, end: changes.end ?? item.period!.end },
  }
}

describe('short address /m/{token} (§ 8, SHARE-09)', () => {
  it('SHARE-09: the address of the QR code is marked qr / carte with the origin of the card', () => {
    expect(shortLinkLocation('s68Srkwk', { q: 'app2' }, 'powerplay'))
      .toBe('/medals/share/s68Srkwk?mtm_campaign=medailles&mtm_medium=qr&mtm_source=carte&mtm_content=powerplay&mtm_keyword=app2')
  })

  it('SHARE-09: the written address, typed by hand, is marked carte / adresse', () => {
    expect(shortLinkLocation('s68Srkwk', {}, 'powerplay'))
      .toBe('/medals/share/s68Srkwk?mtm_campaign=medailles&mtm_medium=carte&mtm_source=adresse&mtm_content=powerplay')
  })

  it('an unknown origin is ignored, an English card leads to the English page', () => {
    expect(shortLinkLocation('s68Srkwk', { q: '<script>', lang: 'en' }, 'powerplay'))
      .toBe('/en/medals/share/s68Srkwk?mtm_campaign=medailles&mtm_medium=qr&mtm_source=carte&mtm_content=powerplay')
  })

  it('a withdrawn attribution has no medal code to mark', () => {
    expect(shortLinkLocation('s68Srkwk', { q: 'dernieres' }, null))
      .toBe('/medals/share/s68Srkwk?mtm_campaign=medailles&mtm_medium=qr&mtm_source=carte&mtm_keyword=dernieres')
  })
})

describe('share page (§ 7)', () => {
  it('SHARE-13: og:title names the medal and the displayed name; a team medal its team', () => {
    expect(sharedTitle(player, 'fr')).toBe('Supériorité — Ana M.')
    expect(sharedTitle(player, 'en')).toBe('Powerplay — Ana M.')
    expect(sharedTitle(team, 'fr')).toBe(`${team.medal.name_fr} — ${team.holder.team.name}`)
  })

  it('the holder: number and displayed name with the team, the team alone, the referee alone', () => {
    expect(attributionHolder(player)).toEqual({ number: 1, name: 'Ana M.', team: 'Medal Oscar' })
    expect(attributionHolder(team)).toEqual({ number: null, name: team.holder.team.name, team: null })
    expect(attributionHolder(referee)).toEqual({ number: null, name: referee.holder.display_name, team: null })
  })
})

describe('latest medals (§ 9)', () => {
  it('the request carries only the filters chosen, in a stable order', () => {
    expect(latestQuery({})).toBe('/medals/latest')
    expect(latestQuery({ season: '2998', scope: 'referee' })).toBe('/medals/latest?season=2998&scope=referee')
    expect(latestQuery({ season: '2998', rare: true, before: '2998-04-30' })).toBe('/medals/latest?season=2998&min_stars=3&before=2998-04-30')
    expect(latestQuery({ minStars: 4, limit: 1 })).toBe('/medals/latest?min_stars=4&limit=1')
  })

  it('LATEST-01: by period, the latest first, then by competition, the rarest first then the catalogue order', () => {
    const items = [
      variant(player, { token: 'late0001', start: '2998-05-08', end: '2998-05-09', date: '2998-05-09', competition: 'N1H', stars: 1 }),
      variant(player, { token: 'late0002', start: '2998-05-08', end: '2998-05-09', date: '2998-05-09', competition: 'N1H', stars: 4, code: 'hat_trick' }),
      variant(player, { token: 'late0003', start: '2998-05-08', end: '2998-05-09', date: '2998-05-08', competition: 'N1D', stars: 2 }),
      variant(player, { token: 'late0004', start: '2998-05-08', end: '2998-05-09', date: '2998-05-08', competition: 'N1H', stars: null, code: 'opener' }),
      variant(player, { token: 'late0005', start: '2998-05-08', end: '2998-05-09', date: '2998-05-08', competition: 'N1H', stars: null, code: 'clean_sheet' }),
      variant(player, { token: 'old00001', start: '2998-05-01', end: '2998-05-02', date: '2998-05-01', competition: 'N1H', stars: 5 }),
    ]

    const groups = latestGroups(items, ['clean_sheet', 'opener', 'hat_trick', 'powerplay'])

    expect(groups.map(group => group.period.start)).toEqual(['2998-05-08', '2998-05-01'])
    expect(groups[0]!.competitions.map(competition => competition.competition.code)).toEqual(['N1H', 'N1D'])
    expect(groups[0]!.competitions[0]!.items.map(item => item.share_token)).toEqual(['late0002', 'late0001', 'late0005', 'late0004'])
  })

  it('a weekend and a week have their own title', () => {
    expect(periodTitle({ kind: 'weekend', start: '2027-03-13', end: '2027-03-14' }, 'fr-FR')).toEqual({ key: 'medals.latest.weekend', dates: '13–14 mars 2027' })
    expect(periodTitle({ kind: 'weekend', start: '2027-03-13', end: '2027-03-14' }, 'en-GB')).toEqual({ key: 'medals.latest.weekend', dates: '13\u2009–\u200914 March 2027' })
    expect(periodTitle({ kind: 'week', start: '2027-03-15', end: '2027-03-19' }, 'fr-FR').key).toBe('medals.latest.week')
  })

  it('LATEST-04: more than 50 medals in a period and no choice of the visitor: rare medals only', () => {
    const many = Array.from({ length: 51 }, (_, index) => variant(player, { token: `many${String(index).padStart(4, '0')}` }))
    expect(wantsRareOnly(undefined, many)).toBe(true)
    expect(wantsRareOnly(undefined, many.slice(1))).toBe(false)
    expect(wantsRareOnly('0', many)).toBe(false)
    expect(wantsRareOnly('1', [])).toBe(true)
  })
})

describe('home block « Médailles du week-end » (§ 9.2, LATEST-07)', () => {
  const weekend = (stars: number, token: string) => variant(player, { token, stars, start: '2027-03-13', end: '2027-03-14' })

  it('LATEST-07: at most 6 medals of ★★★★ and more, the rarest first', () => {
    const items = [weekend(4, 'a0000001'), weekend(5, 'a0000002'), weekend(4, 'a0000003'), weekend(4, 'a0000004'), weekend(4, 'a0000005'), weekend(5, 'a0000006'), weekend(4, 'a0000007'), weekend(3, 'a0000008')]

    const shown = homeWeekendMedals(items, '2027-03-16')

    expect(shown.map(item => item.share_token)).toEqual(['a0000002', 'a0000006', 'a0000001', 'a0000003', 'a0000004', 'a0000005'])
  })

  it('LATEST-07: nothing awarded over the last 14 days hides the block', () => {
    expect(homeWeekendMedals([weekend(5, 'a0000001')], '2027-03-28')).toHaveLength(1)
    expect(homeWeekendMedals([weekend(5, 'a0000001')], '2027-03-29')).toEqual([])
  })
})
