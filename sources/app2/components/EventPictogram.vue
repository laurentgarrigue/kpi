<script setup lang="ts">
// Pictogram of the events, « starred ticket » of the kpi collection (FEATURE_EVENT_PICTOGRAM.md, copy of kpi-layer's):
// decorative, always beside the event name or the word « Event » (EVI-13). Size and colour come from the caller.
const EVENT_ICON = 'kpi:event'
</script>

<template>
  <UIcon :name="EVENT_ICON" class="shrink-0" aria-hidden="true" data-event-icon />
</template>
