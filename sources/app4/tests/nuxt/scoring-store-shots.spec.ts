// PAGE_SCORING.md §0.19 T6 — correcting a shot or save entered without team (SHOT-18).
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { useScoringStore } from '../../stores/scoringStore'
import type { ScoringMatch, ScoringShot } from '../../types/scoring'

const shot = (overrides: Partial<ScoringShot> = {}): ScoringShot => ({
  uid: 's1', kind: 'SHOT', team: '', period: 'M2', tpsJeu: '09:46', player: null, number: null, ...overrides,
})
const apiMock = (put = vi.fn().mockResolvedValue({})) => ({ put }) as unknown as ReturnType<typeof useApi>

const storeWith = (shots: ScoringShot[]) => {
  const store = useScoringStore()
  store.match = { id: 5001 } as ScoringMatch
  store.shots = shots
  return store
}

beforeEach(() => setActivePinia(createPinia()))

describe('scoringStore.setShotTeam (SHOT-18)', () => {
  it('gives the team to the line and saves it', async () => {
    const put = vi.fn().mockResolvedValue({})
    const store = storeWith([shot(), shot({ uid: 's2', team: 'A' })])
    await store.setShotTeam('s1', 'B', apiMock(put))
    expect(store.shots[0]!.team).toBe('B')
    expect(put).toHaveBeenCalledWith('/admin/scoring/shots/5001', expect.objectContaining({ action: 'update', uid: 's1', team: 'B' }))
  })

  it('switches the team with the player of the same number, or without player (SHOT-21)', async () => {
    const store = storeWith([shot({ team: 'A', player: '105', number: 5 }), shot({ uid: 's2', team: 'A', player: '109', number: 9 })])
    await store.setShotTeam('s1', 'B', apiMock(), { matric: 205, numero: 5 })
    await store.setShotTeam('s2', 'B', apiMock(), null)
    expect(store.shots[0]).toMatchObject({ team: 'B', player: '205', number: 5 })
    expect(store.shots[1]).toMatchObject({ team: 'B', player: null, number: null })
  })

  it('puts the line back when the save fails', async () => {
    const store = storeWith([shot()])
    await expect(store.setShotTeam('s1', 'A', apiMock(vi.fn().mockRejectedValue(new Error('500'))))).rejects.toThrow()
    expect(store.shots[0]!.team).toBe('')
  })

  it('ignores an unknown line', async () => {
    const put = vi.fn()
    const store = storeWith([shot()])
    await store.setShotTeam('nope', 'A', apiMock(put))
    expect(put).not.toHaveBeenCalled()
  })
})

describe('scoringStore.setShotPlayer (SHOT-19)', () => {
  it('changes the player and the number', async () => {
    const put = vi.fn().mockResolvedValue({})
    const store = storeWith([shot({ team: 'A', player: '108', number: 8 })])
    await store.setShotPlayer('s1', { matric: 101, numero: 1 }, apiMock(put))
    expect(store.shots[0]).toMatchObject({ player: '101', number: 1 })
    expect(put).toHaveBeenCalledWith('/admin/scoring/shots/5001', expect.objectContaining({ action: 'update', player: '101', number: 1 }))
  })

  it('removes the player', async () => {
    const store = storeWith([shot({ team: 'A', player: '108', number: 8 })])
    await store.setShotPlayer('s1', null, apiMock())
    expect(store.shots[0]).toMatchObject({ player: null, number: null })
  })
})
