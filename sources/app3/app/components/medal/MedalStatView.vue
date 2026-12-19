<script setup lang="ts">
import type { Stat } from '#kpi-layer/utils/results/types'
import { joinURL } from 'ufo'
import { FAMILY_CLASSES, formatStatCell, hiddenCommonCount, histogramRows, medalExplanation, medalLabel, rarestMedals, starsText, statSubject, statSubjectKind, tallyColumns, type MedalItem, type StatRow } from '~/utils/medals'
import { personName } from '~/utils/people'
import { NEW_TAB_ATTRS } from '~/utils/links'

/**
 * A timeline statistic of the « Stats » tab (FEATURE_MATCH_MEDALS.md § 3.4, § 9.2, MED-45): its pictogram, name and
 * explanation, the games it is computed on, then a display per kind (maquette `stats-medailles`). A kind published
 * later without a display of its own falls back to a generic table of its columns.
 */
interface Team { id: number, number: number | null, label: string }
interface Person { first_name: string | null, last_name: string | null }
type Row = Record<string, unknown> & Partial<Person> & { team?: Team, referee?: Person, medals?: Record<string, number> }

const props = defineProps<{ stat: Stat, item: MedalItem | undefined, byCode: Map<string, MedalItem>, competition: string }>()
const { locale, t, te } = useI18n()
const localePath = useLocalePath()
const rows = computed(() => props.stat.rows as Row[])
const summary = computed(() => (props.stat.summary ?? {}) as Record<string, number | null | string[] | boolean>)
const teamCodes = computed(() => ((summary.value.codes as string[] | undefined) ?? []).filter(code => props.byCode.has(code)))
const name = (person: Partial<Person> | undefined) => personName([person?.last_name, person?.first_name].filter(Boolean).join(' ')) ?? '—'
const medalsOf = (row: Row) => Object.entries(row.medals ?? {}).filter(([code]) => props.byCode.has(code))
// Medal tallies (§ 13.21): the common medals (★) on demand, columns by family and rarity, names on a click
const TABLE_SHIELD_PX = 26
const TALLY_KINDS = ['medals_teams', 'medals_players', 'medals_referees']
const showCommon = ref(false)
const isTally = computed(() => TALLY_KINDS.includes(props.stat.kind))
const hasCommon = computed(() => rows.value.some(row => medalsOf(row).some(([code]) => props.byCode.get(code)?.stars === 1)))
const columns = computed(() => tallyColumns(teamCodes.value, rows.value, props.byCode, showCommon.value))
const shownMedals = (row: Row, all = false) => rarestMedals(Object.fromEntries(medalsOf(row)), props.byCode, all || showCommon.value)
const hiddenCommon = (row: Row) => hiddenCommonCount(Object.fromEntries(medalsOf(row)), props.byCode, showCommon.value)
const expanded = ref(new Set<number>())
const toggleNames = (index: number) => {
  const next = new Set(expanded.value)
  if (!next.delete(index)) next.add(index)
  expanded.value = next
}
const percent = (value: unknown) => (value === null || value === undefined ? '—' : `${value} %`)
// Any other kind (§ 13.10): headers, then the subject of each row and its columns
const subjectHeader = computed(() => t(`medals.subject.${statSubjectKind(rows.value as StatRow[])}`))
const columnLabel = (key: string) => (te(`medals.col.${key}`) ? t(`medals.col.${key}`) : key)
const { app2BaseUrl } = useRuntimeConfig().public
// Matchs à revoir (§ 13.16): the game sheet on app2, and the labels of the game
const gameSheetUrl = (row: Row) => {
  const id = (row.game as { id?: number } | undefined)?.id
  return id === undefined ? null : joinURL(String(app2BaseUrl), 'game', String(id))
}
const labelsOf = (row: Row) => ((row.labels as string[] | undefined) ?? []).filter(code => props.byCode.has(code))
// Moment des cartons (§ 13.16): the chart of the perimeter, a row of small bars per referee
const cardTimingRows = computed(() => (props.stat.kind === 'referee_card_timing' && Array.isArray(summary.value.slices)
  ? histogramRows(summary.value.slices as unknown as number[], Number(summary.value.slice_seconds), Number(summary.value.period_seconds ?? 600))
  : []))
// Motifs des cartons (§ 13.17): the breakdown of the perimeter, most frequent first
interface CardReason { code: string, cards: number, percent: number | null }
const cardReasons = computed(() => (props.stat.kind === 'referee_card_reasons' && Array.isArray(summary.value.reasons) ? summary.value.reasons as unknown as CardReason[] : []))
const formatDecimal = (value: unknown) => (typeof value === 'number' ? value.toLocaleString(locale.value, { maximumFractionDigits: 1 }) : '—')
const reasonLabel = (code: string) => (te(`medals.reason.${code}`) ? t(`medals.reason.${code}`) : code)
const histogramLabel = (values: unknown) => (Array.isArray(values) ? values.join(' · ') : '')
</script>

<template>
  <section class="space-y-4" :data-kind="stat.kind" data-testid="medal-stat">
    <header class="grid grid-cols-[auto_minmax(0,1fr)] items-center gap-x-3.5 gap-y-1">
      <MedalShield v-if="item" :item="item" :size="56" class="row-span-2" />
      <h2 class="text-3xl leading-none text-kpi-blue-700">{{ item ? medalLabel(item, locale) : $t(`stats.${stat.kind}.title`) }}</h2>
      <p v-if="item" class="text-sm text-muted">{{ medalExplanation(item, locale) }}</p>
    </header>
    <MedalSportSpiritBadge v-if="summary.sport_spirit" />
    <p class="text-sm text-muted" data-testid="medal-stat-basis">
      {{ stat.needs_reliable_timeline
        ? $t('medals.basisTimeline', { reliable: stat.reliable_games_count, games: stat.games_count })
        : $t('medals.basisGames', { games: stat.games_count }) }}
      <NuxtLink :to="localePath('/medals')" class="underline">{{ $t('medals.howLink') }}</NuxtLink>
    </p>

    <!-- Goal timing: the bar chart by period above its table (§ 13.15) -->
    <MedalGoalTimingChart v-if="stat.kind === 'goal_timing' && rows.length" :rows="rows as StatRow[]" />
    <MedalGoalTimingChart v-else-if="cardTimingRows.length" :rows="cardTimingRows" />
    <div v-else-if="cardReasons.length" class="space-y-2" data-testid="card-reasons">
      <ol class="space-y-1.5">
        <li v-for="reason in cardReasons" :key="reason.code" class="grid grid-cols-[minmax(0,11rem)_minmax(0,1fr)_7rem] items-center gap-3 text-sm" data-testid="card-reason">
          <span class="truncate" :class="{ 'text-muted': reason.code === 'none' || reason.code === 'unknown' }">{{ reasonLabel(reason.code) }}</span>
          <span class="h-3 overflow-hidden rounded-full bg-wash" aria-hidden="true">
            <span class="block h-full rounded-full" :class="reason.code === 'none' || reason.code === 'unknown' ? 'bg-kpi-blue-100' : 'bg-kpi-blue-700'" :style="{ width: `${reason.percent ?? 0}%` }" />
          </span>
          <span class="text-right whitespace-nowrap tabular-nums"><b>{{ reason.cards }}</b> · {{ percent(reason.percent) }}</span>
        </li>
      </ol>
      <p class="text-sm text-muted">{{ $t('medals.reasonsRecorded', { percent: summary.recorded ?? '—', cards: summary.cards ?? 0 }) }}</p>
    </div>

    <label v-if="isTally && hasCommon" class="flex items-center gap-2 text-sm" data-testid="medal-show-common">
      <input v-model="showCommon" type="checkbox" class="size-4 accent-kpi-blue-700">
      {{ $t('medals.showCommon') }}
    </label>

    <p v-if="rows.length === 0" data-testid="no-stats">{{ $t('results.noStats') }}</p>

    <!-- Team medals (§ 13.21): shields by family, the rarest first, a legend, then points, medals and different medals -->
    <template v-else-if="stat.kind === 'medals_teams'">
      <div class="overflow-x-auto lg:overflow-visible">
        <table class="w-full text-sm tabular-nums" data-testid="medal-table">
          <thead>
            <tr class="text-xs text-muted">
              <th scope="col" class="px-1 py-1 text-left">{{ $t('results.col.team') }}</th>
              <th
                v-for="column in columns"
                :key="column.code"
                scope="col"
                class="px-0 py-1 align-bottom"
                :class="column.separated ? ['border-l-2 border-current', FAMILY_CLASSES[column.item.family].text] : ''"
                :data-separated="column.separated"
              >
                <MedalPill :item="column.item" :size="TABLE_SHIELD_PX" compact />
              </th>
              <th v-for="key in ['points', 'medals', 'distinct']" :key="key" scope="col" class="border-l-2 border-line px-1 py-1 align-bottom" :title="key === 'points' ? $t('medals.pointsHelp') : undefined" data-testid="medal-tally-header">
                {{ $t(`medals.col.${key}`) }}
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in rows" :key="row.team!.id" class="border-t border-line" data-testid="medal-row">
              <td class="min-w-36 px-1 py-2"><ResultsTeamName :label="row.team!.label" :number="row.team!.number" :competition="competition" /></td>
              <td v-for="column in columns" :key="column.code" class="px-0 py-2 text-center" :class="{ 'text-line': !row.medals?.[column.code], 'border-l-2 border-line': column.separated }">{{ row.medals?.[column.code] ?? '·' }}</td>
              <td class="border-l-2 border-line px-1 py-2 text-center text-base font-bold" data-testid="medal-points">{{ row.points }}</td>
              <td class="px-1 py-2 text-center">{{ row.total }}</td>
              <td class="px-1 py-2 text-center">{{ row.distinct }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <details v-if="columns.length" class="text-sm" data-testid="medal-legend">
        <summary class="cursor-pointer text-muted underline decoration-dotted underline-offset-4">{{ $t('medals.legend') }}</summary>
        <ul class="mt-2 grid gap-x-4 gap-y-1 sm:grid-cols-2 lg:grid-cols-3">
          <li v-for="column in columns" :key="column.code" class="flex items-center gap-2">
            <MedalShield :item="column.item" :size="20" />
            <span>{{ medalLabel(column.item, locale) }}</span>
          </li>
        </ul>
      </details>
    </template>

    <!-- Player and referee medals (§ 13.21): one line per person, shields only, their names on a click -->
    <ul v-else-if="stat.kind === 'medals_players' || stat.kind === 'medals_referees'" class="divide-y divide-line" data-testid="medal-people">
      <li v-for="(row, index) in rows" :key="index" class="py-2" data-testid="medal-row">
        <div class="flex items-center gap-3">
          <button type="button" class="group min-w-0 flex-1 cursor-pointer text-left" :aria-expanded="expanded.has(index)" @click="toggleNames(index)">
            <span class="flex items-center gap-1">
              <b class="font-semibold group-hover:underline group-hover:decoration-dotted group-hover:underline-offset-4">{{ name(stat.kind === 'medals_players' ? row : row.referee) }}</b>
              <UIcon name="i-heroicons-chevron-down" class="size-4 shrink-0 text-muted transition-transform" :class="{ 'rotate-180': expanded.has(index) }" aria-hidden="true" data-testid="medal-names-chevron" />
            </span>
            <small class="block text-muted">
              <template v-if="stat.kind === 'medals_players'">{{ row.team?.label }}<template v-if="row.number !== null">, {{ $t('results.stats.playerNumber', { number: row.number }) }}</template></template>
              <template v-else>{{ $t('medals.gamesOfficiated', { n: row.games }, Number(row.games)) }}</template>
            </small>
          </button>
          <span class="flex flex-wrap items-center justify-end gap-1">
            <MedalPill v-for="[code, count] in shownMedals(row)" :key="code" :item="byCode.get(code)!" :count="count" compact />
            <span v-if="hiddenCommon(row)" class="text-sm whitespace-nowrap text-muted" data-testid="medal-hidden-common">+ {{ hiddenCommon(row) }} ★</span>
          </span>
          <span v-if="row.points !== undefined" class="w-12 shrink-0 text-right" :title="$t('medals.pointsHelp')">
            <b class="text-base tabular-nums" data-testid="medal-points">{{ row.points }}</b> <small class="text-muted">{{ $t('medals.pointsShort') }}</small>
          </span>
        </div>
        <ul v-if="expanded.has(index)" class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm" data-testid="medal-names">
          <li v-for="[code, count] in shownMedals(row, true)" :key="code">
            <span class="text-medal-gold">{{ starsText(byCode.get(code)!.stars) }}</span> {{ medalLabel(byCode.get(code)!, locale) }}<template v-if="count > 1"> ×{{ count }}</template>
          </li>
        </ul>
      </li>
    </ul>

    <!-- First goal wins: the figure of the perimeter, then by team -->
    <template v-else-if="stat.kind === 'opener_wins'">
      <div class="grid grid-cols-[auto_1fr] items-center gap-x-5 rounded-lg bg-navy px-5 py-4 text-white" data-testid="medal-lead">
        <span class="row-span-2 font-display text-7xl leading-none tabular-nums">{{ percent(summary.percent) }}</span>
        <b class="font-display text-2xl leading-tight">{{ $t('medals.openerLead', { won: summary.won, decided: summary.decided }) }}</b>
        <span class="text-sm text-white/80">{{ $t('medals.openerNote') }}</span>
      </div>
      <table class="w-full text-sm tabular-nums" data-testid="medal-table">
        <thead>
          <tr class="text-xs text-muted">
            <th scope="col" class="px-1 py-1 text-left">{{ $t('results.col.team') }}</th>
            <th scope="col" class="px-1 py-1 text-right">{{ $t('medals.col.opened') }}</th>
            <th scope="col" class="px-1 py-1 text-right">{{ $t('medals.col.won') }}</th>
            <th scope="col" class="px-1 py-1 text-right">%</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in rows" :key="row.team!.id" class="border-t border-line" data-testid="medal-row">
            <td class="px-1 py-2"><ResultsTeamName :label="row.team!.label" :number="row.team!.number" :competition="competition" /></td>
            <td class="px-1 py-2 text-right">{{ row.opened }}</td>
            <td class="px-1 py-2 text-right">{{ row.won }}</td>
            <td class="px-1 py-2 text-right font-bold">{{ percent(row.percent) }}</td>
          </tr>
        </tbody>
      </table>
    </template>

    <!-- Powerplay %: one bar per team -->
    <ol v-else-if="stat.kind === 'powerplay_rate'" class="divide-y divide-line" data-testid="medal-bars">
      <li v-for="row in rows" :key="row.team!.id" class="grid grid-cols-[minmax(0,1fr)_7.5rem] items-center gap-3 py-2.5 md:grid-cols-[minmax(0,1.1fr)_minmax(6rem,1fr)_8rem]" data-testid="medal-row">
        <ResultsTeamName :label="row.team!.label" :number="row.team!.number" :competition="competition" />
        <span class="hidden h-2.5 overflow-hidden rounded-full bg-wash md:block" aria-hidden="true">
          <span class="block h-full rounded-full bg-fam-superiorite" :style="{ width: `${Number(row.percent ?? 0)}%` }" />
        </span>
        <span class="text-right text-sm text-muted">
          <template v-if="row.percent === null">— <small>{{ $t('medals.noOpponentExclusion') }}</small></template>
          <template v-else>
            <b class="text-base text-ink">{{ percent(row.percent) }}</b><br>
            {{ $t('medals.powerplayDetail', { goals: row.powerplay_goals, exclusions: row.opponent_exclusions }) }}
          </template>
        </span>
      </li>
    </ol>

    <!-- Games officiated: sorted by games, never by cards (MED-55) -->
    <template v-else-if="stat.kind === 'referee_games'">
      <div class="overflow-x-auto lg:overflow-visible">
        <table class="w-full text-sm tabular-nums" data-testid="medal-table">
          <thead>
            <tr class="text-xs text-muted">
              <th scope="col" class="px-1 py-1 text-left">{{ $t('medals.col.referee') }}</th>
              <th v-for="key in ['games', 'principal', 'secondary', 'knockouts', 'overtimes']" :key="key" scope="col" class="px-1 py-1 text-right">{{ $t(`medals.col.${key}`) }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(row, index) in rows" :key="index" class="border-t border-line" data-testid="medal-row">
              <td class="px-1 py-2 font-semibold">{{ name(row.referee) }}</td>
              <td v-for="key in ['games', 'principal', 'secondary', 'knockouts', 'overtimes']" :key="key" class="px-1 py-2 text-right" :class="{ 'font-bold': key === 'games' }">{{ row[key] }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <p class="text-sm text-muted" data-testid="medal-referee-note">
        {{ $t('medals.refereeNote') }} {{ $t('medals.undesignated', { n: summary.undesignated_games ?? 0 }, Number(summary.undesignated_games ?? 0)) }}
      </p>
    </template>

    <!-- Collection (§ 13.7): different medals won out of those existing, and their shields -->
    <table v-else-if="stat.kind === 'medals_collection'" class="w-full text-sm tabular-nums" data-testid="medal-table">
      <thead>
        <tr class="text-xs text-muted">
          <th scope="col" class="px-1 py-1 text-left">{{ $t('results.col.team') }}</th>
          <th scope="col" class="px-1 py-1 text-left">{{ $t('medals.col.collection') }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in rows" :key="row.team!.id" class="border-t border-line" data-testid="medal-row">
          <td class="px-1 py-2"><ResultsTeamName :label="row.team!.label" :number="row.team!.number" :competition="competition" /></td>
          <td class="px-1 py-2">
            <span class="flex flex-wrap items-center gap-1.5">
              <b class="mr-2 text-base whitespace-nowrap">{{ row.collected }} / {{ row.available }}</b>
              <MedalPill v-for="[code, count] in medalsOf(row)" :key="code" :item="byCode.get(code)!" :count="count" compact />
            </span>
          </td>
        </tr>
      </tbody>
    </table>

    <!-- Any other published kind: its headers, the subject of each row and its columns (§ 13.10) -->
    <template v-else>
      <!-- Cards per game: the average of the perimeter and what it means, never a ranking of referees (§ 13.18) -->
      <div v-if="stat.kind === 'referee_cards'" class="space-y-1" data-testid="medal-summary">
        <p class="text-base"><b>{{ $t('medals.cardsAverage', { average: formatDecimal(summary.average) }) }}</b></p>
        <p class="text-sm text-muted">{{ $t('medals.cardsContext') }}</p>
      </div>
      <p v-if="stat.kind === 'first_goal_time'" class="text-base" data-testid="medal-summary">
        {{ $t('medals.firstGoalSummary', { average: formatStatCell(summary.average, 'seconds'), median: formatStatCell(summary.median, 'seconds') }) }}
      </p>
      <table class="w-full text-sm tabular-nums" data-testid="medal-table">
        <thead>
          <tr class="text-xs text-muted">
            <th scope="col" class="px-1 py-1 text-left">{{ subjectHeader }}</th>
            <th v-for="column in stat.columns" :key="column.key" scope="col" class="px-1 py-1 text-right">{{ columnLabel(column.key) }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(row, index) in rows" :key="index" class="border-t border-line" data-testid="medal-row">
            <td class="px-1 py-2">
              <a v-if="gameSheetUrl(row)" :href="gameSheetUrl(row)!" v-bind="NEW_TAB_ATTRS" class="font-semibold underline decoration-dotted underline-offset-4" data-testid="medal-game-link">
                {{ statSubject(row as StatRow).main }}<span class="sr-only">, {{ $t('results.gameSheet') }} {{ $t('a11y.newTab') }}</span>
              </a>
              <b v-else class="font-semibold">{{ statSubject(row as StatRow).main }}</b>
              <small v-if="statSubject(row as StatRow).detail" class="block text-muted">{{ statSubject(row as StatRow).detail }}</small>
              <span v-if="labelsOf(row).length" class="mt-1 flex flex-wrap gap-1.5">
                <MedalPill v-for="code in labelsOf(row)" :key="code" :item="byCode.get(code)!" compact />
              </span>
            </td>
            <td v-for="column in stat.columns" :key="column.key" class="px-1 py-2 text-right">
              <MedalMiniBars v-if="column.type === 'histogram'" :values="row[column.key] as number[]" :label="histogramLabel(row[column.key])" />
              <template v-else>{{ formatStatCell(row[column.key], column.type) }}</template>
            </td>
          </tr>
        </tbody>
      </table>
      <p v-if="stat.kind === 'referee_pairs' && rows.some(row => row.per_game === null)" class="text-sm text-muted" data-testid="medal-pairs-note">
        {{ $t('medals.pairsNote', { n: summary.min_games ?? 5 }) }}
      </p>
    </template>
  </section>
</template>
