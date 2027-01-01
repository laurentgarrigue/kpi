<script setup lang="ts">
import type { ActiveDirectChannel, DirectOverlaysResponse, OverlaySettingsPayload } from '~/types/overlaySettings'

/**
 * Direct overlays in TV → Incrustations (FEATURE_DIRECT_OVERLAY.md § 5bis): control of the channels on air, and their
 * options. Needs no event. Matches are sent from the scoring console only.
 */
const { t, locale } = useI18n()
const api = useApi()
const toast = useToast()
const config = useRuntimeConfig()

const ENDPOINT = '/admin/scoring/direct'

const data = ref<DirectOverlaysResponse | null>(null)
const scope = ref('')
const busy = ref(false)
const toStop = ref<ActiveDirectChannel | null>(null)

/** Runs one call at a time, then reads everything again; useApi has already shown the error. */
const run = async (call?: () => Promise<unknown>) => {
  busy.value = true
  try {
    await call?.()
    data.value = await api.get<DirectOverlaysResponse>(ENDPOINT)
  } catch { /* handled by useApi */ } finally {
    busy.value = false
  }
}
onMounted(() => run())

const save = (payload: OverlaySettingsPayload) => run(async () => {
  await api.put(ENDPOINT, payload)
  toast.add({ title: t('tv.overlays.settings_saved'), color: 'success' })
})

const stop = () => {
  const target = toStop.value
  toStop.value = null
  // Names the match seen on screen: one sent meanwhile by a table stays on air.
  if (target) return run(() => api.del(`${ENDPOINT}/${encodeURIComponent(target.channel)}?matchId=${target.onAir.matchId}`))
}

const matchLabel = ({ onAir }: ActiveDirectChannel) =>
  `${onAir.numero ?? onAir.matchId} · ${onAir.equipeA ?? 'A'} - ${onAir.equipeB ?? 'B'}`

const link = (channel: string) => directOverlayUrl(window.location.origin, String(config.public.baseUrl ?? ''), channel)

/** As configured below: no preview background here, it would hide the chosen one. */
const open = (channel: string) => window.open(link(channel), '_blank', 'noopener')

const copy = async (channel: string) => {
  try {
    await navigator.clipboard.writeText(link(channel))
    toast.add({ title: t('tv.overlays.copied'), color: 'success' })
  } catch {
    toast.add({ title: t('common.error'), color: 'error' })
  }
}
</script>

<template>
  <section class="space-y-6" data-testid="direct-overlays">
    <div>
      <div class="flex items-center gap-2">
        <h2 class="text-xl font-semibold">{{ t('tv.direct.title') }}</h2>
        <RightsBadge perm="scoring.directOverlay" />
      </div>
      <p class="text-sm text-header-600 dark:text-header-300">{{ t('tv.direct.hint') }}</p>
    </div>

    <div>
      <div class="flex items-center gap-2 mb-2">
        <h3 class="font-semibold">{{ t('tv.direct.active') }}</h3>
        <UButton size="sm" variant="ghost" icon="i-heroicons-arrow-path" :loading="busy" data-testid="direct-refresh" @click="run()">
          {{ t('tv.direct.refresh') }}
        </UButton>
      </div>
      <div v-if="data?.active.length" class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead class="text-header-600 dark:text-header-300">
            <tr>
              <th class="text-left">{{ t('scoring.direct.channel') }}</th>
              <th class="text-left">{{ t('tv.direct.match') }}</th>
              <th class="text-left">{{ t('tv.direct.status') }}</th>
              <th class="text-left">{{ t('tv.direct.sent') }}</th>
              <th class="text-left">{{ t('tv.direct.expires') }}</th>
              <th />
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in data.active" :key="row.channel" class="border-t border-header-100 dark:border-header-700" data-testid="direct-active">
              <td class="py-1 pr-3 font-medium">{{ row.channel }}</td>
              <td class="py-1 pr-3">{{ matchLabel(row) }}</td>
              <td class="py-1 pr-3">
                <UBadge :color="row.onAir.statut === 'ON' ? 'error' : 'neutral'" variant="soft">{{ t('tv.direct.statuses.' + row.onAir.statut) }}</UBadge>
              </td>
              <td class="py-1 pr-3">{{ shortTime(row.onAir.sentAt, locale) }} ({{ row.sentBy }})</td>
              <td class="py-1 pr-3">{{ shortTime(row.onAir.expiresAt, locale) }}</td>
              <td class="py-1 text-right whitespace-nowrap space-x-1">
                <UButton size="sm" variant="ghost" icon="i-heroicons-arrow-top-right-on-square" data-testid="direct-open" @click="open(row.channel)">{{ t('tv.direct.open') }}</UButton>
                <UButton size="sm" variant="ghost" icon="i-heroicons-clipboard" @click="copy(row.channel)">{{ t('scoring.direct.copy') }}</UButton>
                <UButton size="sm" variant="ghost" icon="i-heroicons-cog-6-tooth" data-testid="direct-configure" @click="scope = row.channel">{{ t('tv.direct.configure') }}</UButton>
                <UButton size="sm" color="error" variant="ghost" icon="i-heroicons-stop" data-testid="direct-stop" @click="toStop = row">{{ t('scoring.direct.stop') }}</UButton>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-else-if="data" class="text-sm text-header-600 dark:text-header-300">{{ t('tv.direct.none') }}</p>
    </div>

    <div v-if="data">
      <h3 class="font-semibold mb-1">{{ t('tv.direct.settings') }}</h3>
      <p class="text-sm text-header-600 dark:text-header-300 mb-3">{{ t('tv.direct.settings_hint') }}</p>
      <TvOverlaySettingsForm
        v-model:scope="scope"
        :data="data"
        :scopes="data.channels"
        :general-label="t('tv.direct.all_channels')"
        :saving="busy"
        @save="save"
      />
    </div>

    <AdminConfirmModal
      :open="toStop !== null"
      :title="t('tv.direct.stop_title')"
      :message="toStop ? t('tv.direct.stop_message', { channel: toStop.channel, match: matchLabel(toStop) }) : ''"
      :confirm-text="t('scoring.direct.stop')"
      :cancel-text="t('common.cancel')"
      @confirm="stop"
      @close="toStop = null"
    />
  </section>
</template>
