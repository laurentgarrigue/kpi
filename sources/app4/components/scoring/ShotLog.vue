<script setup lang="ts">
import type { ScoringPlayer, ScoringShot } from '~/types/scoring'
import { playerByNumber, shotTotals } from '~/utils/scoringShots'
import { CLOCK_KEYS_ATTRIBUTE } from '~/utils/scoringKeyboard'

/**
 * Shot log of the scoring console (PAGE_SCORING.md §0.19 T6): totals per team, then the last shots and
 * saves entered with T / A, newest first, the one just entered highlighted. While a number may still be
 * typed after the key (T5), its line shows the « n° ? » prompt. Each line has its bin — no confirmation,
 * these are unofficial statistics, never on the game sheet. Props down / events up: the page owns the
 * entry and the persistence.
 */
const props = withDefaults(defineProps<{
  shots: ScoringShot[]
  /** Team playing on the left of the table: its totals go left, like its roster. */
  leftTeam: 'A' | 'B'
  /** Rosters, to find the player of a number typed in a line (SHOT-19). */
  players?: { A: ScoringPlayer[], B: ScoringPlayer[] }
  canScore?: boolean
  /** Line just entered (highlighted). */
  highlightUid?: string | null
  /** Number being typed after T / A: digits so far, or the unknown number just rejected. */
  numberPrompt?: { uid: string, digits: string, unknown: number | null } | null
  /** Lines shown under the totals. */
  recentCount?: number
}>(), { players: () => ({ A: [], B: [] }), canScore: false, highlightUid: null, numberPrompt: null, recentCount: 5 })

const emit = defineEmits<{
  'remove': [uid: string]
  'set-team': [uid: string, team: 'A' | 'B', player: ScoringPlayer | null]
  'set-player': [uid: string, player: ScoringPlayer | null]
}>()

const { t } = useI18n()

const unknownCount = computed(() => shotTotals(props.shots).unknown)
const rightTeam = computed(() => (props.leftTeam === 'A' ? 'B' : 'A'))

// « Tout voir » lists every shot instead of the last ones (SHOT-16).
const showAll = ref(false)
const canToggleAll = computed(() => props.shots.length > props.recentCount)

// « Masquer » folds the whole block on its title, kept on this device (storage may be unavailable: private mode…).
const HIDDEN_KEY = 'kpi.scoring.shotLogHidden'
const hidden = ref(false)
onMounted(() => {
  try { hidden.value = localStorage.getItem(HIDDEN_KEY) === '1' } catch { /* default */ }
})
const toggleHidden = () => {
  hidden.value = !hidden.value
  try { localStorage.setItem(HIDDEN_KEY, hidden.value ? '1' : '0') } catch { /* not kept */ }
}

/** Team of a line given (SHOT-18) or switched (SHOT-21): its number is looked up in the new roster. */
const setTeam = (s: ScoringShot, team: 'A' | 'B') => {
  emit('set-team', s.uid, team, s.number === null ? null : playerByNumber(props.players[team], s.number))
}
const otherTeam = (team: 'A' | 'B') => (team === 'A' ? 'B' : 'A')

// Number of a line (SHOT-19): click it, type, Entrée looks the player up in the team roster
// (unknown: said, nothing recorded), empty removes the player, Échap cancels.
const numberEdit = ref<{ uid: string, value: string, unknown: number | null } | null>(null)
let numberInput: HTMLInputElement | null = null
const setNumberInput = (el: unknown) => { numberInput = el as HTMLInputElement | null }
const editNumber = async (s: ScoringShot) => {
  numberEdit.value = { uid: s.uid, value: s.number === null ? '' : String(s.number), unknown: null }
  await nextTick()
  // autofocus is ignored on a field added after load: focus it, number selected to be typed over.
  numberInput?.focus()
  numberInput?.select()
}
const DIGIT = /^\d$/
/** Digits only (SHOT-20): a pasted value keeps its digits. */
const onNumberInput = (event: Event) => {
  const input = event.target as HTMLInputElement
  const digits = input.value.replace(/\D/g, '')
  if (digits !== input.value) input.value = digits
  if (numberEdit.value) numberEdit.value.value = digits
}
const onNumberKey = (event: KeyboardEvent, s: ScoringShot) => {
  const edit = numberEdit.value
  if (!edit || (s.team !== 'A' && s.team !== 'B')) return
  // Any other character is not typed; it still bubbles, so the clock keys answer (SHOT-20).
  const typesCharacter = event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey
  if (typesCharacter && !DIGIT.test(event.key)) { event.preventDefault(); return }
  if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); numberEdit.value = null; return }
  if (event.key !== 'Enter') return
  event.preventDefault()
  event.stopPropagation()
  const value = edit.value.trim()
  if (value === '') {
    numberEdit.value = null
    emit('set-player', s.uid, null)
    return
  }
  const player = playerByNumber(props.players[s.team], Number(value))
  if (!player) {
    numberEdit.value = { ...edit, unknown: Number(value) }
    return
  }
  numberEdit.value = null
  emit('set-player', s.uid, player)
}

/** Lines shown; hidden, only the one waiting for a number stays, so the entry is never blind. */
const listed = computed(() => {
  if (hidden.value) return props.shots.filter(s => s.uid === props.numberPrompt?.uid)
  return showAll.value ? props.shots : props.shots.slice(0, props.recentCount)
})
</script>

<template>
  <section
    class="grid grid-cols-2 gap-3 items-start text-sm md:grid-cols-[minmax(0,1fr)_minmax(0,2fr)_minmax(0,1fr)]"
    :aria-label="t('scoring.shots.title')"
  >
    <ScoringShotTotals v-if="!hidden" :team="leftTeam" :shots="shots" side="left" class="justify-self-start" />
    <ScoringShotTotals v-if="!hidden" :team="rightTeam" :shots="shots" side="right" class="justify-self-end md:order-last" />

    <div class="col-span-2 md:col-span-1 md:col-start-2 space-y-2">
      <div class="text-center">
        <div class="flex items-center justify-center gap-2">
          <h3 class="font-semibold">{{ t('scoring.shots.title') }}</h3>
          <UButton
            size="xs"
            variant="ghost"
            color="neutral"
            :icon="hidden ? 'i-heroicons-eye' : 'i-heroicons-eye-slash'"
            :aria-expanded="!hidden"
            @click="toggleHidden"
          >{{ hidden ? t('scoring.shots.show') : t('scoring.shots.hide') }}</UButton>
        </div>
        <p v-if="!hidden" class="text-xs text-header-500 dark:text-header-400">{{ t('scoring.shots.unofficial') }}</p>
      </div>
      <div v-if="canToggleAll && !hidden" class="flex justify-center">
        <UButton
          size="xs"
          variant="ghost"
          color="neutral"
          :icon="showAll ? 'i-heroicons-chevron-up' : 'i-heroicons-chevron-down'"
          @click="showAll = !showAll"
        >{{ showAll ? t('scoring.shots.show_recent') : t('scoring.shots.show_all', { n: shots.length }) }}</UButton>
      </div>

      <p v-if="unknownCount && !hidden" class="text-center text-xs text-amber-700 dark:text-amber-300">{{ t('scoring.shots.unknown_count', { n: unknownCount }) }}</p>

      <p v-if="!shots.length && !hidden" class="text-center text-xs text-header-500 dark:text-header-400">{{ t('scoring.shots.empty') }}</p>
      <ul v-else-if="listed.length" class="space-y-1">
        <li
          v-for="s in listed" :key="s.uid"
          :data-highlight="s.uid === highlightUid ? 'true' : undefined"
          class="flex items-center gap-2 rounded-md px-2 py-1 border"
          :class="s.uid === highlightUid ? 'border-primary-500 bg-primary-50 dark:bg-primary-950/40' : 'border-header-200 dark:border-header-700'"
        >
          <span class="w-16 shrink-0 tabular-nums text-header-600 dark:text-header-300">{{ s.period }} {{ s.tpsJeu }}</span>
          <span class="font-semibold">{{ s.kind === 'SHOT' ? t('scoring.shots.shot') : t('scoring.shots.save') }}</span>
          <!-- Letter: a click switches the line to the other team (possession error, SHOT-21) -->
        <button
          v-if="s.team && canScore"
          type="button"
          data-switch-team
          class="shot-letter hover:bg-header-100 dark:hover:bg-header-800 focus-visible:outline-2 focus-visible:outline-primary-500"
          :title="t('scoring.shots.switch_team', { team: otherTeam(s.team) })"
          :aria-label="t('scoring.shots.switch_team', { team: otherTeam(s.team) })"
          @click="setTeam(s, otherTeam(s.team))"
        >{{ s.team }}</button>
        <span v-else-if="s.team" class="shot-letter">{{ s.team }}</span>
          <template v-else>
            <span class="text-amber-700 dark:text-amber-300">{{ t('scoring.shots.unknown_team') }}</span>
            <!-- Possession unknown at the key: one click gives the team (SHOT-18) -->
            <template v-if="canScore">
              <UButton
                v-for="team in (['A', 'B'] as const)" :key="team"
                data-set-team
                size="xs"
                variant="outline"
                color="neutral"
                :aria-label="t('scoring.shots.set_team', { team })"
                :title="t('scoring.shots.set_team', { team })"
                @click="setTeam(s, team)"
              >{{ team }}</UButton>
            </template>
          </template>
          <!-- Number: editable once the team is known (SHOT-19), plain text otherwise -->
        <template v-if="canScore && s.team">
          <span v-if="numberEdit?.uid === s.uid" class="inline-flex items-center gap-1">
            <span>n°</span>
            <input
              :ref="setNumberInput"
              :value="numberEdit.value"
              data-number-input
              v-bind="{ [CLOCK_KEYS_ATTRIBUTE]: '' }"
              type="text"
              inputmode="numeric"
              size="3"
              class="w-12 rounded border border-primary-500 bg-white dark:bg-header-950 px-1 tabular-nums"
              :aria-label="t('scoring.shots.edit_number')"
              @input="onNumberInput"
              @keydown="onNumberKey($event, s)"
              @blur="numberEdit = null"
            >
            <span v-if="numberEdit.unknown !== null" class="text-amber-700 dark:text-amber-300">{{ t('scoring.shots.number_unknown', { n: numberEdit.unknown }) }}</span>
          </span>
          <button
            v-else
            type="button"
            data-edit-number
            class="rounded px-1 tabular-nums hover:bg-header-100 dark:hover:bg-header-800 focus-visible:outline-2 focus-visible:outline-primary-500"
            :class="s.number === null ? 'text-header-500 dark:text-header-400' : ''"
            :title="t('scoring.shots.edit_number')"
            @click="editNumber(s)"
          >{{ s.number === null ? t('scoring.shots.number_prompt') : `n° ${s.number}` }}</button>
        </template>
        <span v-else-if="s.number !== null" class="tabular-nums">n° {{ s.number }}</span>
          <span
            v-if="numberPrompt?.uid === s.uid"
            data-number-prompt
            class="rounded bg-amber-400 px-1.5 font-semibold text-black"
          >
            <template v-if="numberPrompt.unknown !== null">{{ t('scoring.shots.number_unknown', { n: numberPrompt.unknown }) }}</template>
            <template v-else>{{ t('scoring.shots.number_prompt') }} {{ numberPrompt.digits }}</template>
          </span>
          <span class="flex-1" />
          <UButton
            v-if="canScore"
            size="xs"
            variant="ghost"
            color="neutral"
            icon="i-heroicons-trash"
            :aria-label="t('scoring.shots.remove')"
            :title="t('scoring.shots.remove')"
            @click="emit('remove', s.uid)"
          />
        </li>
      </ul>
      <p v-if="numberPrompt && numberPrompt.unknown === null" class="text-center text-xs text-header-500 dark:text-header-400">{{ t('scoring.shots.number_hint') }}</p>
    </div>
  </section>
</template>

<style scoped>
.shot-letter {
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
