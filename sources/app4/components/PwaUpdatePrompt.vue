<script setup lang="ts">
/**
 * Bandeau « une nouvelle version est disponible » — `DOC/specs/PWA_AUTO_UPDATE.md` §5.5.
 *
 * Le service worker installé attend : rien ne bascule avant le clic sur « Recharger »,
 * pour ne jamais interrompre une saisie en cours (console de scoring). Le bandeau est
 * non bloquant, mais il reste affiché tant que la mise à jour n'est pas appliquée.
 * Fond bleu plein + texte blanc dans les deux thèmes (comme app2) : il doit ressortir
 * de l'interface, y compris en mode sombre.
 */
const { needRefresh, updateApp } = usePwa()

const reloading = ref(false)

const reload = async () => {
  reloading.value = true
  await updateApp()
}
</script>

<template>
  <div
    v-if="needRefresh"
    class="fixed bottom-4 left-1/2 z-[9998] flex -translate-x-1/2 items-center gap-3 rounded-lg bg-blue-600 px-4 py-2.5 text-white shadow-xl ring-1 ring-white/30"
    role="status"
    aria-live="polite"
  >
    <UIcon name="heroicons:arrow-path" class="h-5 w-5 shrink-0 text-white" />
    <span class="text-sm font-semibold">{{ $t('pwa.update_available') }}</span>
    <button
      type="button"
      :disabled="reloading"
      class="cursor-pointer rounded-md bg-white px-3 py-1.5 text-sm font-semibold text-blue-600 transition-colors hover:bg-blue-50 disabled:opacity-60"
      @click="reload"
    >
      {{ $t('pwa.reload') }}
    </button>
  </div>
</template>
