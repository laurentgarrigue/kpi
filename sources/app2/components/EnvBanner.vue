<script setup lang="ts">
/**
 * Environment banner, always shown outside production and not dismissible: violet in preprod, yellow in dev.
 * When a `feature/*` branch replaces `main` on preprod (see `useExperimentalFlag`), it names the branch.
 * Same banner in app2, app3 and app4.
 */
const appEnv = computed(() => useRuntimeConfig().public.appEnv)
const isPreprod = computed(() => appEnv.value === 'preprod')
const { flag, isExperimental, hoursLeft } = useExperimentalFlag()
</script>

<template>
  <div
    v-if="appEnv !== 'production'"
    class="flex flex-wrap items-center justify-center gap-x-2 gap-y-1 px-3 py-1.5 text-center text-xs font-semibold sm:text-sm print:hidden"
    :class="isPreprod ? 'bg-preprod text-white' : 'bg-yellow-400 text-black'"
    role="status"
    data-testid="env-banner"
  >
    <template v-if="isExperimental && flag">
      <span>🧪 {{ $t('Experimental.Title') }}</span>
      <span class="font-mono font-bold">{{ flag.branch }}</span>
      <span class="opacity-90">{{ $t('Experimental.ExpiresIn', { hours: hoursLeft }) }}</span>
      <span class="font-mono text-[0.65rem] opacity-75">{{ flag.sha.slice(0, 7) }}</span>
    </template>
    <span v-else>{{ isPreprod ? $t('Env.Preprod') : $t('Env.Dev') }}</span>
  </div>
</template>
