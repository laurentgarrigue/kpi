<template>
  <div
    v-if="needRefresh"
    class="fixed bottom-20 left-1/2 z-[9998] flex w-max max-w-[calc(100%-2rem)] -translate-x-1/2 items-center gap-3 rounded-lg bg-blue-600 px-4 py-2.5 text-white shadow-xl ring-1 ring-white/30"
    role="status"
    aria-live="polite"
  >
    <UIcon name="i-heroicons-arrow-path" class="h-5 w-5 shrink-0 text-white" />
    <span class="text-sm font-semibold">{{ t('Update.Message') }}</span>
    <button
      data-test="update-now"
      type="button"
      :disabled="updating"
      class="cursor-pointer rounded-md bg-white px-3 py-1.5 text-sm font-semibold text-blue-600 transition-colors hover:bg-blue-50 disabled:opacity-60"
      @click="update"
    >
      {{ t('Update.Button') }}
    </button>
  </div>
</template>

<script setup lang="ts">
/**
 * « New version » banner — DOC/specs/PWA_AUTO_UPDATE.md §4 (twin of app4's PwaUpdatePrompt).
 *
 * Prompt-to-update: the new service worker waits; nothing switches before « reload ». The banner is not blocking
 * but stays until the update is applied. Raised above app2's footer (bottom-20).
 */
const { t } = useI18n()
const { needRefresh, updateApp } = usePwa()

const updating = ref(false)

const update = async () => {
  updating.value = true
  await updateApp()
}
</script>
