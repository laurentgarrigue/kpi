import { describe, expect, it } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import PitchView from '~/components/games/PitchView.vue'
import type { Game } from '~/types/games'

const game = (id: number, lieu: string, codeTypeclt: string): Game => ({
  id, lieu, codeTypeclt, dateMatch: '2026-03-07', heureMatch: '12:00', terrain: '1',
  codeCompetition: 'N2H', equipeA: `A${id}`, equipeB: `B${id}`, validation: 'N', statut: 'ATT',
} as Game)

const mount = (games: Game[]) => mountSuspended(PitchView, {
  props: { games, conflictIds: new Set<number>(), minInterval: 30, showReferees: false, showShotclock: false },
})

describe('pitch view', () => {
  it('GAM-PIT-07: championship games get one grid per venue, titled with it', async () => {
    const wrapper = await mount([game(1, 'Sucé-sur-Erdre', 'CHPT'), game(2, 'Avion', 'CHPT')])
    const titles = wrapper.findAll('h2').map(h => h.text())
    expect(titles).toHaveLength(2)
    expect(titles[0]).toContain('Avion')
    expect(titles[1]).toContain('Sucé-sur-Erdre')
    expect(wrapper.findAll('[data-problem]')).toHaveLength(0)
  })

  it('GAM-PIT-04: a cell shared by two venues is not a problem slot', async () => {
    const wrapper = await mount([game(1, 'Sucé-sur-Erdre', 'CP'), game(2, 'Avion', 'CP')])
    expect(wrapper.findAll('[data-game]')).toHaveLength(2)
    expect(wrapper.findAll('[data-problem]')).toHaveLength(0)
  })

  it('GAM-PIT-04: a cell with two games of one venue is a problem slot', async () => {
    const wrapper = await mount([game(1, 'Avion', 'CP'), game(2, 'Avion', 'CP')])
    expect(wrapper.findAll('[data-problem]')).toHaveLength(1)
  })
})
