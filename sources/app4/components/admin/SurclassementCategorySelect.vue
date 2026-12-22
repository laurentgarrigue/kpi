<script setup lang="ts">
import { offeredCategories } from '~/utils/surclassementCategories'
import type { SurclassementCategory } from '~/utils/surclassementCategories'

/** Choice of the waiver category of a request, among those offered for its season (PAGE_SURCLASSEMENTS.md § 6). */
interface Props {
  categories: SurclassementCategory[]
  season: string
  modelValue: number | null
  disabled?: boolean
}

const props = defineProps<Props>()
const emit = defineEmits<{ 'update:modelValue': [id: number] }>()

const { t } = useI18n()

const offered = computed(() => offeredCategories(props.categories, props.season, props.modelValue))
</script>

<template>
  <select
    data-category
    :value="modelValue ?? ''"
    :disabled="disabled"
    :aria-label="t('surclassements.category.label')"
    class="rounded border border-header-300 dark:border-header-600 bg-white dark:bg-header-800 px-1 py-0.5 text-sm"
    @change="emit('update:modelValue', Number(($event.target as HTMLSelectElement).value))"
  >
    <option value="" disabled>{{ t('surclassements.category.choose') }}</option>
    <option v-for="category in offered" :key="category.id" :value="category.id">{{ category.libelle }}</option>
  </select>
</template>
