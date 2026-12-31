<script setup lang="ts">
import type { Entente, EntenteClub, EntentesResponse } from '~/types/ententes'

/**
 * Ententes between clubs of the working season (DOC/specs/PAGE_ENTENTES.md), profiles 1 and 2: declared ententes, teams
 * with players of another club, renewal of the previous season. api2 remains the judge.
 */
definePageMeta({
  layout: 'admin',
  middleware: ['auth'],
})

const ENDPOINT = '/admin/ententes'

const { t } = useI18n()
const api = useApi()
const toast = useToast()
const authStore = useAuthStore()
const workContext = useWorkContextStore()

const allowed = computed(() => authStore.can('ententes.view'))

if (!allowed.value) {
  navigateTo('/')
}

const season = computed(() => workContext.season)
const data = ref<EntentesResponse | null>(null)
const loading = ref(false)
const busy = ref(false)
const form = reactive<{ team: number | null, club: string }>({ team: null, club: '' })
const toRenew = ref<number[]>([])
const pendingRemoval = ref<{ entente: Entente, club: EntenteClub } | null>(null)

async function load() {
  if (!season.value || !allowed.value) return
  loading.value = true
  try {
    data.value = await api.get<EntentesResponse>(ENDPOINT, { season: season.value })
    toRenew.value = []
  }
  finally {
    loading.value = false
  }
}
watch(season, load, { immediate: true })
onMounted(() => workContext.initContext())

/** useApi already reports the API's message to the user. */
async function run(action: () => Promise<unknown>, success: string): Promise<boolean> {
  busy.value = true
  try {
    await action()
    toast.add({ title: success, color: 'success' })
    await load()
    return true
  }
  catch {
    return false
  }
  finally {
    busy.value = false
  }
}

const declare = (teamNumber: number, club: string) =>
  run(() => api.post(ENDPOINT, { season: season.value, teamNumber, club }), t('ententes.added'))

async function submit() {
  if (form.team && form.club && await declare(form.team, form.club)) {
    Object.assign(form, { team: null, club: '' })
  }
}

async function confirmRemoval() {
  if (!pendingRemoval.value) return
  const { entente, club } = pendingRemoval.value
  await run(() => api.del(`${ENDPOINT}/${season.value}/${entente.teamNumber}/${encodeURIComponent(club.code)}`), t('ententes.removed'))
  pendingRemoval.value = null
}

const renew = () => run(() => api.post(`${ENDPOINT}/renew`, { season: season.value, teams: toRenew.value }), t('ententes.renewed'))
</script>

<template>
  <div class="space-y-6">
    <AdminPageHeader :title="t('ententes.title')" :show-filters="false" />
    <p class="text-sm text-header-600 dark:text-header-300">{{ t('ententes.intro', { season }) }}</p>
    <p v-if="loading && !data" class="text-sm text-header-500">{{ t('common.loading') }}</p>

    <template v-if="data">
      <section data-declared class="rounded-lg bg-white p-5 shadow dark:bg-header-900">
        <h2 class="mb-3 text-lg font-bold">{{ t('ententes.declared', { season }) }} ({{ data.ententes.length }})</h2>
        <p v-if="data.ententes.length === 0" class="mb-3 text-sm text-header-500">{{ t('ententes.none') }}</p>
        <ul class="mb-4 space-y-2 text-sm">
          <li v-for="entente in data.ententes" :key="entente.teamNumber">
            <b>{{ entente.label }}</b> :
            <span v-for="club in entente.clubs" :key="club.code" class="mr-3 inline-flex items-center gap-1">
              {{ club.label }} <span class="text-header-500">{{ club.code }}</span>
              <span v-if="club.code === entente.club" class="text-header-500">({{ t('ententes.team_club') }})</span>
              <UButton v-else size="xs" variant="ghost" color="error" icon="i-heroicons-x-mark" :disabled="busy" :aria-label="t('ententes.remove', { club: club.label, team: entente.label })" @click="pendingRemoval = { entente, club }" />
            </span>
          </li>
        </ul>
        <form class="grid gap-3 md:grid-cols-[16rem_1fr_auto]" @submit.prevent="submit">
          <AdminTeamAutocomplete v-model="form.team" :placeholder="t('ententes.team_search')" />
          <AdminClubAutocomplete v-model="form.club" :placeholder="t('ententes.partner_club')" />
          <UButton type="submit" :disabled="busy || !form.team || !form.club">{{ t('common.add') }}</UButton>
        </form>
      </section>

      <section data-to-check class="rounded-lg bg-white p-5 shadow dark:bg-header-900">
        <h2 class="mb-1 text-lg font-bold">{{ t('ententes.to_check') }} ({{ data.toCheck.length }})</h2>
        <p class="mb-3 text-sm text-header-500">{{ t('ententes.to_check_help') }}</p>
        <ul class="space-y-4 text-sm">
          <li v-for="team in data.toCheck" :key="team.teamNumber">
            <b>{{ team.label }}</b> <span class="text-header-500">{{ team.club }}</span>
            <NuxtLink v-for="entry in team.entries" :key="entry.id" :to="`/presence/team/${entry.id}`" class="ml-2 font-semibold text-primary-700 underline dark:text-primary-300">{{ entry.competition }}</NuxtLink>
            <ul class="mt-1 space-y-1 pl-5">
              <li v-for="club in team.clubs" :key="club.code" class="flex flex-wrap items-center gap-2">
                <span>{{ club.label }} <span class="text-header-500">{{ club.code }}</span> : {{ club.players.map(player => player.name).join(', ') }}</span>
                <UButton size="xs" variant="outline" :disabled="busy" @click="declare(team.teamNumber, club.code)">{{ t('ententes.declare') }}</UButton>
              </li>
            </ul>
          </li>
        </ul>
      </section>

      <section v-if="data.renewable.length" data-renewable class="rounded-lg bg-white p-5 shadow dark:bg-header-900">
        <h2 class="mb-1 text-lg font-bold">{{ t('ententes.renewable', { season: Number(season) - 1 }) }}</h2>
        <p class="mb-3 text-sm text-header-500">{{ t('ententes.renewable_help') }}</p>
        <form @submit.prevent="renew">
          <label v-for="entente in data.renewable" :key="entente.teamNumber" class="mb-2 flex items-center gap-2 text-sm">
            <input v-model="toRenew" type="checkbox" :value="entente.teamNumber">
            <span><b>{{ entente.label }}</b> : {{ entente.clubs.map(club => club.label).join(', ') }}</span>
          </label>
          <UButton type="submit" :disabled="busy || toRenew.length === 0">{{ t('ententes.renew') }}</UButton>
        </form>
      </section>
    </template>

    <AdminConfirmModal
      :open="pendingRemoval !== null"
      variant="warning"
      :title="t('ententes.remove_title')"
      :message="t('ententes.remove_message', { club: pendingRemoval?.club.label ?? '', team: pendingRemoval?.entente.label ?? '' })"
      :confirm-text="t('common.delete')"
      :cancel-text="t('common.cancel')"
      :loading="busy"
      @close="pendingRemoval = null"
      @confirm="confirmRemoval"
    />
  </div>
</template>
