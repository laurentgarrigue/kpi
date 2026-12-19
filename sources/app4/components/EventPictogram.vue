<script setup lang="ts">
import { EVENT_ICON } from '~/utils/eventPictogram'

// Pictogram of the events (FEATURE_EVENT_PICTOGRAM.md, copy of kpi-layer's): decorative, always beside the event
// name or the word « Event » (EVI-13). Size and colour come from the caller's classes. Not to be confused with
// scoring/EventIcon.vue, the marker of the match events (goals, cards).
</script>

<template>
  <UIcon :name="EVENT_ICON" class="shrink-0" aria-hidden="true" data-event-icon />
</template>
