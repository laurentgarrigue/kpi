// PAGE_SCORING.md §0.19 T6 — the shot and save totals of one team, shown under its roster.
import { describe, expect, it } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import ShotTotals from '../../components/scoring/ShotTotals.vue'
import type { ScoringShot } from '../../types/scoring'
import { t } from './helpers'

const shot = (uid: string, kind: ScoringShot['kind'], team: ScoringShot['team']): ScoringShot => ({
  uid, kind, team, period: 'M1', tpsJeu: '06:42', player: null, number: null,
})
const shots = [shot('1', 'SHOT', 'A'), shot('2', 'SHOT', 'A'), shot('3', 'SHOT', 'A'), shot('4', 'SAVE', 'B'), shot('5', 'SHOT', '')]

describe('ScoringShotTotals (§0.19)', () => {
  it('gives the totals of team A only (SHOT-10)', async () => {
    const wrapper = await mountSuspended(ShotTotals, { props: { team: 'A', shots } })
    expect(wrapper.find('[data-totals="A"]').text()).toContain(t('scoring.shots.shots_total', { n: 3 }))
    expect(wrapper.text()).toContain(t('scoring.shots.saves_total', { n: 0 }))
  })

  it('gives the totals of team B only (SHOT-10)', async () => {
    const wrapper = await mountSuspended(ShotTotals, { props: { team: 'B', shots } })
    expect(wrapper.find('[data-totals="B"]').text()).toContain(t('scoring.shots.saves_total', { n: 1 }))
    expect(wrapper.text()).toContain(t('scoring.shots.shots_total', { n: 0 }))
  })

  it('says the figures are unofficial', async () => {
    const wrapper = await mountSuspended(ShotTotals, { props: { team: 'A', shots } })
    expect(wrapper.attributes('title')).toBe(t('scoring.shots.unofficial'))
  })
})
