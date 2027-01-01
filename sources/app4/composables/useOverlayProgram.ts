/**
 * Data plumbing of the video overlay (PAGE_INCRUSTATION.md §5/§6/§9).
 *
 * Boot: GET /scoring/program/{event}/{pitch} then GET /scoring/state/{matchId} — both
 * authorized by the **display token** carried in the URL and ETag-cached. Then: Mercure/SSE
 * on `{topicBase}/{type}`, which carries both the match blocks (score/clock/…) and the
 * pitch **program** (match switching).
 *
 * Deliberate choices, straight from the spec:
 *  - **no polling**: the program arrives by push (P4 — the server decides what is played);
 *  - **self-healing** (P2): any message triggers a refetch of the canonical state rather
 *    than a diff merge, and a long blackout, a tab wake-up or an SSE error forces a full
 *    reload of program + state. A missed message can never leave a wrong score on air;
 *  - **no interaction** (P1): everything comes from the URL and the server.
 */
import type { OverlaySource } from '~/utils/directOverlay'

export interface OverlayProgramMatch {
  id: number
  numero: number | null
  heure: string | null
  statut: 'ATT' | 'ON' | 'END'
  type: string
  equipeA: string | null
  equipeB: string | null
  /** Team logo, else its club's, else its nation's flag: path under /img/, null when there is none. */
  logoA: string | null
  logoB: string | null
  /** Competition category (kp_competition.Soustitre2), null when not set. */
  categorie: string | null
  /** Game day phase (kp_journee.Phase), null when not set. */
  phase: string | null
}

export interface OverlaySettings {
  halftimeScoreDelay: number
  finalScoreDelay: number
  finalScoreDuration: number
  nextGameDelay: number
  nextGameDuration: number
  background: string
  styleId: string
  /** Comma separated; null = those of the link. */
  blocks?: string | null
  teamFormat?: string
  lang?: string
}

export interface OverlayState {
  exists: boolean
  tick: number
  statut: 'ATT' | 'ON' | 'END'
  periode: string
  scoreA: number
  scoreB: number
  clocks: Array<{
    kind: 'GAME' | 'SHOTCLOCK' | 'PENALTY' | 'BREAK'
    team: string
    slot: number
    playerId: string | null
    cardCode: string | null
    initMs: number
    elapsedMs: number
    startedAt: string | null
    startedAtMs: number | null
    running: boolean
  }>
  events: Array<{
    uid: string
    code: string
    period: string
    tpsJeu: string
    team: string
    /** Player cap number, as api2 names it (`number`). */
    number: string | null
    nom: string | null
    prenom: string | null
  }>
}

/**
 * Always revalidate (ETag → 304) instead of trusting the HTTP cache: the refetch triggered by a
 * Mercure message lands within the responses' max-age, and would otherwise get the state from
 * BEFORE the change (e.g. a clock still stopped right after « run »).
 */
const REVALIDATE: RequestInit = { cache: 'no-cache' }

/** Full reload period when SSE may have died silently (proxy, sleeping wall). */
const SAFETY_RELOAD_MS = 5 * 60 * 1000

/** Shorter in direct mode: its signal is best effort (no outbox behind it) and a channel expires silently. */
const DIRECT_RELOAD_MS = 10 * 1000

export function useOverlayProgram(from: OverlaySource, apiBase: string) {
  const program = ref<{
    current: OverlayProgramMatch | null
    next: OverlayProgramMatch | null
    settings: OverlaySettings
    topicBase: string
    mercureUrl: string
    /** Subscriber JWT restricted to this display token's topics (see backend). */
    mercureToken?: string
  } | null>(null)

  const state = ref<OverlayState | null>(null)
  /** 'boot' | 'live' | 'blind' | 'denied' — surfaced only in ?debug mode. */
  const status = ref<'boot' | 'live' | 'blind' | 'denied'>('boot')

  let source: EventSource | null = null
  let debounce: ReturnType<typeof setTimeout> | null = null
  let currentMatchId: number | null = null
  let safetyNet: ReturnType<typeof setInterval> | null = null

  // The display token authorizes every read and scopes the Mercure subscription.
  const auth = from.kind === 'event' ? `token=${encodeURIComponent(from.token)}` : ''

  const fetchProgram = async (event: number, pitch: string) => {
    const res = await fetch(`${apiBase}/scoring/program/${event}/${encodeURIComponent(pitch)}?${auth}`, REVALIDATE)
    if (!res.ok) {
      // 401/403: the token is missing, expired or revoked — say so instead of showing
      // an empty overlay that looks like a data problem.
      status.value = res.status === 401 || res.status === 403 ? 'denied' : 'blind'
      return
    }
    program.value = await res.json()
  }

  const fetchState = async () => {
    const id = program.value?.current?.id
    if (!id) {
      state.value = null
      currentMatchId = null
      return
    }
    const res = await fetch(`${apiBase}/scoring/state/${id}?${auth}`, REVALIDATE)
    // 404 = the match exists but was never touched live yet: keep an empty board.
    state.value = res.ok ? await res.json() : null
    currentMatchId = id
  }

  /** Direct channel: program and state come together, and every message is a « reload » signal. */
  const fetchDirect = async (channel: string) => {
    try {
      const res = await fetch(`${apiBase}/scoring/direct/${encodeURIComponent(channel)}`, REVALIDATE)
      if (!res.ok) {
        status.value = 'blind'
        return
      }
      const { state: liveState, ...channelProgram } = await res.json()
      state.value = liveState
      program.value = channelProgram
      currentMatchId = channelProgram.current?.id ?? null
    } catch {
      // Network blackout: keep the last display, the next reload catches up.
      status.value = 'blind'
    }
  }

  /** Full resynchronisation — the safety net of P2. */
  const reload = async () => {
    if (from.kind === 'direct') {
      await fetchDirect(from.channel)
    } else {
      await fetchProgram(from.event, from.pitch)
      await fetchState()
    }
    // The match may have changed: re-point the subscription if needed.
    subscribe()
  }

  const scheduleRefresh = (fn: () => Promise<void>) => {
    if (debounce !== null) clearTimeout(debounce)
    debounce = setTimeout(() => {
      debounce = null
      void fn()
    }, 200)
  }

  const subscribe = () => {
    const hub = program.value?.mercureUrl
    const base = program.value?.topicBase
    if (!hub || !base || typeof window === 'undefined') return

    // Already subscribed to the right pitch: the topic covers every match of the pitch,
    // so a match change needs no re-subscription.
    if (source && source.readyState !== EventSource.CLOSED) return

    try {
      source = new EventSource(scoringSubscribeUrl(hub, base, program.value?.mercureToken))
    } catch {
      status.value = 'blind'
      return
    }

    source.onopen = () => { status.value = 'live' }

    // Messages are typed (`event: clock`…): onmessage would never fire, see utils/scoringSse.
    onScoringMessage(source, (message) => {
      let payload: { type?: string } = {}
      try {
        payload = JSON.parse(message.data)
      } catch { /* non-JSON payload: fall through to a plain refresh */ }

      if (payload.type === 'program') {
        // The pitch moved on to another match (or the settings changed).
        scheduleRefresh(reload)
        return
      }
      scheduleRefresh(fetchState)
    })

    source.onerror = () => {
      // EventSource retries on its own and replays from Last-Event-ID; we only note that
      // the overlay is momentarily blind (interpolated clocks keep running meanwhile).
      status.value = 'blind'
    }
  }

  /** Wake-ups and returns from a blackout: never trust the local copy, refetch. */
  const onVisible = () => {
    if (document.visibilityState === 'visible') void reload()
  }

  onMounted(async () => {
    await reload()
    document.addEventListener('visibilitychange', onVisible)
    // Long safety net: if SSE dies silently (proxy, sleeping wall), a full reload every
    // 5 min guarantees the screen can never stay wrong for long.
    // (cleared in the onUnmounted below: a hook registered after `await` is never bound)
    safetyNet = setInterval(() => void reload(), from.kind === 'direct' ? DIRECT_RELOAD_MS : SAFETY_RELOAD_MS)
  })

  onUnmounted(() => {
    if (safetyNet !== null) clearInterval(safetyNet)
    source?.close()
    source = null
    if (debounce !== null) clearTimeout(debounce)
    document.removeEventListener('visibilitychange', onVisible)
  })

  return { program, state, status, reload, currentMatchId: () => currentMatchId }
}
