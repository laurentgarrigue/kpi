import type { OverlayOptionValue, OverlaySettingsData } from '~/types/overlaySettings'

/** Option → column of scoring_display_settings (teamFormat → team_format). */
export const overlaySettingColumn = (option: string): string => option.replace(/[A-Z]/g, letter => `_${letter.toLowerCase()}`)

/** Value stored for this scope itself ('' = the whole event, or every channel); null = inherits. */
export function storedOverlaySetting(data: OverlaySettingsData, scope: string, option: string): OverlayOptionValue | null {
  const value = data.settings.find(row => (row.pitch ?? '') === scope)?.[overlaySettingColumn(option)]
  return value === undefined || value === '' ? null : value
}

/** Value the scope gets when it sets nothing itself: the general one, else the server default. */
export function inheritedOverlaySetting(data: OverlaySettingsData, scope: string, option: string): OverlayOptionValue | null {
  const general = scope === '' ? null : storedOverlaySetting(data, '', option)
  return general ?? data.defaults[option] ?? null
}
