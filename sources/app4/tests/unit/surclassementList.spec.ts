import { describe, expect, it } from 'vitest'
import { surclassementListParams, surclassementRowActions } from '../../utils/surclassementList'

// PAGE_SURCLASSEMENTS.md § 4, critères 4 à 6 et 8.
describe('surclassement list: actions offered on a row', () => {
  const row = (source: 'PCE' | 'KPI', statut: 'DEM' | 'VAL' | 'REF') => ({ source, statut })

  it('offers to approve, refuse or delete a pending KPI request to profiles 1 and 2', () => {
    expect(surclassementRowActions(2, row('KPI', 'DEM'))).toEqual(['validate', 'refuse', 'delete'])
  })

  it('does not offer the state the row already has', () => {
    expect(surclassementRowActions(1, row('KPI', 'VAL'))).toEqual(['refuse', 'delete'])
    expect(surclassementRowActions(1, row('KPI', 'REF'))).toEqual(['validate', 'delete'])
  })

  it('offers nothing on a PCE row to profile 2, but does to profile 1', () => {
    expect(surclassementRowActions(2, row('PCE', 'VAL'))).toEqual([])
    expect(surclassementRowActions(1, row('PCE', 'VAL'))).toEqual(['refuse', 'delete'])
  })

  it('offers nothing to profiles 3 and above', () => {
    expect(surclassementRowActions(3, row('KPI', 'DEM'))).toEqual([])
  })
})

describe('surclassement list: query parameters', () => {
  it('sends the season and only the filters in use, so the exports contain the listed rows', () => {
    expect(surclassementListParams('2027', { statut: '', source: '', search: '  ' })).toEqual({ saison: '2027' })
    expect(surclassementListParams('2027', { statut: 'DEM', source: 'KPI', search: ' martin ' }))
      .toEqual({ saison: '2027', statut: 'DEM', source: 'KPI', q: 'martin' })
  })
})
