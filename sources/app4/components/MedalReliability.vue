<template>
  <!-- Reliability of the entry per competition (FEATURE_MATCH_MEDALS.md § 13.12): the least reliable first -->
  <details class="text-base" data-testid="medal-reliability" @toggle="onToggle">
    <summary class="cursor-pointer font-semibold">
      {{ t('medals.reliability_title') }}
      <span v-if="untimed.length" class="font-normal text-header-600">— {{ t('medals.reliability_declared_n', { n: untimed.length }, untimed.length) }}</span>
    </summary>
    <p v-if="competitions === null" class="mt-3 text-header-600">{{ t('common.loading') }}</p>
    <template v-else>
      <p class="mt-3 mb-3 max-w-3xl text-sm text-header-600">{{ t('medals.reliability_help') }}</p>
      <div class="max-h-[28rem] overflow-auto">
        <table class="w-full text-base [&_td]:px-2 [&_th]:px-2">
          <thead class="sticky top-0 bg-white dark:bg-header-900">
            <tr class="text-left text-sm font-semibold text-header-600 dark:text-header-300">
              <th class="pb-2">{{ t('medals.reliability_competition') }}</th>
              <th class="pb-2 text-right">{{ t('medals.reliability_games') }}</th>
              <th class="pb-2">{{ t('medals.reliability_reliable') }}</th>
              <th class="pb-2">{{ t('medals.set_aside') }}</th>
              <th class="pb-2"><span class="sr-only">{{ t('medals.reliability_declare') }}</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in competitions" :key="row.code" class="border-t border-header-100 dark:border-header-800">
              <td class="py-1.5">
                <b>{{ row.code }}</b> <span class="text-sm text-header-600">{{ row.label }}</span>
                <span v-if="row.applied" class="ml-1 rounded bg-header-100 px-1.5 text-xs text-header-700 dark:bg-header-800 dark:text-header-200">{{ t('medals.reliability_applied') }}</span>
              </td>
              <td class="text-right tabular-nums">{{ row.games }}</td>
              <td class="whitespace-nowrap tabular-nums">
                <span :class="row.unreliable_percent >= WARNING_PERCENT ? 'font-bold text-red-700 dark:text-red-400' : ''">{{ 100 - row.unreliable_percent }} %</span>
                <span class="text-sm text-header-600"> ({{ row.reliable }})</span>
              </td>
              <td class="text-sm text-header-600">
                <span v-for="(count, issue) in row.issues" :key="issue" class="mr-3 whitespace-nowrap">{{ t(`medals.issues.${issue}`) }} <b class="tabular-nums">{{ count }}</b></span>
              </td>
              <td class="text-right whitespace-nowrap">
                <UButton
                  size="xs"
                  :variant="row.listed ? 'solid' : 'outline'"
                  :color="row.listed ? 'warning' : 'neutral'"
                  :loading="saving === row.code"
                  :aria-pressed="row.listed"
                  @click="toggle(row.code)"
                >
                  {{ row.listed ? t('medals.reliability_undeclare') : t('medals.reliability_declare') }}
                </UButton>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>
  </details>
</template>

<script setup lang="ts">
import { toggledCode, type CompetitionReliability } from '~/utils/medals'

/** `untimed`: competitions declared without a real clock in the current thresholds */
const props = defineProps<{ season: string, untimed: string[] }>()
const emit = defineEmits<{ changed: [] }>()

// From this share of games set aside, the entry of a competition is worth a look
const WARNING_PERCENT = 25

const { t } = useI18n()
const api = useApi()
const toast = useToast()
const competitions = ref<CompetitionReliability[] | null>(null)
const saving = ref<string | null>(null)

async function load() {
  competitions.value = (await api.get<{ competitions: CompetitionReliability[] }>(`/admin/medals/seasons/${props.season}/reliability`))?.competitions ?? []
}

let requested = false
async function onToggle(event: Event) {
  if ((event.target as HTMLDetailsElement).open && !requested) {
    requested = true
    await load()
  }
}

async function toggle(code: string) {
  saving.value = code
  try {
    await api.put('/admin/medals/thresholds', { changes: { untimedCompetitions: toggledCode(props.untimed, code) } })
    await load()
    emit('changed')
    toast.add({ title: t('common.success'), description: t('medals.reliability_saved'), color: 'success', duration: 2500 })
  } catch {
    toast.add({ title: t('common.error'), description: t('medals.save_error'), color: 'error' })
  } finally {
    saving.value = null
  }
}
</script>
