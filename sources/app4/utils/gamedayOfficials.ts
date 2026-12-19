// Officials column of the Phases page (PAGE_JOURNEES_PHASES.md § 3.3 bis): a competition may have several RC,
// while the legacy column `responsableInsc` only holds the first one.

interface GamedayRegistrationManagers {
  responsableInsc: string | null
  /** Every effective RC of the gameday (GDY-OFF-01); absent from an older api2. */
  responsablesInsc?: string[]
}

interface GamedayOfficials extends GamedayRegistrationManagers {
  responsableR1: string | null
  delegue: string | null
  chefArbitre: string | null
}

const RC_SEPARATOR = ' / '
const NO_OFFICIAL = '-'

export function registrationManagersLabel(gameday: GamedayRegistrationManagers): string {
  return (gameday.responsablesInsc ?? (gameday.responsableInsc ? [gameday.responsableInsc] : [])).join(RC_SEPARATOR)
}

export function officialsSummary(gameday: GamedayOfficials): string {
  const parts = [
    ['RC', registrationManagersLabel(gameday)],
    ['R1', gameday.responsableR1],
    ['Del', gameday.delegue],
    ['Ref', gameday.chefArbitre],
  ].filter(([, value]) => value).map(([label, value]) => `${label}: ${value}`)
  return parts.length > 0 ? parts.join(', ') : NO_OFFICIAL
}
