import type { MatchStatus } from '~/types/scoring'

/** Match shown by a direct channel (api2 ScoringDirectDisplayService::onAir). */
export interface DirectOnAir {
  matchId: number
  numero: number | null
  equipeA: string | null
  equipeB: string | null
  statut: MatchStatus
  sentAt: string
  expiresAt: string
}

export interface DirectChannelState {
  channel: string
  onAir: DirectOnAir | null
}

/** api2 DirectFollowOutcome: what became of the next match of the console. */
export type DirectFollowOutcome = 'sent' | 'stopped' | 'ended' | 'confirm_running' | 'confirm_pitch'

export interface DirectFollowResponse extends DirectChannelState {
  outcome: DirectFollowOutcome
}

/** What this console (browser tab) has on air. */
export interface DirectFollow {
  channel: string
  matchId: number
}
