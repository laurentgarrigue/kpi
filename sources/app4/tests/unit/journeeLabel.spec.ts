// Libellé d'une journée dans les listes des pages Matchs et Équipes (PAGE_EQUIPES.md, EQU-STA-01).
import { describe, expect, it } from 'vitest'
import { journeeLabel } from '../../utils/journeeLabel'

const journee = { id: 4, codeCompetition: 'N1H', phase: 'Poule A', etape: 1, dateDebut: '2026-06-06', lieu: 'Combourg', type: 'C', codeTypeclt: 'CHPT', authorized: true }

describe('journeeLabel', () => {
  it('names the phase of a cup', () => {
    expect(journeeLabel({ ...journee, codeTypeclt: 'CP' }, 'fr')).toBe('[4] N1H (1) Poule A')
  })

  it('gives the date and place of a championship gameday, in the language of the user', () => {
    expect(journeeLabel(journee, 'fr')).toBe('[4] N1H 06/06/2026 Combourg')
    expect(journeeLabel(journee, 'en')).toBe('[4] N1H 2026-06-06 Combourg')
  })

  it('marks a gameday the user may not edit', () => {
    expect(journeeLabel({ ...journee, authorized: false }, 'fr')).toContain('🔒')
  })
})
