<script setup lang="ts">
const { t } = useI18n()
const workContext = useWorkContextStore()

// Initialize context on mount if not already
onMounted(() => {
  if (!workContext.initialized) {
    workContext.initContext()
  }
})
</script>

<template>
  <div v-if="workContext.hasValidContext" class="flex items-center gap-2 text-sm text-header-900 dark:text-header-300 mb-4">
    <UIcon name="i-heroicons-calendar" class="w-4 h-4" />
    <span>{{ t('context.season') }}: <strong>{{ workContext.season }}</strong></span>
    <span class="text-header-600 dark:text-header-300">|</span>
    <span class="inline-flex items-center gap-1.5"><EventPictogram v-if="workContext.selectionType === 'event'" class="w-5 h-5" />{{ workContext.contextLabel }}</span>
    <span class="text-header-600 dark:text-header-300">({{ t('context.competitions_count', { count: workContext.competitionCount }) }})</span>
    <NuxtLink to="/" class="text-primary-600 hover:underline text-sm ml-2">
      {{ t('context.change') }}
    </NuxtLink>
  </div>
  <div v-else class="flex items-center gap-2 text-sm text-warning-600 dark:text-warning-300 mb-4 bg-warning-50 dark:bg-warning-950 p-2 rounded">
    <UIcon name="i-heroicons-exclamation-triangle" class="w-4 h-4" />
    <span>{{ t('context.no_context') }}</span>
    <NuxtLink to="/" class="text-primary-600 hover:underline text-sm ml-2">
      {{ t('context.change') }}
    </NuxtLink>
  </div>
</template>
