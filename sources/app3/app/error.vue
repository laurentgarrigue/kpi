<script setup lang="ts">
import type { NuxtError } from '#app'

// Error page inside the site template, without technical details (SITE_LAYOUT.md § 2.5, LAY-07).
const props = defineProps<{ error: NuxtError }>()
const { t } = useI18n()
const localePath = useLocalePath()

const notFound = computed(() => props.error.statusCode === 404)
// 410: legacy tools replaced by app4, answered by the legacy-paths middleware (SITE_REDIRECTS.md § 5.2).
const gone = computed(() => props.error.statusCode === 410)
useSiteSeo()
const messageKey = computed(() => (notFound.value ? 'notFound' : gone.value ? 'gone' : 'generic'))
const titleKey = computed(() => `error.${messageKey.value}Title`)
useSeoMeta({ title: () => t(titleKey.value) })

// Audience: a 404 feeds Matomo's « Pages not found » report, other errors are counted as events (FEATURE_ANALYTICS.md § 5.3).
const { trackNotFound, trackEvent } = useMatomo()
onMounted(() => {
  if (notFound.value) {
    trackNotFound()
  }
  else {
    trackEvent({ category: 'Erreur', action: String(props.error.statusCode), name: window.location.pathname })
  }
})
</script>

<template>
  <UApp>
    <NuxtLayout>
      <div class="space-y-4">
        <h1 class="text-5xl text-kpi-blue-600">{{ $t(titleKey) }}</h1>
        <p>{{ $t(`error.${messageKey}Text`) }}</p>
        <div class="flex flex-wrap gap-3">
          <UButton :to="localePath('/')">{{ $t('error.backHome') }}</UButton>
        </div>
      </div>
    </NuxtLayout>
  </UApp>
</template>
