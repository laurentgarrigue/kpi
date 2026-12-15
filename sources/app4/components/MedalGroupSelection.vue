<template>
  <!-- Groups given group medals in a season (FEATURE_MATCH_MEDALS.md § 13.9): every finished group by default -->
  <details class="text-base" @toggle="onToggle">
    <summary class="cursor-pointer font-semibold">
      {{ t('medals.groups_title') }}
      <span class="font-normal text-header-600">
        — {{ selection === undefined ? '' : selection === null ? t('medals.groups_all_finished') : t('medals.groups_selected_n', { n: selection.length }, selection.length) }}
      </span>
    </summary>
    <p v-if="groups === null" class="mt-3 text-header-600">{{ t('common.loading') }}</p>
    <template v-else>
      <p class="mt-3 mb-3 max-w-3xl text-sm text-header-600">{{ t('medals.groups_help') }}</p>
      <ul class="grid gap-x-6 gap-y-1.5 sm:grid-cols-2 xl:grid-cols-3">
        <li v-for="group in groups" :key="group.code">
          <label class="flex items-center gap-2">
            <input v-model="group.selected" type="checkbox" class="size-4">
            <b>{{ group.code }}</b>
            <span class="truncate text-header-600" :title="group.label">{{ group.label }}</span>
            <span v-if="group.level" class="rounded border border-header-200 px-1 text-xs dark:border-header-700">{{ group.level }}</span>
            <span v-if="!group.finished" class="rounded bg-amber-100 px-1.5 text-xs text-amber-800 dark:bg-amber-900/50 dark:text-amber-200">{{ t('medals.group_unfinished') }}</span>
          </label>
        </li>
      </ul>
      <div class="mt-4 flex flex-wrap gap-3">
        <UButton size="sm" :loading="saving" @click="save(groupSelection(groups))">{{ t('medals.groups_save') }}</UButton>
        <UButton size="sm" variant="outline" :loading="saving" @click="save(null)">{{ t('medals.groups_reset') }}</UButton>
      </div>
    </template>
  </details>
</template>

<script setup lang="ts">
import { groupSelection, type MedalGroup } from '~/utils/medals'

const props = defineProps<{ season: string }>()

const { t } = useI18n()
const api = useApi()
const toast = useToast()
const groups = ref<MedalGroup[] | null>(null)
// undefined until loaded; null = every finished group
const selection = ref<string[] | null | undefined>(undefined)
const saving = ref(false)

interface GroupsResponse { selection: string[] | null, groups: MedalGroup[] }

function show(data: GroupsResponse | null) {
  groups.value = data?.groups ?? []
  selection.value = data?.selection ?? null
}

/** Loaded on the first opening only: a season card stays light. */
async function onToggle(event: Event) {
  if ((event.target as HTMLDetailsElement).open && groups.value === null) {
    show(await api.get<GroupsResponse>(`/admin/medals/seasons/${props.season}/groups`))
  }
}

async function save(groups: string[] | null) {
  saving.value = true
  try {
    show(await api.put<GroupsResponse>(`/admin/medals/seasons/${props.season}/groups/selection`, { groups }))
    toast.add({ title: t('common.success'), description: t('medals.groups_saved'), color: 'success', duration: 2500 })
  } catch {
    toast.add({ title: t('common.error'), description: t('medals.save_error'), color: 'error' })
  } finally {
    saving.value = false
  }
}
</script>
