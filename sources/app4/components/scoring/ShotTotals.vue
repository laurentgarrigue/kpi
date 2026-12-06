<script setup lang="ts">
import type { ScoringShot } from '~/types/scoring'
import { shotTotals } from '~/utils/scoringShots'

/** Shot and save totals of one team (§0.19 T6), on its pitch side of the shot log. */
const props = defineProps<{
  team: 'A' | 'B'
  shots: ScoringShot[]
  side?: 'left' | 'right'
}>()

const { t } = useI18n()

const totals = computed(() => shotTotals(props.shots)[props.team])
</script>

<template>
  <div
    :data-totals="team"
    :data-side="side"
    :title="t('scoring.shots.unofficial')"
    class="flex items-center gap-1.5 rounded-md bg-header-100 dark:bg-header-800 px-2 py-1 text-sm tabular-nums"
    :class="side === 'right' ? 'flex-row-reverse' : ''"
  >
    <span class="team-letter">{{ team }}</span>
    <span>{{ t('scoring.shots.shots_total', { n: totals.shots }) }} · {{ t('scoring.shots.saves_total', { n: totals.saves }) }}</span>
  </div>
</template>

<style scoped>
.team-letter {
  flex-shrink: 0;
  min-width: 1.25rem;
  padding: 0 0.25rem;
  border: 1.5px solid currentColor;
  border-radius: 0.25rem;
  font-weight: 700;
  text-align: center;
  line-height: 1.1rem;
}
</style>
