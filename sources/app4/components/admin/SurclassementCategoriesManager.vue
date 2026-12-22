<script setup lang="ts">
import type { SurclassementCategory } from '~/utils/surclassementCategories'

/**
 * Administration of the waiver categories (profile 1, PAGE_SURCLASSEMENTS.md § 6): add, rename, first season,
 * enable / disable, delete an unused one (api2 refuses to delete a used category).
 */
const props = defineProps<{ categories: SurclassementCategory[] }>()
const emit = defineEmits<{ changed: [] }>()

const ENDPOINT = '/admin/surclassements/categories'
const FIELD_CLASS = 'rounded border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 px-2 py-1 text-sm'

const { t } = useI18n()
const api = useApi()
const workContext = useWorkContextStore()

const open = ref(false)
const busy = ref(false)
const drafts = ref<SurclassementCategory[]>([])
const added = reactive({ libelle: '', saisonDebut: workContext.season })

watch(() => props.categories, categories => drafts.value = categories.map(category => ({ ...category })), { immediate: true })

/** useApi already reports the API's refusal (duplicate label, used category) to the user. */
async function run(fn: () => Promise<unknown>) {
  busy.value = true
  try {
    await fn()
    emit('changed')
  }
  finally {
    busy.value = false
  }
}

const save = ({ id, libelle, saisonDebut, active }: SurclassementCategory) =>
  run(() => api.put(`${ENDPOINT}/${id}`, { libelle, saisonDebut, active }))
const remove = (id: number) => run(() => api.del(`${ENDPOINT}/${id}`))
const add = () => run(async () => {
  await api.post(ENDPOINT, { ...added })
  added.libelle = ''
})
</script>

<template>
  <section class="mt-6">
    <button type="button" class="text-sm font-semibold inline-flex items-center gap-1" :aria-expanded="open" @click="open = !open">
      <UIcon :name="open ? 'heroicons:chevron-down' : 'heroicons:chevron-right'" class="w-4 h-4" />
      {{ t('surclassements.category.manage') }}
    </button>
    <template v-if="open">
      <ul class="mt-2 space-y-1">
        <li v-for="category in drafts" :key="category.id" class="flex flex-wrap items-center gap-2 text-sm">
          <input v-model="category.libelle" type="text" maxlength="30" :aria-label="t('surclassements.category.label')" :class="FIELD_CLASS">
          <label>
            {{ t('surclassements.category.from') }}
            <input v-model="category.saisonDebut" inputmode="numeric" maxlength="4" class="ml-1 w-20" :class="FIELD_CLASS">
          </label>
          <label><input v-model="category.active" type="checkbox" class="mr-1">{{ t('surclassements.category.active') }}</label>
          <button type="button" data-save :disabled="busy" class="text-primary-700 dark:text-primary-300 hover:underline" @click="save(category)">{{ t('common.save') }}</button>
          <button type="button" data-delete :disabled="busy" class="text-danger-600 dark:text-danger-300 hover:underline" @click="remove(category.id)">{{ t('common.delete') }}</button>
        </li>
      </ul>
      <form class="mt-2 flex flex-wrap items-center gap-2 text-sm" @submit.prevent="add">
        <input v-model="added.libelle" type="text" maxlength="30" required :placeholder="t('surclassements.category.label')" :class="FIELD_CLASS">
        <input v-model="added.saisonDebut" inputmode="numeric" maxlength="4" required :aria-label="t('surclassements.category.from')" class="w-20" :class="FIELD_CLASS">
        <button type="submit" :disabled="busy" class="rounded bg-primary-600 px-3 py-1 text-white hover:bg-primary-700">{{ t('athletes.surclassements.add') }}</button>
      </form>
    </template>
  </section>
</template>
