/**
 * Catégories de surclassement (DOC/specs/PAGE_SURCLASSEMENTS.md § 6). Informatives ; api2 vérifie le choix.
 */
export interface SurclassementCategory {
  id: number
  libelle: string
  saisonDebut: string
  active: boolean
}

/** Les catégories actives déjà commencées pour la saison, plus celle que la demande porte déjà. */
export function offeredCategories(categories: SurclassementCategory[], season: string, currentId: number | null = null) {
  return categories.filter(category => category.id === currentId || (category.active && category.saisonDebut <= season))
}
