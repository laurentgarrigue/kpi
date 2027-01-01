<script setup lang="ts">
import type { DirectChannelState, DirectOnAir } from '~/types/directOverlay'

/**
 * « Incrustation directe » block of the Paramètres view (FEATURE_DIRECT_OVERLAY.md § 5): puts the loaded match on
 * air on a channel, without event, worker nor token. Self-contained: it owns its API calls.
 */
const props = defineProps<{ matchId: number }>()

const { t, locale } = useI18n()
const api = useApi()
const toast = useToast()
const config = useRuntimeConfig()
const { followed, remember } = useDirectOverlayFollow()

const PREVIEW_BACKGROUND = 'magenta'
const HTTP_CONFLICT = 409

/** Channel being typed, and the one `onAir` was read for. */
const channel = ref('')
const loadedChannel = ref('')
const onAir = ref<DirectOnAir | null>(null)
/** Match that would be replaced, waiting for a confirmation. */
const toReplace = ref<DirectOnAir | null>(null)
const busy = ref(false)

const isThisMatch = computed(() => onAir.value?.matchId === props.matchId)
const typed = computed(() => channel.value.trim())

const apply = (state: DirectChannelState) => {
  channel.value = state.channel
  loadedChannel.value = state.channel
  onAir.value = state.onAir
}

/** Runs one call at a time; useApi has already shown the error. */
const run = async (call: () => Promise<DirectChannelState>) => {
  busy.value = true
  try {
    apply(await call())
  } catch { /* handled by useApi */ } finally {
    busy.value = false
  }
}

const endpoint = (name: string) => `/admin/scoring/direct/${encodeURIComponent(name)}`

const load = () => run(() => api.get<DirectChannelState>(`/admin/scoring/direct/match/${props.matchId}`))
watch(() => props.matchId, load, { immediate: true })
// The follower has just put this match on air by itself.
watch(followed, (follow) => { if (follow?.matchId === props.matchId && !isThisMatch.value) void load() })

const readChannel = () => {
  if (typed.value && typed.value !== loadedChannel.value) return run(() => api.get<DirectChannelState>(endpoint(typed.value)))
}

const send = async (force = false) => {
  toReplace.value = null
  busy.value = true
  try {
    apply(await api.put<DirectChannelState>(endpoint(typed.value), { matchId: props.matchId, force }, [HTTP_CONFLICT]))
    remember({ channel: loadedChannel.value, matchId: props.matchId })
    toast.add({ title: t('scoring.direct.sent'), color: 'success' })
  } catch (error) {
    // 409: another match, not ended, is on air — name it and ask.
    const conflict = error as Partial<DirectChannelState>
    if (conflict.onAir && conflict.channel) {
      apply(conflict as DirectChannelState)
      toReplace.value = conflict.onAir
    }
  } finally {
    busy.value = false
  }
}

/** Names the match seen on screen: one sent meanwhile by another table stays on air. */
const stop = async () => {
  await run(() => api.del<DirectChannelState>(`${endpoint(loadedChannel.value)}?matchId=${onAir.value?.matchId}`))
  if (!onAir.value && followed.value?.channel === loadedChannel.value) remember(null)
}

const hour = (date: string) => new Date(date).toLocaleTimeString(locale.value, { hour: '2-digit', minute: '2-digit' })
const isFollowed = computed(() => onAir.value !== null && followed.value?.channel === loadedChannel.value && followed.value.matchId === onAir.value.matchId)

const describe = (match: DirectOnAir) => t('scoring.direct.match', {
  number: match.numero ?? match.matchId,
  teamA: match.equipeA ?? 'A',
  teamB: match.equipeB ?? 'B',
  time: hour(match.sentAt),
})

const status = computed(() => {
  if (!onAir.value) return t('scoring.direct.nothing')
  return isThisMatch.value ? t('scoring.direct.this_match') : t('scoring.direct.other_match', { match: describe(onAir.value) })
})

const link = (background?: string) =>
  directOverlayUrl(window.location.origin, String(config.public.baseUrl ?? ''), loadedChannel.value, background)

const open = () => window.open(link(PREVIEW_BACKGROUND), '_blank', 'noopener')

const copy = async () => {
  try {
    await navigator.clipboard.writeText(link())
    toast.add({ title: t('tv.overlays.copied'), color: 'success' })
  } catch {
    toast.add({ title: t('common.error'), color: 'error' })
  }
}
</script>

<template>
  <section class="rounded-xl border border-header-200 dark:border-header-700 p-4 space-y-3" data-testid="direct-overlay">
    <div class="flex items-center gap-2">
      <h2 class="text-xl">{{ t('scoring.direct.title') }}</h2>
      <RightsBadge perm="scoring.directOverlay" />
    </div>

    <UFormField :label="t('scoring.direct.channel')" :help="t('scoring.direct.channel_hint')" name="direct-channel" size="sm">
      <UInput id="direct-channel" v-model="channel" size="sm" class="w-full" :maxlength="100" @change="readChannel" />
    </UFormField>

    <p class="text-sm" role="status" data-testid="direct-status">
      <UBadge :color="onAir ? 'error' : 'neutral'" variant="soft">{{ status }}</UBadge>
    </p>

    <p v-if="isFollowed && onAir" class="text-sm text-header-600 dark:text-header-300" data-testid="direct-followed">
      {{ t('scoring.direct.follow_hint', { time: hour(onAir.expiresAt) }) }}
    </p>

    <div class="grid grid-cols-2 gap-2">
      <UButton
        block size="sm" icon="i-heroicons-signal" data-testid="direct-send"
        :disabled="busy || !typed || (isThisMatch && typed === loadedChannel)"
        @click="send()"
      >{{ t('scoring.direct.send') }}</UButton>
      <UButton
        block size="sm" color="error" variant="soft" icon="i-heroicons-stop" data-testid="direct-stop"
        :disabled="busy || !onAir || typed !== loadedChannel"
        @click="stop"
      >{{ t('scoring.direct.stop') }}</UButton>
      <UButton
        block size="sm" variant="soft" icon="i-heroicons-arrow-top-right-on-square" data-testid="direct-open"
        :disabled="!loadedChannel || typed !== loadedChannel"
        @click="open"
      >{{ t('scoring.direct.open') }}</UButton>
      <UButton
        block size="sm" variant="soft" icon="i-heroicons-clipboard-document" data-testid="direct-copy"
        :disabled="!loadedChannel || typed !== loadedChannel"
        @click="copy"
      >{{ t('scoring.direct.copy') }}</UButton>
    </div>

    <AdminConfirmModal
      :open="toReplace !== null"
      variant="warning"
      :title="t('scoring.direct.replace_title')"
      :message="toReplace ? t('scoring.direct.replace_message', { match: describe(toReplace) }) : ''"
      :confirm-text="t('scoring.direct.replace')"
      :cancel-text="t('scoring.edit.cancel')"
      @confirm="send(true)"
      @close="toReplace = null"
    />
  </section>
</template>
