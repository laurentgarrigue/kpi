import type { GameJournee } from '~/types/games'

const formatDate = (date: string, locale: string): string =>
  locale === 'fr'
    ? new Date(`${date}T00:00:00`).toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric' })
    : date

/** Text of a gameday or phase in the selects: the phase of a cup, otherwise the date and place. */
export const journeeLabel = (journee: GameJournee, locale: string): string => {
  const lock = journee.authorized === false ? ' 🔒' : ''
  const head = `[${journee.id}] ${journee.codeCompetition}`
  if (journee.codeTypeclt === 'CP') return `${head} (${journee.etape}) ${journee.phase || ''}${lock}`
  return `${head} ${journee.dateDebut ? formatDate(journee.dateDebut, locale) : ''} ${journee.lieu || ''}${lock}`
}
