import { describe, expect, it } from 'vitest'
import { renumberedGameId } from '../../utils/renumberedGame'

describe('old game id printed on a game sheet (MATCH_ID_RENUMBERING.md MID-8)', () => {
  it('an old id is replaced by the current one', async () => {
    expect(await renumberedGameId(async () => ({ id: 9404 }), 79291869)).toBe(9404)
  })

  it('a current id stays where it is', async () => {
    expect(await renumberedGameId(async id => ({ id }), 9404)).toBeNull()
  })

  it('an unknown id stays where it is (the page then reports it)', async () => {
    expect(await renumberedGameId(async () => ({ id: null }), 1999999999)).toBeNull()
  })

  it('a failing lookup never blocks the page', async () => {
    expect(await renumberedGameId(async () => { throw new Error('network') }, 79291869)).toBeNull()
  })

  it('a malformed id is not looked up', async () => {
    let called = false
    expect(await renumberedGameId(async () => { called = true; return { id: 1 } }, Number.NaN)).toBeNull()
    expect(called).toBe(false)
  })
})
