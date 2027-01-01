// @vitest-environment nuxt
import { beforeEach, describe, expect, it } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import type { MatchStatus, Period, ScoringMatch } from '~/types/scoring'

/** Côtés affichés par la console (PAGE_SCORING.md §0.18, D18). */
describe('scoringStore.currentSides', () => {
  beforeEach(() => setActivePinia(createPinia()))

  const storeFor = (statut: MatchStatus, periode: Period) => {
    const store = useScoringStore()
    store.match = { statut, periode } as ScoringMatch
    store.sides = { start: 'A_LEFT', overrides: [] }
    return store
  }

  it('suit la période d’un match en cours (SIDE-03)', () => {
    expect(storeFor('ON', 'M2').currentSides).toBe('A_RIGHT')
  })

  it('remet A à gauche sur un match terminé (SIDE-25)', () => {
    expect(storeFor('END', 'M2').currentSides).toBe('A_LEFT')
  })

  it('garde A à gauche tant qu’aucun match n’est chargé', () => {
    expect(useScoringStore().currentSides).toBe('A_LEFT')
  })
})
