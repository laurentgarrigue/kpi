/** Ententes between clubs of a season (DOC/specs/PAGE_ENTENTES.md § 5). */
export interface EntenteClub {
  code: string
  label: string
}

export interface Entente {
  teamNumber: number
  label: string
  /** Club of the team, first of `clubs`. */
  club: string
  clubs: EntenteClub[]
}

/** National team with players of clubs its entente does not cover. */
export interface TeamToCheck {
  teamNumber: number
  label: string
  club: string
  entries: { id: number, competition: string }[]
  clubs: (EntenteClub & { players: { matric: number, name: string }[] })[]
}

export interface EntentesResponse {
  season: string
  ententes: Entente[]
  toCheck: TeamToCheck[]
  renewable: Entente[]
}
