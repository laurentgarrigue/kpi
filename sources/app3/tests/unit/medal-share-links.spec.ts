import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import {
  cardFileName,
  cardUrl,
  medalShareLinks,
  SHARE_FORMAT_VALUE,
  shareText,
  sharePageUrl,
  type ShareableMedal,
} from '../../app/utils/medal-share-links'

// FEATURE_MEDAL_SHARING.md § 3, § 6.2, § 8, § 12: what the Médaille window shares.
const player: ShareableMedal = {
  medal: { code: 'hat_trick_streak', name_fr: 'Triplé consécutif', name_en: 'Natural hat-trick' },
  holder: { scope: 'player', display_name: 'Théo Marchand', team: { name: 'Acigné' } },
  competition: { label: 'Nationale 1 Hommes' },
}
const team: ShareableMedal = { ...player, holder: { scope: 'team', display_name: null, team: { name: 'Acigné' } } }
const referee: ShareableMedal = { ...player, holder: { scope: 'referee', display_name: 'Jean D.', team: { name: 'Acigné' } } }
const site = 'https://www.kayak-polo.info'

describe('share text (§ 6.2)', () => {
  it('SHARE-02: French, double name, holder with his team, hashtags starting with #KPI', () => {
    expect(shareText(player, 'fr')).toBe('🏅 Triplé consécutif · Natural hat-trick pour Théo Marchand (Acigné) en Nationale 1 Hommes ! #KPI #médaillesKPI #kayakpolo')
  })

  it('SHARE-06: English, the English name only, #KPI first', () => {
    expect(shareText(player, 'en')).toBe('🏅 Natural hat-trick for Théo Marchand (Acigné) in Nationale 1 Hommes! #KPI #KPImedals #canoepolo')
  })

  it('a team medal names the team, a referee medal « l\'arbitre »', () => {
    expect(shareText(team, 'fr')).toBe('🏅 Triplé consécutif · Natural hat-trick pour Acigné en Nationale 1 Hommes ! #KPI #médaillesKPI #kayakpolo')
    expect(shareText(referee, 'fr')).toBe('🏅 Triplé consécutif · Natural hat-trick pour l\'arbitre Jean D. en Nationale 1 Hommes ! #KPI #médaillesKPI #kayakpolo')
    expect(shareText(referee, 'en')).toBe('🏅 Natural hat-trick for referee Jean D. in Nationale 1 Hommes! #KPI #KPImedals #canoepolo')
  })

  it('a name identical in both languages is written once', () => {
    const same = { ...team, medal: { code: 'clean_sheet', name_fr: 'Blanchissage', name_en: 'Blanchissage' } }
    expect(shareText(same, 'fr')).toMatch(/^🏅 Blanchissage pour Acigné/)
  })
})

describe('share page address (§ 8)', () => {
  it('SHARE-02: the share page marked with the medium, the source, the medal and where the share starts', () => {
    expect(sharePageUrl(site, 'aB3dE5fG', 'fr', { source: 'natif', code: 'powerplay', origin: 'app2' }))
      .toBe('https://www.kayak-polo.info/medals/share/aB3dE5fG?mtm_campaign=medailles&mtm_medium=partage&mtm_source=natif&mtm_content=powerplay&mtm_keyword=app2')
  })

  it('in English, the English page', () => {
    expect(sharePageUrl(`${site}/`, 'aB3dE5fG', 'en', { source: 'copie', code: 'powerplay', origin: 'dernieres' }))
      .toBe('https://www.kayak-polo.info/en/medals/share/aB3dE5fG?mtm_campaign=medailles&mtm_medium=partage&mtm_source=copie&mtm_content=powerplay&mtm_keyword=dernieres')
  })
})

describe('network links (§ 3, SHARE-03)', () => {
  const links = medalShareLinks(player, site, 'fr', { token: 'aB3dE5fG', origin: 'app3' })
  const page = (source: string) => sharePageUrl(site, 'aB3dE5fG', 'fr', { source: source as never, code: 'hat_trick_streak', origin: 'app3' })

  it('SHARE-03: Facebook, X, LinkedIn, WhatsApp and e-mail, plain addresses', () => {
    expect(links.map(link => link.id)).toEqual(['facebook', 'x', 'linkedin', 'whatsapp', 'email'])
    expect(links.every(link => /^(https:\/\/(www\.facebook\.com|x\.com|www\.linkedin\.com|wa\.me)\/|mailto:)/.test(link.href))).toBe(true)
  })

  it('each link shares the page marked with its own source, with the text where the network takes one', () => {
    const href = (id: string) => new URL(links.find(link => link.id === id)!.href)
    expect(href('facebook').searchParams.get('u')).toBe(page('facebook'))
    expect(href('x').searchParams.get('url')).toBe(page('x'))
    expect(href('x').searchParams.get('text')).toBe(shareText(player, 'fr'))
    expect(href('linkedin').searchParams.get('url')).toBe(page('linkedin'))
    expect(href('whatsapp').searchParams.get('text')).toBe(`${shareText(player, 'fr')} ${page('whatsapp')}`)
    expect(href('email').searchParams.get('body')).toBe(`${shareText(player, 'fr')}\n\n${page('email')}`)
  })
})

describe('measure and file (§ 12)', () => {
  it('SHARE-20: value 1 for the square, 2 for the story', () => {
    expect(SHARE_FORMAT_VALUE).toEqual({ square: 1, story: 2 })
  })

  it('the card of a format, in a language, with where the share starts for its QR code (§ 8)', () => {
    expect(cardUrl('https://www.kayak-polo.info/api2', 'aB3dE5fG', 'story', 'en', 'app2'))
      .toBe('https://www.kayak-polo.info/api2/medals/cards/aB3dE5fG/story.jpg?lang=en&from=app2')
  })

  it('the downloaded file is named after the medal, the token and the format', () => {
    expect(cardFileName('powerplay', 'aB3dE5fG', 'story')).toBe('kpi-medaille-powerplay-aB3dE5fG-story.jpg')
  })
})

describe('app2 copy (§ 5.2)', () => {
  it('app2 shares with the same rules', () => {
    const read = (path: string) => readFileSync(new URL(path, import.meta.url), 'utf8')
    expect(read('../../../app2/utils/medal-share-links.ts')).toBe(read('../../app/utils/medal-share-links.ts'))
  })
})
