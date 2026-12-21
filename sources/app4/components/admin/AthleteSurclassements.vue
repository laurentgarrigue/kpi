<script setup lang="ts">
import type { AthleteSurclassement } from '~/types/athletes'
import { canCreateSurclassement, SURCLASSEMENT_STATUSES, surclassementAccess } from '~/utils/surclassementAccess'
import type { SurclassementStatus } from '~/utils/surclassementAccess'

/**
 * Surclassements of an athlete (DOC/specs/FEATURE_SURCLASSEMENTS_CNA.md): origin (PCE / KPI), state of the request,
 * and for profiles 1 and 2 the creation, the change of state and the deletion of the rows entered in KPI. A row
 * coming from PCE is read-only, except for profile 1 who must confirm that the next import may overwrite it.
 */
interface Props {
  matric: number
  surclassements: AthleteSurclassement[]
  defaultSeason: string
}

const props = defineProps<Props>()
const emit = defineEmits<{ changed: [] }>()

const { t } = useI18n()
const api = useApi()
const authStore = useAuthStore()

const endpoint = computed(() => `/admin/athletes/${props.matric}/surclassement`)
const canCreate = computed(() => canCreateSurclassement(authStore.profile))

const newSeason = ref(props.defaultSeason)
const newStatus = ref<SurclassementStatus>('DEM')
const busy = ref(false)

// Row waiting for the confirmation of the overwrite risk (PCE row, profile 1)
const pending = ref<{ row: AthleteSurclassement, action: 'update' | 'delete', statut?: SurclassementStatus } | null>(null)

const accessOf = (row: AthleteSurclassement) => surclassementAccess(authStore.profile, row.source)

async function run(fn: () => Promise<unknown>) {
  busy.value = true
  try {
    await fn()
    emit('changed')
  }
  finally {
    busy.value = false
    pending.value = null
  }
}

const create = () => run(() => api.post(endpoint.value, { saison: newSeason.value, statut: newStatus.value }))

function change(row: AthleteSurclassement, statut: SurclassementStatus, confirmed = false) {
  if (statut === row.statut) return
  if (accessOf(row) === 'edit-with-alert' && !confirmed) {
    pending.value = { row, action: 'update', statut }
    return
  }
  return run(() => api.put(endpoint.value, { saison: row.saison, statut, confirmOverwriteRisk: confirmed }))
}

function remove(row: AthleteSurclassement, confirmed = false) {
  if (accessOf(row) === 'edit-with-alert' && !confirmed) {
    pending.value = { row, action: 'delete' }
    return
  }
  const query = `?saison=${encodeURIComponent(row.saison)}${confirmed ? '&confirmOverwriteRisk=1' : ''}`
  return run(() => api.del(`${endpoint.value}${query}`))
}

function confirmPending() {
  const current = pending.value
  if (!current) return
  return current.action === 'delete' ? remove(current.row, true) : change(current.row, current.statut!, true)
}

const statusClass = (statut: SurclassementStatus) => ({
  VAL: 'text-success-700 dark:text-success-300',
  DEM: 'text-amber-700 dark:text-amber-300',
  REF: 'text-danger-600 dark:text-danger-300',
}[statut])
</script>

<template>
  <div class="mt-1 pt-1 border-t border-header-200 dark:border-header-700">
    <div class="text-header-900 dark:text-header-50 font-semibold">
      {{ t('athletes.surclassements.title') }}
    </div>

    <p v-if="surclassements.length === 0" class="text-sm text-header-700 dark:text-header-200">
      {{ t('athletes.surclassements.none') }}
    </p>

    <ul v-else class="space-y-1">
      <li v-for="row in surclassements" :key="row.saison" class="flex flex-wrap items-center gap-2 text-sm">
        <span class="font-medium">{{ row.saison }}</span>
        <span v-if="row.cat">{{ row.cat }}</span>
        <span class="rounded px-1.5 text-xs border border-header-300 dark:border-header-600">
          {{ t(`athletes.surclassements.source_${row.source}`) }}
        </span>

        <select
          v-if="accessOf(row) !== 'read'"
          :value="row.statut"
          :disabled="busy"
          :aria-label="t('athletes.surclassements.status')"
          class="rounded border border-header-300 dark:border-header-600 bg-white dark:bg-header-800 px-1 py-0.5 text-sm"
          @change="change(row, ($event.target as HTMLSelectElement).value as SurclassementStatus)"
        >
          <option v-for="status in SURCLASSEMENT_STATUSES" :key="status" :value="status">
            {{ t(`athletes.surclassements.status_${status}`) }}
          </option>
        </select>
        <span v-else :class="statusClass(row.statut)" class="font-medium">
          {{ t(`athletes.surclassements.status_${row.statut}`) }}
        </span>

        <button
          v-if="accessOf(row) !== 'read'"
          type="button"
          :disabled="busy"
          class="text-danger-600 hover:underline"
          @click="remove(row)"
        >
          {{ t('common.delete') }}
        </button>
      </li>
    </ul>

    <form v-if="canCreate" class="mt-2 flex flex-wrap items-center gap-2 text-sm" @submit.prevent="create">
      <input
        v-model="newSeason"
        type="text"
        inputmode="numeric"
        maxlength="4"
        required
        :aria-label="t('athletes.surclassements.season')"
        class="w-20 rounded border border-header-300 dark:border-header-600 bg-white dark:bg-header-800 px-1 py-0.5"
      >
      <select
        v-model="newStatus"
        :aria-label="t('athletes.surclassements.status')"
        class="rounded border border-header-300 dark:border-header-600 bg-white dark:bg-header-800 px-1 py-0.5"
      >
        <option v-for="status in SURCLASSEMENT_STATUSES" :key="status" :value="status">
          {{ t(`athletes.surclassements.status_${status}`) }}
        </option>
      </select>
      <button type="submit" :disabled="busy" class="rounded bg-primary-600 px-2 py-0.5 text-white hover:bg-primary-700">
        {{ t('athletes.surclassements.add') }}
      </button>
    </form>

    <AdminConfirmModal
      :open="pending !== null"
      variant="warning"
      :title="t('athletes.surclassements.pce_alert_title')"
      :message="t('athletes.surclassements.pce_alert')"
      :confirm-text="t('athletes.surclassements.pce_alert_confirm')"
      :loading="busy"
      @close="pending = null"
      @confirm="confirmPending"
    />
  </div>
</template>
