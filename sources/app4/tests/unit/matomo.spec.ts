// The copy of kpi-layer/app/utils/matomo.ts used by this app (ANA-14): the campaign of the landing URL (ANA-17,
// ANA-18). The full suite lives in kpi-layer/tests/matomo.spec.ts; this one exercises the copy shipped here.
import { describe, expect, it } from 'vitest'
import { analyticsEventOf, createMatomoTracker, type MatomoCommand, withLandingCampaign } from '../../utils/matomo'

const CAMPAIGN = 'mtm_campaign=saison2027&mtm_source=relais&mtm_content=kit-qr'

describe('matomo copy — landing campaign (ANA-17, ANA-18)', () => {
  it('ANA-17: a redirect keeps the campaign on the first page view only', () => {
    let href = `https://www.kayak-polo.info/admin2?${CAMPAIGN}`
    const commands: MatomoCommand[] = []
    const tracker = createMatomoTracker(command => commands.push(command), {
      href: () => href,
      title: () => 'KPI Admin',
      referrer: () => '',
      landing: href,
      defer: send => send(),
    })
    href = 'https://www.kayak-polo.info/admin2/login'
    tracker.pageView()
    href = 'https://www.kayak-polo.info/admin2/competitions'
    tracker.pageView()
    expect(commands.filter(([name]) => name === 'setCustomUrl')).toEqual([
      ['setCustomUrl', `https://www.kayak-polo.info/admin2/login?${CAMPAIGN}`],
      ['setCustomUrl', 'https://www.kayak-polo.info/admin2/competitions'],
    ])
  })

  it('ANA-18: keeps the own campaign of the final URL, and a landing URL without campaign changes nothing', () => {
    expect(withLandingCampaign('https://www.kayak-polo.info/admin2?mtm_campaign=pwa', `https://www.kayak-polo.info/admin2?${CAMPAIGN}`))
      .toBe('https://www.kayak-polo.info/admin2?mtm_campaign=pwa')
    expect(withLandingCampaign('https://www.kayak-polo.info/admin2/login', 'https://www.kayak-polo.info/admin2/'))
      .toBe('https://www.kayak-polo.info/admin2/login')
  })
})

describe('matomo copy — events (ANA-13)', () => {
  const sent = (event: Parameters<ReturnType<typeof createMatomoTracker>['event']>[0]) => {
    const commands: MatomoCommand[] = []
    createMatomoTracker(command => commands.push(command), { href: () => '', title: () => '', referrer: () => '', landing: '', defer: send => send() }).event(event)
    return commands
  }

  it('ANA-13: an event carries its name, and a numeric value after it (FEATURE_MEDAL_SHARING.md § 12)', () => {
    expect(sent({ category: 'Partage', action: 'natif', name: 'powerplay', value: 2 })).toEqual([['trackEvent', 'Partage', 'natif', 'powerplay', 2]])
    expect(sent({ category: 'Langue', action: 'en' })).toEqual([['trackEvent', 'Langue', 'en']])
  })

  it('ANA-13: reads the value of data-analytics-value only with a name, and only when it is a number', () => {
    expect(analyticsEventOf({ analyticsCategory: 'Partage', analyticsAction: 'x', analyticsName: 'powerplay', analyticsValue: '1' }))
      .toEqual({ category: 'Partage', action: 'x', name: 'powerplay', value: 1 })
    expect(analyticsEventOf({ analyticsCategory: 'Partage', analyticsAction: 'x', analyticsName: 'powerplay', analyticsValue: 'carré' }))
      .toEqual({ category: 'Partage', action: 'x', name: 'powerplay' })
    expect(analyticsEventOf({ analyticsCategory: 'Langue', analyticsAction: 'en', analyticsValue: '1' })).toEqual({ category: 'Langue', action: 'en' })
    expect(analyticsEventOf({ analyticsCategory: 'Partage' })).toBeNull()
  })
})
