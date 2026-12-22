import { describe, expect, it } from 'vitest'
import { canCreateSurclassement, surclassementAccess } from '../../utils/surclassementAccess'

// FEATURE_SURCLASSEMENTS_CNA.md § 4 : profils 1 et 2 sur les lignes KPI, profil 1 seul (avec alerte) sur les lignes PCE,
// profil 3 et suivants en consultation.
describe('surclassement: who may edit what', () => {
  it('profiles 1 and 2 create a surclassement, the others do not', () => {
    expect([1, 2, 3, 4, 7, 10].map(canCreateSurclassement)).toEqual([true, true, false, false, false, false])
  })

  it('a KPI row is editable by profiles 1 and 2 without any alert', () => {
    expect([1, 2].map(profile => surclassementAccess(profile, 'KPI'))).toEqual(['edit', 'edit'])
  })

  it('a PCE row is editable by profile 1 only, with the overwrite alert; read-only for profile 2', () => {
    expect(surclassementAccess(1, 'PCE')).toBe('edit-with-alert')
    expect(surclassementAccess(2, 'PCE')).toBe('read')
  })

  it('profiles 3 and above only read, whatever the source', () => {
    expect([3, 5, 10].flatMap(profile => [surclassementAccess(profile, 'KPI'), surclassementAccess(profile, 'PCE')]))
      .toEqual(['read', 'read', 'read', 'read', 'read', 'read'])
  })
})
