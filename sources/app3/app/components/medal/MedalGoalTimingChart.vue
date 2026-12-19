<script setup lang="ts">
import { goalTimingGroups, periodLabel, type StatRow } from '~/utils/medals'

/**
 * « Minutes des buts » (and « Moment des cartons », § 13.16) as a bar chart (FEATURE_MATCH_MEDALS.md § 13.15, MED-115): one bar per slice of play, grouped
 * by period (1st half, 2nd half, overtime). Decorative for screen readers: the table that follows gives the figures.
 */
const props = defineProps<{ rows: StatRow[] }>()
const groups = computed(() => goalTimingGroups(props.rows))
const { t } = useI18n()
</script>

<template>
  <figure class="overflow-x-auto" aria-hidden="true" data-testid="goal-timing-chart">
    <div class="flex min-w-fit items-stretch gap-4">
      <div
        v-for="(group, index) in groups"
        :key="group.period"
        class="flex flex-col"
        :class="{ 'border-l border-line pl-4': index > 0 }"
        :style="{ flexGrow: group.bars.length }"
        data-testid="goal-timing-period"
      >
        <div class="flex h-44 items-end gap-1.5">
          <div v-for="bar in group.bars" :key="bar.label" class="flex h-full min-w-9 flex-1 flex-col justify-end" data-testid="goal-timing-bar">
            <span class="text-center text-xs font-semibold tabular-nums">{{ bar.goals }}</span>
            <span
              class="block rounded-t"
              :class="group.period.startsWith('P') ? 'bg-kpi-gold-500' : 'bg-kpi-blue-700'"
              :style="{ height: `${bar.percent}%`, minHeight: bar.goals > 0 ? '2px' : '0' }"
            />
          </div>
        </div>
        <div class="flex gap-1.5 border-t border-line pt-1">
          <span v-for="bar in group.bars" :key="bar.label" class="min-w-9 flex-1 text-center text-[11px] whitespace-nowrap text-muted tabular-nums">{{ bar.label }}</span>
        </div>
        <figcaption class="mt-1 text-center text-xs font-semibold">{{ periodLabel(group.period, t) }}</figcaption>
      </div>
    </div>
  </figure>
</template>
