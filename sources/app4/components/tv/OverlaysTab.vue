<script setup lang="ts">
import type { OverlaySettingsData, OverlaySettingsPayload } from '~/types/overlaySettings'

/**
 * "Incrustations" tab of the TV page: display tokens and chaining settings of an event
 * (PAGE_INCRUSTATION.md §7/§11bis, plan lot 4).
 *
 * Two jobs, both operational rather than technical:
 *  - **mint and revoke display tokens**, and hand out the ready-to-paste OBS URL. A token
 *    lives in a video mixer's configuration that can end up anywhere, so revocation must
 *    be one click (plan §4.4);
 *  - **set the options** (blocks, look, chaining delays), at event level or for a single
 *    pitch: see OverlaySettingsForm.
 */
const props = defineProps<{ eventId: number | null }>()

const { t } = useI18n()
const api = useApi()
const toast = useToast()
const config = useRuntimeConfig()

interface DisplayToken {
  id: number
  token: string
  pitch: string | null
  label: string | null
  expires_at: string | null
  revoked_at: string | null
  last_used_at: string | null
}
interface DisplaysResponse extends OverlaySettingsData {
  tokens: DisplayToken[]
  pitches: string[]
}

const loading = ref(false)
const tokens = ref<DisplayToken[]>([])
const settings = ref<OverlaySettingsData | null>(null)
const pitches = ref<string[]>([])

// New token form
/** A select accepts no empty value. */
const ALL_PITCHES = '__all__'
const TOKEN_DAYS = [1, 2, 3, 7, 14, 30, 90, 365]
const newToken = reactive({ pitch: ALL_PITCHES, label: '', days: 7 })
const lastCreated = ref<{ token: string, pitch: string | null } | null>(null)

const pitchItems = computed(() => [
  { label: t('tv.overlays.all_pitches'), value: ALL_PITCHES },
  ...pitches.value.map(pitch => ({ label: pitch, value: pitch }))
])
const dayItems = computed(() => TOKEN_DAYS.map(days => ({ label: t('tv.overlays.day_count', { n: days }, days), value: days })))

/** Pitch the options are set for, '' = the whole event. */
const scope = ref('')

const load = async () => {
  if (!props.eventId) return
  loading.value = true
  try {
    const res = await api.get<DisplaysResponse>(`/admin/scoring/displays/${props.eventId}`)
    tokens.value = res.tokens
    settings.value = res
    // A pitch whose matches were moved since keeps its options reachable.
    pitches.value = [...new Set([...res.pitches, ...res.settings.flatMap(row => row.pitch ?? [])])]
  } catch { /* handled by useApi */ } finally {
    loading.value = false
  }
}

watch(() => props.eventId, () => {
  scope.value = ''
  newToken.pitch = ALL_PITCHES
  void load()
}, { immediate: true })

const createToken = async () => {
  if (!props.eventId) return
  try {
    const res = await api.post<{ token: string, pitch: string | null }>(
      `/admin/scoring/displays/${props.eventId}/tokens`,
      { pitch: newToken.pitch === ALL_PITCHES ? '' : newToken.pitch, label: newToken.label, days: newToken.days }
    )
    lastCreated.value = res
    newToken.label = ''
    await load()
  } catch { /* handled by useApi */ }
}

const revokeToken = async (id: number) => {
  try {
    await api.del(`/admin/scoring/displays/tokens/${id}`)
    await load()
  } catch { /* handled by useApi */ }
}

const saveSettings = async (payload: OverlaySettingsPayload) => {
  if (!props.eventId) return
  try {
    await api.put(`/admin/scoring/displays/${props.eventId}/settings`, payload)
    toast.add({ title: t('tv.overlays.settings_saved'), color: 'success' })
    await load()
  } catch { /* handled by useApi */ }
}

const ALL_BLOCKS = 'score,clock,shotclock,penalty,next'

/**
 * Ready-to-paste OBS URL for a token. The blocks are written in it only while none are set below: what the URL says
 * wins, so a link without them follows the settings.
 */
const overlayUrl = (token: DisplayToken): string => {
  const base = String(config.public.baseUrl ?? '/admin2')
  const pitch = token.pitch ?? '1'
  const data = settings.value
  const blocksAreSet = data !== null && (storedOverlaySetting(data, pitch, 'blocks') ?? inheritedOverlaySetting(data, pitch, 'blocks')) !== null
  return `${window.location.origin}${base}/live/overlay?event=${props.eventId}&pitch=${encodeURIComponent(pitch)}`
    + `&token=${token.token}${blocksAreSet ? '' : `&blocks=${ALL_BLOCKS}`}`
}

const copy = async (text: string) => {
  try {
    await navigator.clipboard.writeText(text)
    toast.add({ title: t('tv.overlays.copied'), color: 'success' })
  } catch {
    toast.add({ title: t('common.error'), color: 'error' })
  }
}

const isActive = (token: DisplayToken): boolean =>
  token.revoked_at === null && (token.expires_at === null || new Date(token.expires_at) > new Date())
</script>

<template>
  <div v-if="!eventId" class="text-header-600 py-8 text-center">
    {{ t('tv.overlays.select_event') }}
  </div>

  <div v-else class="space-y-8">
    <h2 class="text-xl font-semibold">{{ t('tv.overlays.title') }}</h2>

    <!-- ─── Display tokens ─── -->
    <section>
      <h3 class="font-semibold mb-1">{{ t('tv.overlays.tokens_title') }}</h3>
      <p class="text-sm text-header-600 mb-3">{{ t('tv.overlays.tokens_hint') }}</p>

      <div class="flex flex-wrap items-end gap-2 mb-4">
        <div>
          <label class="block text-sm text-header-600 mb-1">{{ t('tv.overlays.pitch') }}</label>
          <USelect v-model="newToken.pitch" :items="pitchItems" size="sm" class="w-32" :aria-label="t('tv.overlays.pitch')" data-testid="token-pitch" />
        </div>
        <div>
          <label class="block text-sm text-header-600 mb-1">{{ t('tv.overlays.label') }}</label>
          <UInput v-model="newToken.label" size="sm" class="w-56" :placeholder="t('tv.overlays.label_placeholder')" />
        </div>
        <div>
          <label class="block text-sm text-header-600 mb-1">{{ t('tv.overlays.days') }}</label>
          <USelect v-model="newToken.days" :items="dayItems" size="sm" class="w-32" :aria-label="t('tv.overlays.days')" data-testid="token-days" />
        </div>
        <UButton size="sm" icon="i-heroicons-plus" @click="createToken">{{ t('tv.overlays.create_token') }}</UButton>
      </div>

      <UAlert
        v-if="lastCreated"
        color="success"
        variant="soft"
        class="mb-4"
        :title="t('tv.overlays.token_created')"
        :description="t('tv.overlays.token_created_hint')"
      />

      <div v-if="loading" class="text-sm text-header-600">…</div>
      <table v-else-if="tokens.length" class="w-full text-sm">
        <thead class="text-sm text-header-600">
          <tr>
            <th class="text-left">{{ t('tv.overlays.label') }}</th>
            <th class="text-left w-24">{{ t('tv.overlays.pitch') }}</th>
            <th class="text-left w-40">{{ t('tv.overlays.expires') }}</th>
            <th class="text-left w-40">{{ t('tv.overlays.last_used') }}</th>
            <th class="w-56" />
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="tok in tokens"
            :key="tok.id"
            class="border-t border-header-100"
            :class="isActive(tok) ? '' : 'opacity-50'"
          >
            <td class="py-1">{{ tok.label || '—' }}</td>
            <td class="py-1">{{ tok.pitch || t('tv.overlays.all_pitches') }}</td>
            <td class="py-1">
              <span v-if="tok.revoked_at" class="text-error-600">{{ t('tv.overlays.revoked') }}</span>
              <span v-else>{{ tok.expires_at || '—' }}</span>
            </td>
            <td class="py-1">{{ tok.last_used_at || '—' }}</td>
            <td class="py-1 text-right space-x-1">
              <UButton
                v-if="isActive(tok)"
                size="sm"
                variant="outline"
                icon="i-heroicons-clipboard"
                @click="copy(overlayUrl(tok))"
              >{{ t('tv.overlays.copy_url') }}</UButton>
              <UButton
                v-if="isActive(tok)"
                size="sm"
                color="error"
                variant="ghost"
                icon="i-heroicons-x-mark"
                @click="revokeToken(tok.id)"
              >{{ t('tv.overlays.revoke') }}</UButton>
            </td>
          </tr>
        </tbody>
      </table>
      <div v-else class="text-sm text-header-600">{{ t('tv.overlays.no_token') }}</div>
    </section>

    <!-- ─── Chaining settings ─── -->
    <section>
      <h3 class="font-semibold mb-1">{{ t('tv.overlays.settings_title') }}</h3>
      <p class="text-sm text-header-600 mb-3">{{ t('tv.overlays.settings_hint') }}</p>

      <TvOverlaySettingsForm
        v-if="settings"
        v-model:scope="scope"
        :data="settings"
        :scopes="pitches"
        :general-label="t('tv.overlays.whole_event')"
        :saving="loading"
        @save="saveSettings"
      />
    </section>
  </div>
</template>
