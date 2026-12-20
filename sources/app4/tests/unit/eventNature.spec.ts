// Unit test: nature des événements dans la page Événements (FEATURE_EVENT_NATURE.md NAT-07).
import { describe, expect, it } from 'vitest'
import { natureDisplay, natureToSave, UNCONFIRMED_NATURE } from '../../utils/eventNature'

const options = [{ code: 'FINAL_SINGLE', label: 'Finale de championnat' }, { code: 'DAY_MULTI', label: 'Journée multiple' }]

describe('natureDisplay (NAT-07)', () => {
  it('shows a proposal until it is confirmed', () => {
    expect(natureDisplay({ nature: null, proposedNature: 'DAY_MULTI', effectiveNature: 'DAY_MULTI' }, options))
      .toEqual({ label: 'Journée multiple', proposed: true })
  })

  it('shows the confirmed nature over the proposal', () => {
    expect(natureDisplay({ nature: 'FINAL_SINGLE', proposedNature: 'DAY_MULTI', effectiveNature: 'FINAL_SINGLE' }, options))
      .toEqual({ label: 'Finale de championnat', proposed: false })
  })

  it('shows nothing for an event without gamedays, and the code when the catalogue is not loaded', () => {
    expect(natureDisplay({ nature: null, proposedNature: null, effectiveNature: null }, options)).toBeNull()
    expect(natureDisplay({ nature: 'OTHER', proposedNature: null, effectiveNature: 'OTHER' }, [])).toEqual({ label: 'OTHER', proposed: false })
  })
})

describe('natureToSave (NAT-06)', () => {
  it('sends null for « not confirmed » and the code otherwise', () => {
    expect(natureToSave(UNCONFIRMED_NATURE)).toBeNull()
    expect(natureToSave('CUP_FINAL')).toBe('CUP_FINAL')
  })
})
