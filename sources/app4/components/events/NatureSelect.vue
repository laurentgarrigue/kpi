<script setup lang="ts">
import { UNCONFIRMED_NATURE, type EventNatureOption } from '~/utils/eventNature'

// Nature d'un événement dans son formulaire (FEATURE_EVENT_NATURE.md NAT-07) : « Non confirmée » rappelle la proposition
const props = defineProps<{ options: EventNatureOption[], proposed: string | null }>()
const model = defineModel<string>({ required: true })
const { t } = useI18n()

const unconfirmedLabel = computed(() => {
  const proposal = props.options.find(option => option.code === props.proposed)?.label
  return proposal ? t('events.nature.unconfirmed_with_proposal', { nature: proposal }) : t('events.nature.unconfirmed')
})
</script>

<template>
  <div>
    <label for="event-nature" class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">
      {{ t('events.nature.label') }}
    </label>
    <select
      id="event-nature"
      v-model="model"
      data-testid="event-nature-select"
      class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
    >
      <option :value="UNCONFIRMED_NATURE">{{ unconfirmedLabel }}</option>
      <option v-for="option in options" :key="option.code" :value="option.code">{{ option.label }}</option>
    </select>
    <p class="mt-1 text-xs text-header-500 dark:text-header-400">{{ t('events.nature.help') }}</p>
  </div>
</template>
