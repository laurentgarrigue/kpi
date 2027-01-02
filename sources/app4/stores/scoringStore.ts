import { defineStore } from 'pinia'
import type {
  ScoringMatch,
  ScoringPlayer,
  ScoringEvent,
  Penalty,
  Period,
  MatchStatus,
  TeamSide,
  ScoringConfig,
  LiveClock,
  OfficialRole,
  OfficialSuggestionsResponse,
  ScoringShot
} from '~/types/scoring'
import type { Sides, SidesSetting, SidesStart } from '~/utils/scoringSides'

/**
 * Scoring store — live match console state (Phase 1: online, api2-backed).
 *
 * Loads a match via GET /admin/games/{id} and its players via
 * GET /admin/matches/{id}/players?teamCode=A|B (same endpoint as presence).
 * Mutating actions POST to api2 ScoringController (/admin/scoring/*) with optimistic
 * update + rollback on error. See DOC/specs/PAGE_SCORING.md.
 */

/**
 * Central match configuration defaults (spec §6.2 — «Configuration du match centralisée»).
 * Single source for every adjustable value; later hydrated from the competition settings
 * (plan lot 6) without touching any call site. Factory (not a shared const) so each store
 * instance mutates its own copy.
 */
function defaultScoringConfig(): ScoringConfig {
  return {
    // M1/M2 = 10 min; every overtime P{n} = 5 min (ICF & FFCK — spec §0.9); TB = 3 min
    periodDurations: { M1: 600, M2: 600, P: 300, TB: 180 },
    // Indicative inter-period breaks: 3' halftime, 3' before overtimes, 1' between them
    breakDurations: { halftime: 180, beforeOvertime: 180, betweenOvertimes: 60 },
    // 2027 rules applied from the start: 60 s engagement / 40 s offensive rebound
    shotclockDurations: { full: 60, offensiveRebound: 40 },
    shotclockOffensiveReboundEnabled: true,
    allowTimerAdjustWhileRunning: false,
    penaltyDuration: 120,
    overtimeUnlimited: true,
    shootoutEnabled: false,
    stopClockOnGoal: false,
    defaultCardReason: 'unknown'
  }
}

/** Response shape of GET /admin/matches/{id}/players (subset we use) */
interface MatchPlayersResponse {
  players: Array<{
    matric: number
    nom: string
    prenom: string
    numero: number
    capitaine: '-' | 'C' | 'E'
  }>
}

/** Response shape of GET /admin/scoring/events/{id} */
interface ScoringEventsResponse {
  events: Array<{
    uid: string
    period: Period
    tpsJeu: string
    code: ScoringEvent['code']
    player: string
    number: number | null
    team: TeamSide
    reason: string | null
    nom: string | null
    prenom: string | null
  }>
}

/**
 * Response shape of GET /admin/scoring/state/{id} — canonical live state (subset we use).
 * Since the backend re-route (plan lot 1), the live status/period/scores of a match being
 * scored live in scoring_live_state, kp_match (served by /admin/games/{id}) only reflects
 * them after the end-of-match consolidation: the live state overlays the match on load.
 */
interface ScoringLiveStateResponse {
  exists: boolean
  tick?: number
  statut?: MatchStatus
  periode?: Period
  scoreA?: number
  scoreB?: number
  activeSource?: 'MANUAL' | 'HARDWARE' | 'SCORE_ONLY' | 'IMPORT'
  /** Pitch sides (§0.18): starting side of team A (null = not checked) + periods swapped by hand */
  sidesStart?: SidesStart
  sidesOverrides?: Period[]
  clocks?: LiveClock[]
  /** Server seconds since midnight — drift basis for restoring running clocks */
  nowServer?: number
  /** Mercure subscribe URL + topic base of this match (addressing is server-owned) */
  mercureUrl?: string
  /** Subscriber JWT limited to topicBase (preprod/prod hubs refuse anonymous subscribers). */
  mercureToken?: string
  topicBase?: string
}

/** Response shape of GET /admin/scoring/shots/{id} (§0.19) — newest first. */
interface ScoringShotsResponse {
  shots: Array<Omit<ScoringShot, 'number'> & { number: number | string | null }>
}

/** Number columns come back as strings from the database. */
const shotOf = (s: ScoringShotsResponse['shots'][number]): ScoringShot => ({
  ...s,
  number: s.number === null || s.number === '' ? null : Number(s.number)
})

/**
 * PUT /gameParam parameter (kp column name, the endpoint vocabulary) → ScoringMatch field,
 * for the optimistic update and its rollback.
 */
const PARAM_FIELD: Record<string, keyof ScoringMatch> = {
  ScoreA: 'scoreA',
  ScoreB: 'scoreB',
  Statut: 'statut',
  Periode: 'periode',
  Heure_fin: 'heureFin',
  Commentaires_officiels: 'commentairesOfficiels'
}

/** Generate a uid in the same shape the backend produces (uniqid without dashes). */
function genUid(): string {
  return (Date.now().toString(16) + Math.random().toString(16).slice(2, 10)).replace(/-/g, '')
}

interface ScoringState {
  matchId: number | null
  match: ScoringMatch | null
  playersA: ScoringPlayer[]
  playersB: ScoringPlayer[]
  events: ScoringEvent[]
  penalties: Penalty[]
  config: ScoringConfig
  /** Live clocks snapshot from GET /admin/scoring/state (shotclock, penalties, break…) */
  liveClocks: LiveClock[]
  /** Mercure subscribe URL and topic base of the match (from GET /state) */
  mercureUrl: string
  mercureToken: string
  topicBase: string
  /** Active writing source of the match (plan §4.1) */
  activeSource: 'MANUAL' | 'HARDWARE' | 'SCORE_ONLY' | 'IMPORT'
  /** Pitch sides setting (§0.18): the current sides are computed from it (utils/scoringSides). */
  sides: SidesSetting
  /** Unofficial shot statistics (§0.19), newest first — never on the game sheet. */
  shots: ScoringShot[]
  /**
   * Epoch ms of the last LOCAL mutation. The live sync uses it to ignore the echo of
   * our own writes coming back on the Mercure channel (see useScoringLiveSync).
   */
  lastMutationAt: number
  loading: boolean
  initialized: boolean
}

/**
 * `useApi()` is a composable: it calls `useI18n()`, which throws
 * ("Must be called at the top of a `setup` function") outside a setup context.
 * Store actions fired from a callback (timer tick, keyboard shortcut, penalty
 * expiry…) are exactly that context, so the `apiInstance` fallback below could not
 * create one on the fly.
 *
 * The page calls `setApi()` once during setup; every action then reuses that
 * instance. Kept module-level (not in state) because it holds functions and has no
 * business being made reactive.
 */
let sharedApi: ReturnType<typeof useApi> | null = null

export const useScoringStore = defineStore('scoring', {
  state: (): ScoringState => ({
    matchId: null,
    match: null,
    playersA: [],
    playersB: [],
    events: [],
    penalties: [],
    config: defaultScoringConfig(),
    liveClocks: [],
    mercureUrl: '',
    mercureToken: '',
    topicBase: '',
    activeSource: 'MANUAL',
    sides: { start: null, overrides: [] },
    shots: [],
    lastMutationAt: 0,
    loading: false,
    initialized: false
  }),

  getters: {
    hasMatch: (state): boolean => state.match !== null,

    /** Locked when the match is validated (Validation === 'O') */
    isLocked: (state): boolean => state.match?.validation === 'O',

    /** Competition is ended — no modifications allowed */
    isCompetitionEnded: (state): boolean => state.match?.competitionStatut === 'END',

    /** Duration (seconds) of the currently selected period (P{n} share config.periodDurations.P) */
    currentPeriodDuration: (state): number => {
      const p = state.match?.periode as Period | null | undefined
      return periodDurationOf(p ?? 'M1', state.config.periodDurations)
    },

    /** Displayed sides (D3, D18): A on the left or on the right, seen from the table. */
    currentSides: (state): Sides =>
      displayedSides(
        state.sides,
        (state.match?.periode as Period | null | undefined) ?? 'M1',
        state.match?.statut ?? 'ATT'
      ),

    scoreA: (state): number => Number(state.match?.scoreA ?? 0),
    scoreB: (state): number => Number(state.match?.scoreB ?? 0)
  },

  actions: {
    /**
     * Hand the store an api instance built during component setup, so actions called
     * later from callbacks (outside setup) can still reach the API. Call it once, from
     * the page's setup.
     */
    setApi(api: ReturnType<typeof useApi>) {
      sharedApi = api
    },

    /** Load match header + both team rosters */
    async load(matchId: number, apiInstance?: ReturnType<typeof useApi>) {
      const api = apiInstance ?? sharedApi ?? useApi()
      this.matchId = matchId
      this.loading = true
      this.initialized = false

      try {
        const match = await api.get<ScoringMatch>(`/admin/games/${matchId}`)
        const [resA, resB, resEvents, liveState, resShots] = await Promise.all([
          api.get<MatchPlayersResponse>(`/admin/matches/${matchId}/players`, { teamCode: 'A' }),
          api.get<MatchPlayersResponse>(`/admin/matches/${matchId}/players`, { teamCode: 'B' }),
          api.get<ScoringEventsResponse>(`/admin/scoring/events/${matchId}`),
          api.get<ScoringLiveStateResponse>(`/admin/scoring/state/${matchId}`),
          api.get<ScoringShotsResponse>(`/admin/scoring/shots/${matchId}`)
        ])
        this.shots = resShots.shots.map(shotOf)

        // Overlay the canonical live state on top of the kp_match snapshot: during a match
        // kp_* is only written at consolidation (Statut → END), so the live values win.
        if (liveState.exists) {
          if (liveState.statut) match.statut = liveState.statut
          if (liveState.periode) match.periode = liveState.periode
          if (typeof liveState.scoreA === 'number') {
            // The console keeps the displayed score (scoreA/B) aligned with the live goal
            // count during the match; the official score is only frozen at validation.
            match.scoreDetailA = String(liveState.scoreA)
            match.scoreA = String(liveState.scoreA)
          }
          if (typeof liveState.scoreB === 'number') {
            match.scoreDetailB = String(liveState.scoreB)
            match.scoreB = String(liveState.scoreB)
          }
          this.liveClocks = liveState.clocks ?? []
          if (liveState.activeSource) this.activeSource = liveState.activeSource
        }
        this.sides = sidesSettingOf(liveState)
        this.mercureUrl = liveState.mercureUrl ?? ''
        this.mercureToken = liveState.mercureToken ?? ''
        this.topicBase = liveState.topicBase ?? ''

        this.match = match
        this.playersA = resA.players.map(p => ({ ...p, team: 'A' as TeamSide }))
        this.playersB = resB.players.map(p => ({ ...p, team: 'B' as TeamSide }))
        this.events = resEvents.events.map(e => ({
          uid: e.uid,
          code: e.code,
          period: e.period,
          tpsJeu: e.tpsJeu,
          team: e.team,
          player: e.player,
          number: e.number,
          reason: e.reason ?? '',
          nom: e.nom ?? undefined,
          prenom: e.prenom ?? undefined
        }))
        this.initialized = true
      } catch (error) {
        console.error('Failed to load scoring match:', error)
        throw error
      } finally {
        this.loading = false
      }
    },

    /** Update a match parameter (score/status/period/closure) via api2, optimistic + rollback */
    async setParam(param: string, value: string, apiInstance?: ReturnType<typeof useApi>) {
      if (!this.match) return
      this.lastMutationAt = Date.now()
      const api = apiInstance ?? sharedApi ?? useApi()
      const field = PARAM_FIELD[param]
      const previous = field ? this.match[field] : undefined
      // Optimistic local update for the mapped field
      this.applyParamLocally(param, value)
      try {
        await api.put(`/admin/scoring/gameParam/${this.match.id}`, { param, value })
      } catch (error) {
        // rollback
        if (field) (this.match as unknown as Record<string, unknown>)[field] = previous
        throw error
      }
    },

    /** Maps a backend param name (kp column) to the local ScoringMatch field and assigns it */
    applyParamLocally(param: string, value: string) {
      const field = PARAM_FIELD[param]
      if (!this.match || !field) return
      ;(this.match as unknown as Record<string, unknown>)[field] = value
    },

    setStatus(status: MatchStatus, api?: ReturnType<typeof useApi>) {
      return this.setParam('Statut', status, api)
    },

    setPeriod(period: Period, api?: ReturnType<typeof useApi>) {
      return this.setParam('Periode', period, api)
    },

    /** Add a match event (goal/card); score auto-incremented for goals */
    async addEvent(event: ScoringEvent, apiInstance?: ReturnType<typeof useApi>) {
      if (!this.match) return
      this.lastMutationAt = Date.now()
      const api = apiInstance ?? sharedApi ?? useApi()
      // Assign a uid up front so optimistic state, server row and later edits all agree.
      if (!event.uid) event.uid = genUid()
      this.events.push(event)
      const wasGoal = event.code === 'B'
      const scoreField = event.team === 'A' ? 'scoreA' : 'scoreB'
      const prevScore = this.match[scoreField]
      if (wasGoal) {
        this.match[scoreField] = String(Number(prevScore ?? 0) + 1)
      }
      try {
        await api.put(`/admin/scoring/gameEvent/${this.match.id}`, {
          params: {
            action: 'add',
            uid: event.uid,
            period: event.period,
            tpsJeu: event.tpsJeu,
            code: event.code,
            player: event.player,
            number: event.number,
            team: event.team,
            reason: event.reason
          }
        })
        // Persist score increment server-side too
        if (wasGoal) {
          await this.setParam(event.team === 'A' ? 'ScoreA' : 'ScoreB', this.match[scoreField] ?? '0', api)
        }
      } catch (error) {
        // rollback
        this.events.pop()
        if (wasGoal) this.match[scoreField] = prevScore
        throw error
      }
    },

    /** Remove an event (by uid when known, else by period/player/code) */
    async removeEvent(event: ScoringEvent, apiInstance?: ReturnType<typeof useApi>) {
      if (!this.match) return
      this.lastMutationAt = Date.now()
      const api = apiInstance ?? sharedApi ?? useApi()
      const idx = event.uid
        ? this.events.findIndex(e => e.uid === event.uid)
        : this.events.findIndex(
            e => e.period === event.period && e.player === event.player && e.code === event.code
          )
      const removed = idx >= 0 ? this.events.splice(idx, 1)[0] : null
      const wasGoal = event.code === 'B'
      const scoreField = event.team === 'A' ? 'scoreA' : 'scoreB'
      const prevScore = this.match[scoreField]
      if (wasGoal) {
        this.match[scoreField] = String(Math.max(0, Number(prevScore ?? 0) - 1))
      }
      try {
        await api.put(`/admin/scoring/gameEvent/${this.match.id}`, {
          params: {
            action: 'remove',
            uid: event.uid,
            period: event.period,
            player: event.player,
            code: event.code
          }
        })
        if (wasGoal) {
          await this.setParam(event.team === 'A' ? 'ScoreA' : 'ScoreB', this.match[scoreField] ?? '0', api)
        }
      } catch (error) {
        if (removed && idx >= 0) this.events.splice(idx, 0, removed)
        if (wasGoal) this.match[scoreField] = prevScore
        throw error
      }
    },

    /**
     * Edit an existing event in place (period/time/player/number/code/team/reason).
     * Recomputes both teams' scores from goal events afterwards (a goal may have been
     * added/removed/moved between teams). Central to post-match correction (spec §7.3).
     */
    async updateEvent(uid: string, patch: Partial<ScoringEvent>, apiInstance?: ReturnType<typeof useApi>) {
      if (!this.match) return
      this.lastMutationAt = Date.now()
      const api = apiInstance ?? sharedApi ?? useApi()
      const idx = this.events.findIndex(e => e.uid === uid)
      const current = this.events[idx]
      if (!current) return
      const previous: ScoringEvent = { ...current }
      const updated: ScoringEvent = { ...previous, ...patch, uid }
      this.events[idx] = updated
      this.recomputeScoresFromEvents()
      try {
        await api.put(`/admin/scoring/gameEvent/${this.match.id}`, {
          params: {
            action: 'update',
            uid,
            period: updated.period,
            tpsJeu: updated.tpsJeu,
            code: updated.code,
            player: updated.player,
            number: updated.number,
            team: updated.team,
            reason: updated.reason
          }
        })
        // Persist both scores (either side may have changed).
        await this.setParam('ScoreA', String(this.scoreA), api)
        await this.setParam('ScoreB', String(this.scoreB), api)
      } catch (error) {
        this.events[idx] = previous
        this.recomputeScoresFromEvents()
        throw error
      }
    },

    /** Recompute scoreA/scoreB from the current goal events (code 'B'). */
    recomputeScoresFromEvents() {
      if (!this.match) return
      const goals = goalCounts(this.events)
      this.match.scoreA = String(goals.A)
      this.match.scoreB = String(goals.B)
    },

    /**
     * Re-read the canonical live state and re-apply it on top of the local one.
     * Used when Mercure signals a change made on ANOTHER terminal (plan lot 3): the
     * console refetches instead of merging a diff, so it can never drift from the
     * server. Cheap thanks to the ETag (304 when nothing moved).
     */
    async refreshLiveState(apiInstance?: ReturnType<typeof useApi>) {
      if (!this.match) return
      const api = apiInstance ?? sharedApi ?? useApi()
      const [liveState, resEvents, resShots] = await Promise.all([
        api.get<ScoringLiveStateResponse>(`/admin/scoring/state/${this.match.id}`),
        api.get<ScoringEventsResponse>(`/admin/scoring/events/${this.match.id}`),
        api.get<ScoringShotsResponse>(`/admin/scoring/shots/${this.match.id}`)
      ])
      this.shots = resShots.shots.map(shotOf)

      if (liveState.exists && this.match) {
        if (liveState.statut) this.match.statut = liveState.statut
        if (liveState.periode) this.match.periode = liveState.periode
        if (typeof liveState.scoreA === 'number') {
          this.match.scoreDetailA = String(liveState.scoreA)
          this.match.scoreA = String(liveState.scoreA)
        }
        if (typeof liveState.scoreB === 'number') {
          this.match.scoreDetailB = String(liveState.scoreB)
          this.match.scoreB = String(liveState.scoreB)
        }
        this.liveClocks = liveState.clocks ?? []
        if (liveState.activeSource) this.activeSource = liveState.activeSource
        this.sides = sidesSettingOf(liveState)
      }

      this.events = resEvents.events.map(e => ({
        uid: e.uid,
        code: e.code,
        period: e.period,
        tpsJeu: e.tpsJeu,
        team: e.team,
        player: e.player,
        number: e.number,
        reason: e.reason ?? '',
        nom: e.nom ?? undefined,
        prenom: e.prenom ?? undefined
      }))
    },

    /**
     * Update a player's jersey number and/or captain status (spec §7.2/§7.8).
     * Reuses the presence endpoint (same kp_match_joueur row, already journalized) —
     * no duplicate write path for the same data.
     */
    async updatePlayer(
      team: TeamSide,
      matric: number,
      patch: { numero?: number, capitaine?: '-' | 'C' | 'E' },
      apiInstance?: ReturnType<typeof useApi>
    ) {
      if (!this.match) return
      this.lastMutationAt = Date.now()
      const api = apiInstance ?? sharedApi ?? useApi()
      const list = team === 'A' ? this.playersA : this.playersB
      const idx = list.findIndex(p => p.matric === matric)
      const current = list[idx]
      if (!current) return
      const previous: ScoringPlayer = { ...current }
      list[idx] = { ...current, ...patch }
      try {
        await api.patch(`/admin/matches/${this.match.id}/players/${matric}`, { teamCode: team, ...patch })
      } catch (error) {
        list[idx] = previous
        throw error
      }
    },

    /** Remove a player from the match composition (spec §7.2). */
    async removePlayer(team: TeamSide, matric: number, apiInstance?: ReturnType<typeof useApi>) {
      if (!this.match) return
      this.lastMutationAt = Date.now()
      const api = apiInstance ?? sharedApi ?? useApi()
      const list = team === 'A' ? this.playersA : this.playersB
      const idx = list.findIndex(p => p.matric === matric)
      if (idx === -1) return
      const [removed] = list.splice(idx, 1)
      try {
        await api.del(`/admin/matches/${this.match.id}/players`, {
          teamCode: team,
          matricIds: [matric]
        })
      } catch (error) {
        if (removed) list.splice(idx, 0, removed)
        throw error
      }
    },

    /**
     * Reload a team's composition from the presence sheet (« Recharger les joueurs
     * présents », spec §7.2) — replaces the current list, then refetches it.
     */
    async reloadPresentPlayers(team: TeamSide, apiInstance?: ReturnType<typeof useApi>) {
      if (!this.match) return
      this.lastMutationAt = Date.now()
      const api = apiInstance ?? sharedApi ?? useApi()
      await api.post(`/admin/matches/${this.match.id}/players/initialize`, { teamCode: team })
      const res = await api.get<MatchPlayersResponse>(
        `/admin/matches/${this.match.id}/players`, { teamCode: team }
      )
      const players = res.players.map(p => ({ ...p, team }))
      if (team === 'A') this.playersA = players
      else this.playersB = players
    },

    /**
     * Promote the active writing source of the match (plan §4.1). Used when the console
     * switches to score-only, or hands over to the hardware relay: a single source writes
     * at any time, the others are journalized but rejected (409).
     */
    async setSource(
      source: 'MANUAL' | 'HARDWARE' | 'SCORE_ONLY' | 'IMPORT',
      apiInstance?: ReturnType<typeof useApi>
    ) {
      if (!this.match) return
      this.lastMutationAt = Date.now()
      const api = apiInstance ?? sharedApi ?? useApi()
      await api.put(`/admin/scoring/source/${this.match.id}`, { source })
      this.activeSource = source
    },

    /** Update the match officials (referees, secretary, timekeepers, line judges). */
    async setOfficials(officials: Record<string, string | number | null>, apiInstance?: ReturnType<typeof useApi>) {
      if (!this.match) return
      this.lastMutationAt = Date.now()
      const api = apiInstance ?? sharedApi ?? useApi()
      await api.put(`/admin/scoring/officials/${this.match.id}`, { officials })
    },

    /**
     * Resolve a short game number (Numero_ordre) into a match id, relative to the
     * current match (same gameday → same competition → same event). Returns null when
     * unknown or ambiguous.
     */
    async resolveShortNumber(number: number, apiInstance?: ReturnType<typeof useApi>): Promise<number | null> {
      if (!this.match) return null
      const api = apiInstance ?? sharedApi ?? useApi()
      try {
        const res = await api.get<{ id: number }>(`/admin/scoring/resolve/${this.match.id}/${number}`)
        return res.id ?? null
      } catch {
        return null
      }
    },

    /** Next match on the same pitch (same day, whole event) — null when this is the last. */
    async nextOnPitch(apiInstance?: ReturnType<typeof useApi>): Promise<number | null> {
      if (!this.match) return null
      const api = apiInstance ?? sharedApi ?? useApi()
      const res = await api.get<{ id: number | null }>(`/admin/scoring/next/${this.match.id}`)
      return res.id
    },

    /** Officials suggestions: players of the designated referee team first, then others. */
    async suggestOfficials(role: OfficialRole, q: string, apiInstance?: ReturnType<typeof useApi>): Promise<OfficialSuggestionsResponse> {
      if (!this.match) return { team: null, items: [] }
      const api = apiInstance ?? sharedApi ?? useApi()
      return api.get<OfficialSuggestionsResponse>(`/admin/scoring/officials/${this.match.id}/suggest`, { role, q })
    },

    /** Read the persisted timer state (for clock restore on reload) */
    async loadTimerState(apiInstance?: ReturnType<typeof useApi>) {
      if (!this.match) return null
      const api = apiInstance ?? sharedApi ?? useApi()
      return api.get<{
        action: 'run' | 'stop' | null
        startTime?: number
        startTimeServer?: number | null
        runTime?: number
        maxTime?: number
        nowServer: number
      }>(`/admin/scoring/gameTimer/${this.match.id}`)
    },

    /**
     * Control one match clock — persisted to scoring_live_clock. `kind` defaults to the
     * main game clock; the same endpoint drives the shotclock, penalties and inter-period
     * breaks (spec §0.5 — N clocks per match). Seconds in the payload (tenths allowed —
     * they are what `scoring_live_clock` stores in ms), ms server-side.
     */
    async setTimer(
      action: 'run' | 'stop' | 'RAZ',
      params: {
        startTime?: number
        runTime?: number
        maxTime?: number
        kind?: LiveClock['kind']
        team?: '' | TeamSide
        slot?: number
        playerId?: string | null
        cardCode?: string | null
        /** Shot clock 60 s: half of the team given the ball (§0.18 D10). */
        possession?: 'L' | 'R'
        /** Shot-clock command typed at the console, kept for the possession (FEATURE_EXTENDED_STATS § 7). */
        command?: 'start60' | 'start40' | 'stop'
        period?: Period
        remainingMs?: number
      } = {},
      apiInstance?: ReturnType<typeof useApi>
    ) {
      if (!this.match) return
      this.lastMutationAt = Date.now()
      const api = apiInstance ?? sharedApi ?? useApi()
      await api.put(`/admin/scoring/gameTimer/${this.match.id}`, { params: { action, ...params } })
    },

    /**
     * Record the pitch sides (§0.18 — check at kick-off, confirmed manual swap), optimistic +
     * rollback. `at` (period, game time shown) only feeds the journal.
     */
    async setSides(setting: SidesSetting, at: { period: string, time: string }, apiInstance?: ReturnType<typeof useApi>) {
      if (!this.match) return
      this.lastMutationAt = Date.now()
      const api = apiInstance ?? sharedApi ?? useApi()
      const previous = this.sides
      this.sides = { start: setting.start, overrides: [...setting.overrides] }
      try {
        await api.put(`/admin/scoring/sides/${this.match.id}`, { start: setting.start, overrides: setting.overrides, ...at })
      } catch (error) {
        this.sides = previous
        throw error
      }
    },

    /**
     * Record a shot statistic (§0.19 T3), optimistic + rollback; newest first in the log. Returns its uid
     * (the number typed afterwards is attached to it), null when no match is loaded.
     */
    async addShot(entry: Omit<ScoringShot, 'uid'>, apiInstance?: ReturnType<typeof useApi>): Promise<string | null> {
      if (!this.match) return null
      this.lastMutationAt = Date.now()
      const api = apiInstance ?? sharedApi ?? useApi()
      const shot: ScoringShot = { ...entry, uid: genUid() }
      this.shots = [shot, ...this.shots]
      try {
        await api.put(`/admin/scoring/shots/${this.match.id}`, { action: 'add', ...shot })
      } catch (error) {
        this.shots = this.shots.filter(s => s.uid !== shot.uid)
        throw error
      }
      return shot.uid
    },

    /** Attach the shooter / goalkeeper typed after the key (T5), change it or remove it (null, SHOT-19). */
    async setShotPlayer(uid: string, player: { matric: number, numero: number } | null, apiInstance?: ReturnType<typeof useApi>) {
      const patch = player ? { player: String(player.matric), number: player.numero } : { player: null, number: null }
      await this.patchShot(uid, patch, apiInstance)
    },

    /**
     * Give its team to a shot entered without a known possession (SHOT-18), or switch it to the other
     * team (SHOT-21) with the player of the same number there (`null`: no player; omitted: unchanged).
     */
    async setShotTeam(uid: string, team: TeamSide, apiInstance?: ReturnType<typeof useApi>, player?: { matric: number, numero: number } | null) {
      const playerPatch = player === undefined
        ? {}
        : player ? { player: String(player.matric), number: player.numero } : { player: null, number: null }
      await this.patchShot(uid, { team, ...playerPatch }, apiInstance)
    },

    /** Update one shot statistic, optimistic + rollback. */
    async patchShot(uid: string, patch: Partial<Omit<ScoringShot, 'uid'>>, apiInstance?: ReturnType<typeof useApi>) {
      const index = this.shots.findIndex(s => s.uid === uid)
      if (!this.match || index === -1) return
      this.lastMutationAt = Date.now()
      const api = apiInstance ?? sharedApi ?? useApi()
      const previous = this.shots[index]!
      const updated: ScoringShot = { ...previous, ...patch }
      this.shots.splice(index, 1, updated)
      try {
        await api.put(`/admin/scoring/shots/${this.match.id}`, { action: 'update', ...updated })
      } catch (error) {
        const at = this.shots.findIndex(s => s.uid === uid)
        if (at !== -1) this.shots.splice(at, 1, previous)
        throw error
      }
    },

    /** Remove a shot statistic (T6, no confirmation), optimistic + rollback. */
    async removeShot(uid: string, apiInstance?: ReturnType<typeof useApi>) {
      if (!this.match) return
      this.lastMutationAt = Date.now()
      const api = apiInstance ?? sharedApi ?? useApi()
      const previous = this.shots
      this.shots = this.shots.filter(s => s.uid !== uid)
      try {
        await api.put(`/admin/scoring/shots/${this.match.id}`, { action: 'remove', uid })
      } catch (error) {
        this.shots = previous
        throw error
      }
    },

    /**
     * Close the match (spec §7.6), in the order the server needs: end time and comments
     * first — Statut → END consolidates the live state into kp_* and reads them — then the
     * lock, which forbids any later write.
     */
    async closeMatch(closure: { endTime: string, comments: string, lock: boolean }, apiInstance?: ReturnType<typeof useApi>) {
      if (!this.match) return
      const api = apiInstance ?? sharedApi ?? useApi()
      await this.setParam('Heure_fin', closure.endTime, api)
      if (closure.comments !== (this.match.commentairesOfficiels ?? '')) {
        await this.setParam('Commentaires_officiels', closure.comments, api)
      }
      await this.setParam('Statut', 'END', api)
      if (closure.lock && !this.isLocked) await this.toggleValidation(api)
    },

    /** Reopen a closed (unlocked) match for corrections: back to "En cours". */
    reopenMatch(api?: ReturnType<typeof useApi>) {
      return this.setStatus('ON', api)
    },

    /** Align the displayed score on the recorded goals (closure check, spec §7.6). */
    async alignScoreOnGoals(apiInstance?: ReturnType<typeof useApi>) {
      if (!this.match) return
      const api = apiInstance ?? sharedApi ?? useApi()
      const goals = goalCounts(this.events)
      await this.setParam('ScoreA', String(goals.A), api)
      await this.setParam('ScoreB', String(goals.B), api)
    },

    /** Validate / lock toggle (reuses AdminGames endpoint) */
    async toggleValidation(apiInstance?: ReturnType<typeof useApi>) {
      if (!this.match) return
      this.lastMutationAt = Date.now()
      const api = apiInstance ?? sharedApi ?? useApi()
      const res = await api.patch<{ validation: string }>(
        `/admin/games/${this.match.id}/validation`
      )
      this.match.validation = res.validation
    }
  }
})
