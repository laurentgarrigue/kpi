// Officials column of the Phases page (PAGE_JOURNEES_PHASES.md § 3.3 bis, GDY-OFF-02).
import { describe, expect, it } from 'vitest'
import { officialsSummary, registrationManagersLabel } from '../../utils/gamedayOfficials'

const officials = {
  responsableInsc: 'DUPONT Anne (1)',
  responsablesInsc: ['DUPONT Anne (1)', 'MARTIN Paul (2)'],
  responsableR1: 'DURAND Luc (3)',
  delegue: null,
  chefArbitre: 'PETIT Zoé (4)',
}

describe('gameday officials summary', () => {
  it('GDY-OFF-02: lists every RC, separated by « / », then R1, delegate and chief referee', () => {
    expect(officialsSummary(officials)).toBe('RC: DUPONT Anne (1) / MARTIN Paul (2), R1: DURAND Luc (3), Ref: PETIT Zoé (4)')
    expect(registrationManagersLabel(officials)).toBe('DUPONT Anne (1) / MARTIN Paul (2)')
  })

  it('GDY-OFF-02: without any official, a dash', () => {
    expect(officialsSummary({ responsableInsc: null, responsablesInsc: [], responsableR1: null, delegue: null, chefArbitre: null })).toBe('-')
    expect(registrationManagersLabel({ responsableInsc: null, responsablesInsc: [] })).toBe('')
  })

  it('falls back to the legacy RC column when api2 sends no list', () => {
    expect(registrationManagersLabel({ responsableInsc: 'DUPONT Anne (1)' })).toBe('DUPONT Anne (1)')
  })
})
