<script setup lang="ts">
/**
 * « Dev » / « Préprod » badge next to the site name, hidden in production (same look as app4's header).
 */
const appEnv = computed(() => useRuntimeConfig().public.appEnv)
const isPreprod = computed(() => appEnv.value === 'preprod')
</script>

<template>
  <span
    v-if="appEnv !== 'production'"
    class="pointer-events-none select-none -rotate-12 rounded px-2 py-0.5 text-xs font-black uppercase leading-none tracking-widest shadow"
    :class="isPreprod ? 'bg-preprod text-white' : 'bg-yellow-400 text-black'"
    data-testid="env-badge"
  >
    {{ isPreprod ? 'Préprod' : 'Dev' }}
  </span>
</template>
