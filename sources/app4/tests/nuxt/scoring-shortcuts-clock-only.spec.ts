// PAGE_SCORING.md §0.20 SCO-NUM-02 — while the card reason list is open (`enabled` off, `clockEnabled` on), the
// clock keys answer and the fact keys do not.
import { describe, expect, it, vi } from 'vitest'
import { defineComponent, h, ref } from 'vue'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { useScoringShortcuts } from '../../composables/useScoringShortcuts'
import { track } from './modal-helpers'

const press = (key: string) => window.dispatchEvent(new KeyboardEvent('keydown', { key, cancelable: true }))

describe('useScoringShortcuts — clock keys alone', () => {
  it('runs the clock keys only while just they are enabled, nothing when both are off', async () => {
    const gameClockToggle = vi.fn()
    const factGoal = vi.fn()
    const enabled = ref(false)
    const clockEnabled = ref(true)
    track(await mountSuspended(defineComponent({
      setup() {
        useScoringShortcuts({ gameClockToggle, factGoal }, { enabled, clockEnabled, locale: ref('fr') })
        return () => h('div')
      },
    })))

    press(' ')
    press('b')
    expect(gameClockToggle).toHaveBeenCalledTimes(1)
    expect(factGoal).not.toHaveBeenCalled()

    clockEnabled.value = false
    press(' ')
    expect(gameClockToggle).toHaveBeenCalledTimes(1)
  })
})
