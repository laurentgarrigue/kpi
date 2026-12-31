<script setup lang="ts">
/**
 * Environment banner, always shown outside production and not dismissible: violet in preprod, yellow in dev.
 * When a `feature/*` branch replaces `main` on preprod (see `useExperimentalFlag`), it names the branch.
 * Same banner in app2, app3 and app4.
 */
const appEnv = computed(() => useRuntimeConfig().public.appEnv)
const isPreprod = computed(() => appEnv.value === 'preprod')
const { flag, isExperimental, hoursLeft } = useExperimentalFlag()

// Mail capture (PREPROD_MAIL_CAPTURE.md): same host in preprod; in dev, a separate project given by MAILPIT_URL.
const PREPROD_MAILPIT_PATH = '/mailpit/'
const mailpitUrl = computed(() => isPreprod.value ? PREPROD_MAILPIT_PATH : useRuntimeConfig().public.mailpitUrl)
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
      <span>🧪 {{ $t('experimental.title') }}</span>
      <span class="font-mono font-bold">{{ flag.branch }}</span>
      <span class="opacity-90">{{ $t('experimental.expires_in', { hours: hoursLeft }) }}</span>
      <span class="font-mono text-[0.65rem] opacity-75">{{ flag.sha.slice(0, 7) }}</span>
    </template>
    <span v-else>{{ isPreprod ? $t('env_banner.preprod') : $t('env_banner.dev') }}</span>
    <a
      v-if="mailpitUrl"
      :href="mailpitUrl"
      target="_blank"
      rel="noopener"
      class="ml-2 inline-flex items-center gap-1 rounded-md bg-white px-2 py-0.5 text-black hover:bg-gray-100"
      data-testid="mailpit-link"
    >
      <UIcon name="heroicons:envelope" class="h-4 w-4" />
      Mailpit
      <span class="sr-only">{{ $t('env_banner.new_tab') }}</span>
    </a>
  </div>
</template>
