// Nature des événements (FEATURE_EVENT_NATURE.md NAT-05 à NAT-07) : le catalogue vient de l'API
// (GET /admin/events/natures), app4 ne fait qu'afficher et renvoyer un code.

export interface EventNatureOption {
  code: string
  label: string
}

export interface EventNatureFields {
  nature: string | null
  proposedNature: string | null
  effectiveNature: string | null
}

export interface EventNatureDisplay {
  label: string
  proposed: boolean
}

/** Valeur du sélecteur pour « Non confirmée » : la proposition de KPI s'applique. */
export const UNCONFIRMED_NATURE = ''

/** Ce que la colonne « Nature » affiche : la nature effective, marquée « proposée » tant qu'elle n'est pas confirmée. */
export function natureDisplay(event: EventNatureFields, options: EventNatureOption[]): EventNatureDisplay | null {
  if (!event.effectiveNature) return null
  const label = options.find(option => option.code === event.effectiveNature)?.label ?? event.effectiveNature
  return { label, proposed: event.nature === null }
}

/** Code envoyé à l'API depuis le sélecteur : null retire la confirmation. */
export function natureToSave(selected: string): string | null {
  return selected === UNCONFIRMED_NATURE ? null : selected
}
