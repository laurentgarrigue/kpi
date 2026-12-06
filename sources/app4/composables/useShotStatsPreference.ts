/**
 * Shots and saves entry (PAGE_SCORING.md §0.19 T9): switched on per device, off by default, so a table
 * without a statistics secretary is not cluttered. One state shared by the console and its settings.
 */
const STORAGE_KEY = 'kpi.scoring.shotStats'

export const useShotStatsPreference = () => {
  const enabled = useState('scoring-shot-stats', () => false)

  /** Read the device choice (call on the client, at mount; storage may be unavailable: private mode…). */
  const load = () => {
    try { enabled.value = localStorage.getItem(STORAGE_KEY) === '1' } catch { /* default: off */ }
  }

  const setEnabled = (value: boolean) => {
    enabled.value = value
    try { localStorage.setItem(STORAGE_KEY, value ? '1' : '0') } catch { /* not kept */ }
  }

  return { enabled: readonly(enabled), load, setEnabled }
}
