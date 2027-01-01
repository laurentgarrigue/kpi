import type { DirectOnAir } from '~/types/directOverlay'

export type OverlayOptionValue = string | number

/** Stored row of scoring_display_settings: null = inherit. `pitch` null = the whole event, or every direct channel. */
export type OverlaySettingsRow = { pitch: string | null } & Record<string, OverlayOptionValue | null>

/** What api2 ScoringDisplaySettingsService::form gives: the lists come from the server. */
export interface OverlaySettingsData {
  settings: OverlaySettingsRow[]
  defaults: Record<string, OverlayOptionValue | null>
  choices: Record<string, OverlayOptionValue[]>
}

export type OverlaySettingsPayload = { pitch: string } & Record<string, OverlayOptionValue | string[] | null>

/** Direct channel on air (api2 ScoringDirectDisplayService::active). */
export interface ActiveDirectChannel {
  channel: string
  sentBy: string
  onAir: DirectOnAir
}

export interface DirectOverlaysResponse extends OverlaySettingsData {
  active: ActiveDirectChannel[]
  channels: string[]
}
