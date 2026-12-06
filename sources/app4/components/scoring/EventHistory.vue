<script setup lang="ts">
import type { ScoringEvent } from '~/types/scoring'

/**
 * Event history (spec §7.1). Two presentations of the same data:
 *
 *  - **Symmetric table** (md+ : PC / large tablet) — reproduces the control PDF / FMV3 layout:
 *      Team A events on the LEFT, Team B on the RIGHT, period + time in the CENTER.
 *      Per legacy fm3_C.js: A row = [V][J][R][name][goal] | time | (blank);
 *      B row = (blank) | time | [goal][name][V][J][R]. Sorted period ↓ then time ↑.
 *  - **Vertical list** (mobile) — compact single column.
 *
 * During play only the most recent facts are shown (`recentCount`), the rest one click
 * away: the full timeline pushed the entry zone off a tablet screen (spec §7.1 — history
 * on demand). Post-match, where the timeline IS the work, everything is shown.
 *
 * Columns (D17): « Feuille A | B » keeps A on the left, as on the paper sheet; « Terrain » puts
 * each team on its pitch side, as on the console and the scoreboard — a per-device preference.
 *
 * Order: most recent first by default; the arrow next to « Temps » shows which way time
 * flows (↑ = the latest fact at the top) and flips it — a per-device preference.
 *
 * Props down / events up: emits `edit`/`remove`; the page mutates the store.
 */
const props = defineProps<{
  events: ScoringEvent[]
  editingUid?: string | null
  canScore?: boolean
  /** Show only the N most recent facts until "Tout voir"; 0 = always everything. */
  recentCount?: number
  /** Team names, recalled over their column on wide screens. */
  teamA?: string
  teamB?: string
  /** Team playing on the left of the table, for the « Terrain » layout. */
  leftTeam?: 'A' | 'B'
}>()

const emit = defineEmits<{ edit: [e: ScoringEvent]; remove: [e: ScoringEvent] }>()

const { t } = useI18n()

const fmtTime = (t: string): string => {
  const parts = (t || '').split(':')
  return parts.length >= 3 ? parts.slice(1).join(':') : t
}

// Display direction, remembered on this device (storage may be unavailable: private mode…).
const NEWEST_FIRST_KEY = 'kpi.scoring.timelineNewestFirst'
const newestFirst = ref(true)
onMounted(() => {
  try { newestFirst.value = localStorage.getItem(NEWEST_FIRST_KEY) !== '0' } catch { /* default */ }
})
const toggleDirection = () => {
  newestFirst.value = !newestFirst.value
  try { localStorage.setItem(NEWEST_FIRST_KEY, newestFirst.value ? '1' : '0') } catch { /* not kept */ }
}
const directionIcon = computed(() => (newestFirst.value ? 'i-heroicons-arrow-up' : 'i-heroicons-arrow-down'))
const directionTitle = computed(() => t(newestFirst.value ? 'scoring.history_newest_first' : 'scoring.history_oldest_first'))

// Columns: as on the score sheet (A left) or as on the pitch (D17), remembered on this device.
type Layout = 'sheet' | 'pitch'
const LAYOUT_KEY = 'kpi.scoring.timelineLayout'
const layout = ref<Layout>('sheet')
onMounted(() => {
  try { if (localStorage.getItem(LAYOUT_KEY) === 'pitch') layout.value = 'pitch' } catch { /* default */ }
})
const setLayout = (value: Layout) => {
  layout.value = value
  try { localStorage.setItem(LAYOUT_KEY, value) } catch { /* not kept */ }
}
const leftCol = computed<'A' | 'B'>(() => (layout.value === 'pitch' ? props.leftTeam ?? 'A' : 'A'))
const rightCol = computed<'A' | 'B'>(() => (leftCol.value === 'A' ? 'B' : 'A'))
const teamHead = (team: 'A' | 'B') => (team === 'A' ? props.teamA : props.teamB)
const badgeColor = (team: 'A' | 'B') => (team === 'A' ? 'primary' : 'neutral')
/** Each button announces its column order: « Feuille A | B », « Terrain B | A » (or A | B). */
const layoutLabel = (option: Layout) => (option === 'sheet'
  ? t('scoring.history_layout_sheet')
  : t('scoring.history_layout_pitch', { left: props.leftTeam ?? 'A', right: (props.leftTeam ?? 'A') === 'A' ? 'B' : 'A' }))

const showAll = ref(false)
const limited = computed(() => !!props.recentCount && !showAll.value && props.events.length > props.recentCount)
// utils/scoringTimeline: most recent first by default (the fact time is the time LEFT, the
// clock counts down — legacy order: period ↓, then time ↑); the latest N stay the latest.
const sorted = computed(() => timelineView(props.events, {
  newestFirst: newestFirst.value,
  limit: limited.value ? props.recentCount : 0
}))

// Extract ↔ everything: one row on the side of the older facts — under the list when the
// newest are on top, above it otherwise. « … tout voir (N de plus) » makes the extract read
// as one and invites the click; once expanded, « Les N derniers seulement » sits at the same
// place. The chevron points to where the rows appear (expand) or go (collapse).
const canToggleAll = computed(() => !!props.recentCount && props.events.length > props.recentCount)
const toggleBefore = computed(() => canToggleAll.value && !newestFirst.value)
const toggleAfter = computed(() => canToggleAll.value && newestFirst.value)
const toggleIcon = computed(() => (showAll.value === newestFirst.value ? 'i-heroicons-chevron-up' : 'i-heroicons-chevron-down'))
const toggleLabel = computed(() => (showAll.value
  ? t('scoring.history_recent', { n: props.recentCount })
  : t('scoring.history_more', { count: props.events.length - (props.recentCount ?? 0) })))
const TOGGLE_CLASS = 'w-full inline-flex items-center justify-center gap-1 rounded px-2 py-2 text-header-600 dark:text-header-300 hover:bg-header-50 dark:hover:bg-header-800 '
  + 'hover:text-primary-700 dark:hover:text-primary-300 focus-visible:outline-2 focus-visible:outline-primary-500'

const playerLabel = (e: ScoringEvent): string => {
  if (e.player === '0' || !e.nom) return t('scoring.team') + ' ' + e.team
  return `${e.nom.toUpperCase()} ${e.prenom ?? ''}`.trim()
}

const onRowClick = (e: ScoringEvent) => {
  if (props.canScore) emit('edit', e)
}
</script>

<template>
  <div>
    <!-- Title | layout buttons centred | (mobile) direction -->
    <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-2 mb-2">
      <h3 class="font-semibold">{{ t('scoring.history') }}</h3>
      <div class="flex gap-1" role="group">
        <UButton
          v-for="option in (['sheet', 'pitch'] as Layout[])" :key="option"
          size="xs" color="neutral"
          :variant="layout === option ? 'soft' : 'ghost'"
          :aria-pressed="layout === option ? 'true' : 'false'"
          :title="t(`scoring.history_layout_${option}_title`)"
          @click="setLayout(option)"
        >{{ layoutLabel(option) }}</UButton>
      </div>
      <!-- Mobile has no column header: the direction toggle sits in the title bar -->
      <UButton
        class="md:hidden justify-self-end"
        size="xs" variant="ghost" color="neutral"
        :icon="directionIcon"
        :aria-label="directionTitle" :title="directionTitle"
        @click="toggleDirection"
      >{{ t('scoring.time.short') }}</UButton>
    </div>

    <!-- Symmetric table (PC / large tablet) -->
    <table class="hidden md:table w-full text-sm border-collapse">
      <thead>
        <tr class="text-sm text-header-600 dark:text-header-300 border-b border-header-200 dark:border-header-700">
          <!-- Columns: score sheet (A left) or pitch sides (D17), team names recalled -->
          <th class="py-1 px-3 w-[42%] text-left font-semibold">{{ teamHead(leftCol) }}</th>
          <th class="py-1 text-center w-[16%]">
            <button
              type="button"
              class="inline-flex items-center gap-1 rounded px-2 py-1.5 hover:bg-header-100 dark:hover:bg-header-800 focus-visible:outline-2 focus-visible:outline-primary-500"
              :aria-label="directionTitle" :title="directionTitle"
              @click="toggleDirection"
            >
              {{ t('scoring.time.short') }}
              <UIcon :name="directionIcon" class="size-4" />
            </button>
          </th>
          <th class="py-1 px-3 w-[42%] text-right font-semibold">{{ teamHead(rightCol) }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-if="toggleBefore">
          <td colspan="3" class="py-1 text-center">
            <button type="button" :class="TOGGLE_CLASS" @click="showAll = !showAll"><UIcon :name="toggleIcon" class="size-4" />{{ toggleLabel }}</button>
          </td>
        </tr>
        <tr
          v-for="(e, i) in sorted" :key="e.uid ?? i"
          class="border-b border-header-100 dark:border-header-800 align-middle"
          :class="[
            editingUid === e.uid
              ? 'bg-primary-100 dark:bg-primary-900/40 ring-2 ring-inset ring-primary-500'
              : 'hover:bg-header-50 dark:hover:bg-header-800',
            canScore ? 'cursor-pointer' : ''
          ]"
          @click="onRowClick(e)"
        >
          <!-- LEFT column team -->
          <td class="py-1 pr-2">
            <div v-if="e.team === leftCol" class="group flex items-center gap-2 justify-start">
              <UButton
                size="2xs" variant="ghost" color="error" icon="i-heroicons-trash"
                class="opacity-0 group-hover:opacity-100"
                :disabled="!canScore" @click.stop="emit('remove', e)"
              />
              <ScoringEventIcon :code="e.code" />
              <span class="font-mono w-7 text-center">#{{ e.number }}</span>
              <span class="truncate">{{ playerLabel(e) }}</span>
              <span v-if="e.reason" class="text-header-600 dark:text-header-300 text-sm">({{ t('scoring.reason.' + e.reason) }})</span>
            </div>
          </td>

          <!-- CENTER: period + time -->
          <td class="py-1 text-center whitespace-nowrap scoring-digits text-header-900 dark:text-header-50">
            {{ periodDisplayCode(e.period, t('scoring.period.overtime_short')) }} {{ fmtTime(e.tpsJeu) }}
          </td>

          <!-- RIGHT column team (mirrored) -->
          <td class="py-1 pl-2">
            <div v-if="e.team === rightCol" class="group flex items-center gap-2 justify-end">
              <span v-if="e.reason" class="text-header-600 dark:text-header-300 text-sm">({{ t('scoring.reason.' + e.reason) }})</span>
              <span class="truncate">{{ playerLabel(e) }}</span>
              <span class="font-mono w-7 text-center">#{{ e.number }}</span>
              <ScoringEventIcon :code="e.code" />
              <UButton
                size="2xs" variant="ghost" color="error" icon="i-heroicons-trash"
                class="opacity-0 group-hover:opacity-100"
                :disabled="!canScore" @click.stop="emit('remove', e)"
              />
            </div>
          </td>
        </tr>
        <tr v-if="toggleAfter">
          <td colspan="3" class="py-1 text-center">
            <button type="button" :class="TOGGLE_CLASS" @click="showAll = !showAll"><UIcon :name="toggleIcon" class="size-4" />{{ toggleLabel }}</button>
          </td>
        </tr>
      </tbody>
    </table>

    <!-- Vertical list (mobile) -->
    <ul class="md:hidden text-sm divide-y divide-header-100 dark:divide-header-800">
      <li v-if="toggleBefore" class="py-1 text-center">
        <button type="button" :class="TOGGLE_CLASS" @click="showAll = !showAll"><UIcon :name="toggleIcon" class="size-4" />{{ toggleLabel }}</button>
      </li>
      <li
        v-for="(e, i) in sorted" :key="e.uid ?? i"
        class="flex items-center gap-2 py-1"
        :class="editingUid === e.uid ? 'bg-primary-100 dark:bg-primary-900/40 ring-2 ring-inset ring-primary-500' : ''"
      >
        <!-- Team letter pushed to its column side (as in the table); the empty slot on the
             other side keeps every row aligned. -->
        <span data-team-slot class="w-6 shrink-0">
          <UBadge v-if="e.team === leftCol" size="xs" :color="badgeColor(leftCol)">{{ leftCol }}</UBadge>
        </span>
        <ScoringEventIcon :code="e.code" />
        <span class="scoring-digits w-20">{{ periodDisplayCode(e.period, t('scoring.period.overtime_short')) }} {{ fmtTime(e.tpsJeu) }}</span>
        <span class="scoring-digits w-8 text-center">#{{ e.number }}</span>
        <span class="flex-1 truncate">
          {{ playerLabel(e) }}
          <span v-if="e.reason" class="text-header-600 dark:text-header-300">({{ t('scoring.reason.' + e.reason) }})</span>
        </span>
        <UButton
          size="xs" variant="ghost" icon="i-heroicons-pencil-square"
          :disabled="!canScore" @click="emit('edit', e)"
        />
        <UButton
          size="xs" variant="ghost" color="error" icon="i-heroicons-trash"
          :disabled="!canScore" @click="emit('remove', e)"
        />
        <span data-team-slot class="w-6 shrink-0 text-right">
          <UBadge v-if="e.team === rightCol" size="xs" :color="badgeColor(rightCol)">{{ rightCol }}</UBadge>
        </span>
      </li>
      <li v-if="toggleAfter" class="py-1 text-center">
        <button type="button" :class="TOGGLE_CLASS" @click="showAll = !showAll"><UIcon :name="toggleIcon" class="size-4" />{{ toggleLabel }}</button>
      </li>
    </ul>

    <!-- Row actions for the symmetric table (delete; edit is the row click) -->
    <p v-if="sorted.length" class="hidden md:block text-sm text-header-600 dark:text-header-300 mt-2">
      {{ t('scoring.history_table_hint') }}
    </p>
  </div>
</template>
