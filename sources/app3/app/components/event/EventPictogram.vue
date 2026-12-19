<script setup lang="ts">
import { EVENT_ICON } from '~/utils/events'

// Pictogram of the events (FEATURE_EVENT_PICTOGRAM.md): decorative, always beside the event name or the word
// « Event » (EVI-13). Size and colour come from the caller's classes (`size-4`, text colour); never under 14 px.
</script>

<template>
  <UIcon :name="EVENT_ICON" class="shrink-0" aria-hidden="true" data-event-icon />
</template>
