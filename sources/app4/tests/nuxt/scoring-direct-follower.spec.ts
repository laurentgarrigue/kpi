// FEATURE_DIRECT_OVERLAY.md § 3bis: the matches of a console follow on the channel it has on air.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import Follower from '../../components/scoring/DirectOverlayFollower.vue'
import { useDirectOverlayFollow } from '../../composables/useDirectOverlayFollow'
import type { DirectFollowOutcome } from '../../types/directOverlay'
import { t } from './helpers'
import { bodyButton, track } from './modal-helpers'

const api = vi.hoisted(() => ({ post: vi.fn() }))
mockNuxtImport('useApi', () => () => api)

const ON_AIR = { channel: 'bastia-1', matchId: 1 }
const NEXT = 2
const answers = (...outcomes: DirectFollowOutcome[]) => outcomes.forEach(outcome => api.post.mockResolvedValueOnce({ outcome }))
const open = async (matchId: number) => {
  track(await mountSuspended(Follower, { props: { matchId }, attachTo: document.body }))
  await flushPromises()
}
const followed = () => useDirectOverlayFollow().followed.value

beforeEach(() => {
  api.post.mockReset()
  useDirectOverlayFollow().remember(ON_AIR)
})

describe('direct overlay follower', () => {
  it('DIR-12: sends the next match on the same channel, and follows from it', async () => {
    answers('sent')
    await open(NEXT)

    expect(api.post).toHaveBeenCalledWith('/admin/scoring/direct/bastia-1/follow', { from: 1, matchId: NEXT, force: false })
    expect(followed()).toEqual({ channel: 'bastia-1', matchId: NEXT })
  })

  it('does nothing when the match on air is reopened, or when this console sent nothing', async () => {
    await open(ON_AIR.matchId)
    useDirectOverlayFollow().remember(null)
    await open(NEXT)

    expect(api.post).not.toHaveBeenCalled()
  })

  it('DIR-13: stops following a channel it no longer holds', async () => {
    answers('stopped')
    await open(NEXT)

    expect(followed()).toBeNull()
  })

  it('DIR-14: keeps the match on air when an ended one is opened', async () => {
    answers('ended')
    await open(NEXT)

    expect(followed()).toEqual(ON_AIR)
    expect(bodyButton(t('scoring.direct.send'))).toBeUndefined()
  })

  it('DIR-15: asks before taking a running match off the air', async () => {
    answers('confirm_running', 'sent')
    await open(NEXT)
    expect(followed()).toEqual(ON_AIR)

    bodyButton(t('scoring.direct.send'))?.click()
    await flushPromises()

    expect(api.post).toHaveBeenLastCalledWith('/admin/scoring/direct/bastia-1/follow', { from: 1, matchId: NEXT, force: true })
    expect(followed()?.matchId).toBe(NEXT)
  })
})
