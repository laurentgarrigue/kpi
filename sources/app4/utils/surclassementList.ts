/**
 * Page Surclassements (DOC/specs/PAGE_SURCLASSEMENTS.md). api2 filtre, trie et compte ; ici seulement les boutons
 * proposés sur une ligne et les paramètres envoyés (les mêmes pour la liste et les exports).
 */
import { surclassementAccess } from './surclassementAccess'
import type { SurclassementSource, SurclassementStatus } from './surclassementAccess'

export type SurclassementRowAction = 'validate' | 'refuse' | 'delete'

export interface SurclassementFilters {
  statut: '' | SurclassementStatus
  source: '' | SurclassementSource
  search: string
}

export function surclassementRowActions(
  profile: number,
  row: { source: SurclassementSource, statut: SurclassementStatus },
): SurclassementRowAction[] {
  if (surclassementAccess(profile, row.source) === 'read') return []
  const actions: SurclassementRowAction[] = []
  if (row.statut !== 'VAL') actions.push('validate')
  if (row.statut !== 'REF') actions.push('refuse')
  actions.push('delete')

  return actions
}

export function surclassementListParams(season: string, filters: SurclassementFilters): Record<string, string> {
  const entries = { saison: season, statut: filters.statut, source: filters.source, q: filters.search.trim() }

  return Object.fromEntries(Object.entries(entries).filter(([, value]) => value !== ''))
}
