/**
 * What a shield of app2 offers to share (FEATURE_MEDAL_SHARING.md § 5.1): one attribution opens the Médaille window at
 * once; several (a counter « ×n », the two referees of a game) are listed first. A choice without label is named
 * after its holder, read from api2 when the list opens.
 */
export interface MedalShareChoice {
  token: string
  label?: string
}

export interface MedalShareTarget {
  code: string
  choices: MedalShareChoice[]
}

/** Game summary of api2 for a counter (`games` of the team medals, § 11.2) */
export interface MedalShareGame {
  date: string
  team_a: { label: string } | null
  team_b: { label: string } | null
  score_a: number | null
  score_b: number | null
  share_tokens?: string[]
}

/** British English, so that a date reads « 13 March 2027 » like on the cards (§ 4.1). */
const DATE_LANGUAGES: Record<string, string> = { en: 'en-GB', fr: 'fr-FR' }

/** « 13 mars 2027 », « 13 March 2027 » */
export function shareDate(date: string, locale: string): string {
  return new Intl.DateTimeFormat(DATE_LANGUAGES[locale] ?? locale, { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' }).format(Date.parse(date))
}

/** The attributions of a counter, labelled by their game: « 13 mars 2027 · Acigné 5–2 Agen ». */
export function gameChoices(games: readonly MedalShareGame[], locale: string): MedalShareChoice[] {
  return games.flatMap(game => (game.share_tokens ?? []).map(token => ({
    token,
    label: `${shareDate(game.date, locale)} · ${game.team_a?.label ?? '—'} ${game.score_a ?? ''}–${game.score_b ?? ''} ${game.team_b?.label ?? '—'}`,
  })))
}

/** A target, or null when api2 sent no token (nothing to share: the shield stays plain). */
export function shareTarget(code: string, choices: readonly MedalShareChoice[]): MedalShareTarget | null {
  return choices.length ? { code, choices: [...choices] } : null
}
