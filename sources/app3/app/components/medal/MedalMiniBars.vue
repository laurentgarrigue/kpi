<script setup lang="ts">
/** A row of small bars (Moment des cartons by referee, § 13.16): heights relative to the highest of the row. */
const props = defineProps<{ values: number[], label: string }>()
const most = computed(() => Math.max(0, ...props.values))
</script>

<template>
  <span class="inline-flex h-7 items-end gap-px" role="img" :aria-label="label" :title="label" data-testid="medal-mini-bars">
    <!-- each slice on a light track, so that an empty slice still shows -->
    <span v-for="(value, index) in values" :key="index" class="flex h-full w-2 items-end rounded-t-sm bg-wash">
      <span
        class="block w-full rounded-t-sm"
        :class="index === values.length - 1 ? 'bg-kpi-gold-500' : 'bg-kpi-blue-700'"
        :style="{ height: most === 0 ? '0' : `${Math.round(100 * value / most)}%`, minHeight: value > 0 ? '2px' : '0' }"
      />
    </span>
  </span>
</template>
