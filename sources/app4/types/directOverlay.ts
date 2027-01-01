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
