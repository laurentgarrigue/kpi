<script setup lang="ts">
/**
 * GamedaysInstancesPrintModal — « Imprimer feuille d'instances » de la fenêtre « Officiels » de la page Journées
 * (PDF_GOTENBERG.md § 7.2, INST-05) : les membres du jury d'appel (fonction et nom ; 4 aux Championnats de France,
 * 3 sinon, la 4ᵉ ligne restant libre) sont proposés par api2 d'après les Désignations de la journée (INST-03),
 * modifiables, puis transmis au PDF `instances` (INST-04) ; une ligne vide n'est pas imprimée. Rien n'est
 * enregistré.
 */
import { INSTANCES_JURY_SIZE, INSTANCES_JURY_TEXT_MAX, instancesJuryQuery, type JuryMember } from '~/utils/pdf'

interface PrintedGameday { id: number, codeSaison: string, codeCompetition: string }

const props = defineProps<{ open: boolean, gameday: PrintedGameday | null }>()
const emit = defineEmits<{ close: [] }>()
const { t, locale } = useI18n()
const api = useApi()
const { openDocument } = usePdf()

const emptyJury = (): JuryMember[] => Array.from({ length: INSTANCES_JURY_SIZE }, () => ({ role: '', name: '' }))
const jury = ref<JuryMember[]>(emptyJury())
const loading = ref(false)

const documentQuery = (gameday: PrintedGameday) => ({ season: gameday.codeSaison, competition: gameday.codeCompetition, gameday: gameday.id })

const load = async (gameday: PrintedGameday) => {
  loading.value = true
  jury.value = emptyJury()
  try {
    const data = await api.get<{ jury: JuryMember[] }>('/admin/pdf/instances/appeal-jury', {
      ...documentQuery(gameday),
      lang: locale.value === 'en' ? 'en' : 'fr',
    })
    jury.value = emptyJury().map((member, index) => data.jury[index] ?? member)
  } catch {
    // useApi affiche déjà l'erreur : le formulaire reste vide, à remplir
  } finally {
    loading.value = false
  }
}

watch(() => [props.open, props.gameday] as const, ([open, gameday]) => {
  if (open && gameday) void load(gameday)
}, { immediate: true })

const print = () => {
  if (!props.gameday) return
  void openDocument('instances', { ...documentQuery(props.gameday), ...instancesJuryQuery(jury.value) })
  emit('close')
}
</script>

<template>
  <AdminModal :open="open" :title="t('gamedays.instances_print.title')" max-width="2xl" @close="emit('close')">
    <form class="space-y-4" @submit.prevent="print">
      <p class="text-sm text-header-700 dark:text-header-300">{{ t('gamedays.instances_print.help') }}</p>
      <table class="min-w-full text-sm">
        <thead>
          <tr>
            <th class="px-2 py-1 text-left font-medium">{{ t('gamedays.instances_print.role') }}</th>
            <th class="px-2 py-1 text-left font-medium">{{ t('gamedays.instances_print.name') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(member, index) in jury" :key="index">
            <td class="px-2 py-1">
              <input
                v-model="member.role"
                type="text"
                :maxlength="INSTANCES_JURY_TEXT_MAX"
                :disabled="loading"
                :aria-label="`${t('gamedays.instances_print.role')} ${index + 1}`"
                class="w-full px-3 py-2 text-sm border border-header-300 dark:border-header-700 rounded-lg bg-white dark:bg-header-900 text-header-900 dark:text-header-50 focus:ring-2 focus:ring-primary-500"
              >
            </td>
            <td class="px-2 py-1">
              <input
                v-model="member.name"
                type="text"
                :maxlength="INSTANCES_JURY_TEXT_MAX"
                :disabled="loading"
                :aria-label="`${t('gamedays.instances_print.name')} ${index + 1}`"
                class="w-full px-3 py-2 text-sm border border-header-300 dark:border-header-700 rounded-lg bg-white dark:bg-header-900 text-header-900 dark:text-header-50 focus:ring-2 focus:ring-primary-500"
              >
            </td>
          </tr>
        </tbody>
      </table>
      <div class="flex justify-end gap-2 pt-4 border-t">
        <button
          type="button"
          class="px-4 py-2 text-sm font-medium text-header-900 dark:text-header-50 bg-white dark:bg-header-900 border border-header-300 dark:border-header-700 rounded-lg hover:bg-header-50 dark:hover:bg-header-800"
          @click="emit('close')"
        >
          {{ t('common.cancel') }}
        </button>
        <button
          type="submit"
          :disabled="loading"
          class="px-4 py-2 text-sm font-medium text-white bg-primary-600 rounded-lg hover:bg-primary-700 disabled:opacity-50"
        >
          <UIcon name="heroicons:printer" class="w-5 h-5 inline mr-1" />
          {{ t('gamedays.instances_print.print') }}
        </button>
      </div>
    </form>
  </AdminModal>
</template>
