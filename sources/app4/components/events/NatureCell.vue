<script setup lang="ts">
import { natureDisplay, type EventNatureFields, type EventNatureOption } from '~/utils/eventNature'

// Colonne « Nature » de la page Événements (FEATURE_EVENT_NATURE.md NAT-07)
const props = defineProps<{ event: EventNatureFields, options: EventNatureOption[] }>()
const { t } = useI18n()
const display = computed(() => natureDisplay(props.event, props.options))
</script>

<template>
  <span v-if="!display" class="text-header-400">-</span>
  <span v-else-if="display.proposed" class="italic text-header-500 dark:text-header-400" data-testid="event-nature-proposed">
    {{ display.label }} <span class="text-xs">({{ t('events.nature.proposed') }})</span>
  </span>
  <span v-else data-testid="event-nature-confirmed">{{ display.label }}</span>
</template>
