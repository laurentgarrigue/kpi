// PAGE_SCORING.md §0.9 — shared event marker: goal = the canoe polo ball of app2, card = plain rectangle of its colour.
import { describe, expect, it } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import EventIcon from '../../components/scoring/EventIcon.vue'
import { GOAL_ICON_PATH } from '../../utils/goalIcon'

describe('ScoringEventIcon (§0.9)', () => {
  it('draws a goal as the canoe polo ball of app2, in the colour of the surrounding text', async () => {
    const wrapper = await mountSuspended(EventIcon, { props: { code: 'B' } })
    expect(wrapper.element.tagName.toLowerCase()).toBe('svg')
    expect(wrapper.attributes('viewBox')).toBe('0 0 24 24')
    const path = wrapper.find('path')
    expect(path.attributes('d')).toBe(GOAL_ICON_PATH)
    expect(path.attributes('fill')).toBe('currentColor')
  })

  it.each([
    ['V', 'bg-green-500'],
    ['J', 'bg-yellow-400'],
    ['R', 'bg-red-500'],
    ['D', 'bg-black'],
  ] as const)('draws the %s card in its colour (%s)', async (code, colourClass) => {
    const wrapper = await mountSuspended(EventIcon, { props: { code } })
    expect(wrapper.classes()).toContain(colourClass)
    expect(wrapper.classes()).not.toContain('rounded-full')
  })

  it.each(['B', 'J'] as const)('is decorative: %s is hidden from assistive technologies', async (code) => {
    const wrapper = await mountSuspended(EventIcon, { props: { code } })
    expect(wrapper.attributes('aria-hidden')).toBe('true')
  })

  it('keeps the black card visible on the dark theme with a white outline', async () => {
    const wrapper = await mountSuspended(EventIcon, { props: { code: 'D' } })
    expect(wrapper.classes()).toContain('ring-white')
  })
})
