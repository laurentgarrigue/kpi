<script setup lang="ts">
import type { DirectFollowOutcome, DirectFollowResponse } from '~/types/directOverlay'

/**
 * Chains the matches of this console on the channel it has on air (FEATURE_DIRECT_OVERLAY.md § 3bis). Mounted by the
 * console whatever its view; the server decides, this component only asks the operator when it must.
 */
const props = defineProps<{ matchId: number }>()

const { t } = useI18n()
const api = useApi()
const toast = useToast()
const { followed, remember } = useDirectOverlayFollow()

/** Reason to ask the operator, null when there is nothing to confirm. */
const toConfirm = ref<Extract<DirectFollowOutcome, 'confirm_running' | 'confirm_pitch'> | null>(null)

const follow = async (force = false) => {
  toConfirm.value = null
  const from = followed.value
  const matchId = props.matchId
  if (!from || from.matchId === matchId) return

  let outcome: DirectFollowOutcome
  try {
    ({ outcome } = await api.post<DirectFollowResponse>(
      `/admin/scoring/direct/${encodeURIComponent(from.channel)}/follow`,
      { from: from.matchId, matchId, force },
    ))
  } catch {
    return // handled by useApi; the channel keeps its match
  }

  if (outcome === 'sent') {
    remember({ channel: from.channel, matchId })
    toast.add({ title: t('scoring.direct.followed', { channel: from.channel }), color: 'success' })
  } else if (outcome === 'stopped') {
    remember(null)
    toast.add({ title: t('scoring.direct.follow_stopped', { channel: from.channel }), color: 'info' })
  } else if (outcome !== 'ended') {
    toConfirm.value = outcome
  }
}

watch(() => props.matchId, () => follow(), { immediate: true })
</script>

<template>
  <AdminConfirmModal
    :open="toConfirm !== null"
    variant="warning"
    :title="t('scoring.direct.follow_title')"
    :message="toConfirm ? t('scoring.direct.' + toConfirm, { channel: followed?.channel ?? '' }) : ''"
    :confirm-text="t('scoring.direct.send')"
    :cancel-text="t('scoring.direct.keep')"
    @confirm="follow(true)"
    @close="toConfirm = null"
  />
</template>
