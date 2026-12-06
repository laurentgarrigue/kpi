// PAGE_SCORING.md §0.19 T9 — shots and saves are switched on per device, off by default.
import { beforeEach, describe, expect, it } from 'vitest'
import { useShotStatsPreference } from '../../composables/useShotStatsPreference'

const KEY = 'kpi.scoring.shotStats'

beforeEach(() => {
  localStorage.removeItem(KEY)
  useShotStatsPreference().load()
})

describe('useShotStatsPreference (SHOT-17)', () => {
  it('is off on a new device', () => {
    const { enabled, load } = useShotStatsPreference()
    load()
    expect(enabled.value).toBe(false)
  })

  it('remembers the choice on the device', () => {
    useShotStatsPreference().setEnabled(true)
    expect(localStorage.getItem(KEY)).toBe('1')
    const again = useShotStatsPreference()
    again.load()
    expect(again.enabled.value).toBe(true)
  })

  it('shares one state across the console', () => {
    const settings = useShotStatsPreference()
    const page = useShotStatsPreference()
    settings.setEnabled(true)
    expect(page.enabled.value).toBe(true)
  })
})
