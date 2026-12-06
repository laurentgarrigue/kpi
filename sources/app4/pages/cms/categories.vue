<script setup lang="ts">
import type { CmsManagedCategory } from '~/types/cms'
import { validationErrors } from '~/utils/cms'

// Categories of the news (PAGE_CMS.md § 2.1, ADM-CMS-33): profile 1 adds, renames, orders and deletes (when unused).
definePageMeta({ layout: 'admin', middleware: ['auth', 'editorial'], editorialSuperAdmin: true })

const { t } = useI18n()
const toast = useToast()
const cms = useCmsApi()
const categories = ref<CmsManagedCategory[]>([])
const draft = ref({ label_fr: '', label_en: '', slug: '' })
const errors = ref<Record<string, string>>({})
const rowErrors = ref<Record<number, Record<string, string>>>({})
const toDelete = ref<CmsManagedCategory | null>(null)

const errorText = (code?: string) => (code ? t(`cms.errors.${code}`) : undefined)

async function load() {
  categories.value = await cms.managedCategories()
}

async function add() {
  errors.value = {}
  try {
    await cms.createCategory(draft.value)
    draft.value = { label_fr: '', label_en: '', slug: '' }
    toast.add({ title: t('cms.category_admin.added'), color: 'success', duration: 2000 })
    await load()
  } catch (failure) {
    errors.value = validationErrors(failure)
  }
}

async function save(category: CmsManagedCategory) {
  rowErrors.value = { ...rowErrors.value, [category.id]: {} }
  try {
    await cms.updateCategory(category.id, { label_fr: category.label_fr, label_en: category.label_en })
    toast.add({ title: t('cms.category_admin.saved'), color: 'success', duration: 2000 })
  } catch (failure) {
    rowErrors.value = { ...rowErrors.value, [category.id]: validationErrors(failure) }
  }
}

async function move(index: number, offset: -1 | 1) {
  const ids = categories.value.map(category => category.id)
  const [moved] = ids.splice(index, 1)
  ids.splice(index + offset, 0, moved!)
  categories.value = await cms.reorderCategories(ids)
}

async function remove() {
  const category = toDelete.value
  toDelete.value = null
  if (!category) return
  try {
    await cms.deleteCategory(category.id)
    toast.add({ title: t('cms.category_admin.deleted'), color: 'success', duration: 2000 })
  } catch {
    toast.add({ title: t('cms.category_admin.in_use'), color: 'error' })
  }
  await load()
}

onMounted(load)
</script>

<template>
  <div class="space-y-4">
    <h1 class="text-2xl font-bold text-header-900 dark:text-header-50">{{ t('cms.category_admin.title') }}</h1>
    <p class="text-sm text-header-600 dark:text-header-300">{{ t('cms.category_admin.help') }}</p>

    <form class="flex flex-wrap items-start gap-2 rounded-lg bg-white dark:bg-header-900 p-3 shadow" data-testid="category-add" @submit.prevent="add">
      <UFormField :label="t('cms.category_admin.label_fr')" required :error="errorText(errors.label_fr)">
        <UInput v-model="draft.label_fr" class="w-64" />
      </UFormField>
      <UFormField :label="t('cms.category_admin.label_en')" :error="errorText(errors.label_en)">
        <UInput v-model="draft.label_en" class="w-64" />
      </UFormField>
      <UFormField :label="t('cms.category_admin.slug')" :help="t('cms.category_admin.slug_help')" :error="errorText(errors.slug)" class="max-w-80">
        <UInput v-model="draft.slug" class="w-64 font-mono" />
      </UFormField>
      <UButton type="submit" icon="heroicons:plus" class="mt-6">{{ t('cms.category_admin.add') }}</UButton>
    </form>

    <div class="overflow-x-auto rounded-lg bg-white dark:bg-header-900 shadow">
      <table class="min-w-full divide-y divide-header-200 dark:divide-header-700 text-sm">
        <thead class="bg-header-50 dark:bg-header-900">
          <tr>
            <th class="px-3 py-2 text-left">{{ t('cms.category_admin.order') }}</th>
            <th class="px-3 py-2 text-left">{{ t('cms.category_admin.label_fr') }}</th>
            <th class="px-3 py-2 text-left">{{ t('cms.category_admin.label_en') }}</th>
            <th class="px-3 py-2 text-left">{{ t('cms.category_admin.slug') }}</th>
            <th class="px-3 py-2 text-right">{{ t('cms.category_admin.articles') }}</th>
            <th class="px-3 py-2"><span class="sr-only">{{ t('common.actions') }}</span></th>
          </tr>
        </thead>
        <tbody class="divide-y divide-header-200 dark:divide-header-700">
          <tr v-for="(category, index) in categories" :key="category.id" data-testid="category-row">
            <td class="whitespace-nowrap px-3 py-2">
              <UButton size="xs" variant="ghost" icon="heroicons:arrow-up" :disabled="index === 0" :aria-label="t('cms.category_admin.move_up', { label: category.label_fr })" @click="move(index, -1)" />
              <UButton size="xs" variant="ghost" icon="heroicons:arrow-down" :disabled="index === categories.length - 1" :aria-label="t('cms.category_admin.move_down', { label: category.label_fr })" @click="move(index, 1)" />
            </td>
            <td class="px-3 py-2">
              <UFormField :error="errorText(rowErrors[category.id]?.label_fr)"><UInput v-model="category.label_fr" class="w-full min-w-48" /></UFormField>
            </td>
            <td class="px-3 py-2">
              <UFormField :error="errorText(rowErrors[category.id]?.label_en)"><UInput v-model="category.label_en" class="w-full min-w-48" /></UFormField>
            </td>
            <td class="px-3 py-2 font-mono text-sm">{{ category.slug }}</td>
            <td class="px-3 py-2 text-right tabular-nums">{{ category.articles }}</td>
            <td class="whitespace-nowrap px-3 py-2 text-right">
              <UButton size="sm" variant="outline" @click="save(category)">{{ t('common.save') }}</UButton>
              <UButton
                size="sm"
                variant="ghost"
                color="error"
                icon="heroicons:trash"
                :disabled="category.articles > 0"
                :title="category.articles > 0 ? t('cms.category_admin.in_use') : undefined"
                :aria-label="t('common.delete')"
                @click="toDelete = category"
              />
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <AdminConfirmModal
      :open="toDelete !== null"
      :title="t('common.delete')"
      :message="t('cms.category_admin.delete_confirm', { label: toDelete?.label_fr ?? '' })"
      @close="toDelete = null"
      @confirm="remove"
    />
  </div>
</template>
