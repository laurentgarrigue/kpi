<script setup lang="ts">
import type { StartersOptions, StartersScope } from '~/types/games'

/** « Init titulaires »: choice of the scope whose score sheets receive the team compositions. */
const props = defineProps<{ open: boolean, options: StartersOptions, loading?: boolean }>()
const emit = defineEmits<{ close: [], confirm: [scope: StartersScope, value: string] }>()

const SCOPES: StartersScope[] = ['team', 'journee', 'competition']

const { t } = useI18n()
const scope = ref<StartersScope>('team')
const value = ref('')
const choices = computed(() => props.options[scope.value])

const selectFirst = () => { value.value = choices.value[0]?.value ?? '' }
watch(() => props.open, (open) => {
  if (!open) return
  scope.value = 'team'
  selectFirst()
})
watch(scope, selectFirst)
// The choices may arrive after the window is opened
watch(choices, () => { if (!choices.value.some(o => o.value === value.value)) selectFirst() })

const submit = () => { if (value.value) emit('confirm', scope.value, value.value) }
</script>

<template>
  <AdminModal :open="open" :title="t('games.init_starters.title')" @close="emit('close')">
    <form class="space-y-4" data-testid="starters-form" @submit.prevent="submit">
      <p class="text-sm">{{ t('games.init_starters.description') }}</p>
      <p class="text-sm font-medium text-warning-700 dark:text-warning-300">{{ t('games.init_starters.limit') }}</p>
      <fieldset class="space-y-1">
        <legend class="block text-sm font-medium mb-1">{{ t('games.init_starters.scope') }}</legend>
        <label v-for="item in SCOPES" :key="item" class="flex items-center gap-2 text-sm">
          <input v-model="scope" type="radio" name="starters-scope" :value="item">
          {{ t(`games.init_starters.scope_${item}`) }}
        </label>
      </fieldset>
      <select v-model="value" class="w-full rounded border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 px-2 py-1.5 text-sm" :aria-label="t('games.init_starters.scope')">
        <option v-for="o in choices" :key="o.value" :value="o.value">{{ o.label }}</option>
      </select>
      <div class="flex justify-end gap-2">
        <button type="button" class="px-3 py-1.5 rounded border border-header-300 dark:border-header-700 text-sm" @click="emit('close')">{{ t('common.cancel') }}</button>
        <button type="submit" class="px-3 py-1.5 rounded bg-primary-600 text-white text-sm disabled:opacity-50" :disabled="!value || loading">{{ t('common.confirm') }}</button>
      </div>
    </form>
  </AdminModal>
</template>
