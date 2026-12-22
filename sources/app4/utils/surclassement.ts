/** Competitions requiring an age overclassing outside the exempt categories (mirrors api2 and the legacy admin). */
const SURCLASSEMENT_COMPETITIONS = [
  'N1D', 'N1F', 'N1H', 'N2', 'N2D', 'N2H', 'N3', 'N3H', 'N4', 'N4H', 'NQH', 'CFF', 'CFH', 'CFM', 'MCP'
]

const EXEMPT_CATEGORIES = ['JUN', 'SEN', 'V1', 'V2', 'V3', 'V4']

export function requiresSurclassement(competitionCode: string, categ: string): boolean {
  return !EXEMPT_CATEGORIES.includes(categ) && SURCLASSEMENT_COMPETITIONS.includes(competitionCode)
}
