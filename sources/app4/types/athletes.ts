export interface AthleteSearchResult {
  matric: number
  nom: string
  prenom: string
  sexe: string
  naissance: string | null
  club: string
  codeClub: string
  label: string
}

export interface AthleteDetail {
  matric: number
  nom: string
  prenom: string
  sexe: string
  naissance: string | null
  icf: number | null
  origine: string
  club: {
    code: string
    libelle: string
  }
  comiteDep: {
    code: string
    libelle: string
  }
  comiteReg: {
    code: string
    libelle: string
  }
  pagaie: {
    eauVive: string
    mer: string
    eauCalme: string
  }
  certificats: {
    aps: string
    ck: string
  }
  arbitrage: {
    qualification: string
    niveau: string
    saison: string
    livret: string
  }
  typeLicence: string | null
  categorieAge: { code: string; libelle: string } | null
  surclassement: { date: string; cat: string; source: 'PCE' | 'KPI'; statut: 'DEM' | 'VAL' | 'REF' } | null
  surclassements: AthleteSurclassement[]
  editable: boolean
}

export interface AthletePresence {
  competition: string
  equipe: string
  numero: number | null
  capitaine: string
  categorie: string | null
}

export interface AthleteOfficiel {
  date: string | null
  heure: string
  competition: string
  matchId: number
  matchNumero: number | null
  arbitrePrincipal: boolean
  arbitreSecondaire: boolean
  secretaire: boolean
  chronometreur: boolean
  timekeeper: boolean
  ligne: boolean
  scoreValide: boolean
}

export interface AthleteMatch {
  date: string | null
  competition: string
  matchId: number
  matchNumero: number | null
  equipeA: string
  equipeB: string
  scoreA: string | null
  scoreB: string | null
  equipe: string
  numero: number | null
  capitaine: string
  buts: number
  verts: number
  jaunes: number
  rouges: number
  rougesDefinitifs: number
  tirs: number
  arrets: number
  scoreValide: boolean
}

export interface AthleteParticipations {
  season: string
  presences: AthletePresence[]
  officiels: AthleteOfficiel[]
  matchs: AthleteMatch[]
}

export interface AthleteSearchFilters {
  regionCode: string
  deptCode: string
  clubCode: string
  sexe: string
  arbNiveau: string
}

export interface AthleteUpdatePayload {
  nom: string
  prenom: string
  sexe: string
  naissance: string | null
  origine: string
  icf: number | null
  arbitrage: {
    qualification: string
    niveau: string
  }
  codeClub?: string
}

/** One surclassement of an athlete (FEATURE_SURCLASSEMENTS_CNA.md): source PCE (import) or KPI, state of the request. */
export interface AthleteSurclassement {
  saison: string
  cat: string
  categorieId: number | null
  categorie: string | null
  date: string
  source: 'PCE' | 'KPI'
  statut: 'DEM' | 'VAL' | 'REF'
  dateDecision: string | null
  modifiePar: string | null
}

/** One row of the surclassements list of a season (PAGE_SURCLASSEMENTS.md). */
export interface SurclassementListRow {
  licence: number
  nom: string
  prenom: string
  sexe: string
  codeClub: string | null
  club: string | null
  categorieSaison: string | null
  categorieId: number | null
  categorieSurclassement: string | null
  date: string | null
  dateDecision: string | null
  source: 'PCE' | 'KPI'
  statut: 'DEM' | 'VAL' | 'REF'
}

export interface SurclassementListResponse {
  surclassements: SurclassementListRow[]
  counts: Record<'DEM' | 'VAL' | 'REF', number>
}
