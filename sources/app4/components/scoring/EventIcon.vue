<script setup lang="ts">
import type { ScoringEventCode } from '~/types/scoring'
import { GOAL_ICON_PATH } from '~/utils/goalIcon'

/**
 * Event marker shared by the fact buttons, the penalties and the timeline: a goal is the canoe
 * polo ball (same pictogram as the app2 game sheet, GameEventIcon), drawn in the colour of the
 * surrounding text so it follows the button state and the theme; a card is a plain
 * rectangle of its colour. D = black ejection card (2027 rules, spec §0.9): white outline so
 * it stays visible on the dark theme.
 */
defineProps<{ code: ScoringEventCode }>()

const CARD_CLASS: Record<Exclude<ScoringEventCode, 'B'>, string> = {
  V: 'bg-green-500',
  J: 'bg-yellow-400',
  R: 'bg-red-500',
  D: 'bg-black ring-1 ring-white'
}
</script>

<template>
  <svg
    v-if="code === 'B'"
    class="size-5 shrink-0"
    viewBox="0 0 24 24"
    aria-hidden="true"
  >
    <path :d="GOAL_ICON_PATH" fill-rule="evenodd" fill="currentColor" />
  </svg>
  <span
    v-else
    class="inline-block h-4 w-3 shrink-0 rounded-[2px]"
    :class="CARD_CLASS[code]"
    aria-hidden="true"
  />
</template>
