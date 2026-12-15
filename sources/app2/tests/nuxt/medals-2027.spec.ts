// Season 2027 of the match medals on app2 (FEATURE_MATCH_MEDALS.md § 13): rarity stars and « Esprit sportif » badge.
import { describe, expect, it } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import GameMedals from '../../components/GameMedals.vue'
import MedalPill from '../../components/MedalPill.vue'
import MedalSportSpiritBadge from '../../components/MedalSportSpiritBadge.vue'
import type { MedalItem } from '../../utils/medals'
import { t } from './helpers'

const medal = (overrides: Partial<MedalItem> = {}): MedalItem => ({
  code: 'hat_trick', type: 'medal', scopes: ['T', 'P'], family: 'finition', data_level: 'S',
  name_fr: 'Triplé', name_en: 'Hat-trick', explanation_fr: 'Marque 3 buts.', explanation_en: 'Scores 3 goals.',
  icon: 'hat_trick', icon_svg: '<path/>', ...overrides,
})
const EXPLANATION = 'Compétition Esprit sportif : pas de médaille Large victoire. On y récompense le jeu, pas l’écart.'

describe('rarity stars (MED-97)', () => {
  it('shows the stars of a measured medal and says them in its accessible name', async () => {
    const pill = await mountSuspended(MedalPill, { props: { item: medal({ stars: 3, rate: 4.2 }) } })
    expect(pill.find('[data-testid="medal-stars"]').text()).toBe('★★★')
    expect(pill.attributes('aria-label')).toContain(t('Medals.Stars', { n: 3, rate: '4.2' }))
  })

  it('shows no star without a measure', async () => {
    const pill = await mountSuspended(MedalPill, { props: { item: medal() } })
    expect(pill.find('[data-testid="medal-stars"]').exists()).toBe(false)
    expect(pill.attributes('aria-label')).toBe('Hat-trick. Scores 3 goals.')
  })
})

describe('« Esprit sportif » badge (MED-91)', () => {
  it('a touch shows why some medals are not given', async () => {
    const badge = await mountSuspended(MedalSportSpiritBadge, { props: { explanation: EXPLANATION } })
    expect(badge.text()).toBe(t('Medals.SportSpirit'))
    expect(badge.get('button').attributes('aria-expanded')).toBe('false')
    await badge.get('button').trigger('click')
    expect(badge.get('button').attributes('aria-expanded')).toBe('true')
    expect(badge.text()).toContain(EXPLANATION)
  })

  it('is on the medals of a game of an « Esprit sportif » competition only', async () => {
    const game = (sportSpirit: boolean) => ({ reliable: true, sport_spirit: sportSpirit, labels: [], team: [{ code: 'hat_trick', side: 'A' as const, count: 1 }], player: [], referee: [] })
    const props = { catalog: new Map([['hat_trick', medal()]]), teamALabel: 'Acigné', teamBLabel: 'Agen', sportSpiritExplanation: EXPLANATION }
    const spirit = await mountSuspended(GameMedals, { props: { ...props, game: game(true) } })
    expect(spirit.find('[data-testid="sport-spirit-badge"]').exists()).toBe(true)
    const other = await mountSuspended(GameMedals, { props: { ...props, game: game(false) } })
    expect(other.find('[data-testid="sport-spirit-badge"]').exists()).toBe(false)
  })
})
