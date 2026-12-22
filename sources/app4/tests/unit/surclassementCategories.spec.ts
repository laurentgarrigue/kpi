import { describe, expect, it } from 'vitest'
import { offeredCategories } from '../../utils/surclassementCategories'

// PAGE_SURCLASSEMENTS.md § 6 : une saison propose les catégories actives déjà commencées.
const category = (id: number, saisonDebut: string, active = true) => ({ id, libelle: `C${id}`, saisonDebut, active })
const all = [category(1, '2027'), category(2, '2027', false), category(3, '2028')]

describe('surclassement categories offered for a season', () => {
  it('keeps the active ones already started', () => {
    expect(offeredCategories(all, '2027').map(c => c.id)).toEqual([1])
    expect(offeredCategories(all, '2028').map(c => c.id)).toEqual([1, 3])
    expect(offeredCategories(all, '2026')).toEqual([])
  })

  it('also keeps the category a request already has, even disabled', () => {
    expect(offeredCategories(all, '2027', 2).map(c => c.id)).toEqual([1, 2])
  })
})
