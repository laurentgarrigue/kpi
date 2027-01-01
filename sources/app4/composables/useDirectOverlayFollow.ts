import type { DirectFollow } from '~/types/directOverlay'

const STORAGE_KEY = 'kpi.scoring.console.direct'

/**
 * Channel this console put on air (FEATURE_DIRECT_OVERLAY.md § 3bis), so that its next matches follow. Kept **per
 * tab**, like the console's own match (§0.16): a second console in another tab never chains its matches here.
 */
export function useDirectOverlayFollow() {
  const followed = useState<DirectFollow | null>('direct-overlay-follow', () => {
    try {
      const stored = JSON.parse(sessionStorage.getItem(STORAGE_KEY) ?? 'null') as Partial<DirectFollow> | null
      return typeof stored?.channel === 'string' && typeof stored.matchId === 'number' ? stored as DirectFollow : null
    } catch {
      return null
    }
  })

  const remember = (follow: DirectFollow | null) => {
    followed.value = follow
    try {
      if (follow) sessionStorage.setItem(STORAGE_KEY, JSON.stringify(follow))
      else sessionStorage.removeItem(STORAGE_KEY)
    } catch { /* storage refused: the chaining lasts until the page is reloaded */ }
  }

  return { followed, remember }
}
