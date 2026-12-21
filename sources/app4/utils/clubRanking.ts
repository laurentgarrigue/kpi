/**
 * Admin page of the national club ranking (DOC/specs/PAGE_CLASSEMENT_NATIONAL_CLUBS.md § 8): pure display rules —
 * columns of the ranking, actions of the life cycle, alerts, CSV exports.
 */

export type SeasonStatus = 'draft' | 'computed' | 'validated' | 'published'

export interface ClubRankingRule {
  id: number
  code: string
  article: string
  rank: number
  label: string
  short_label: string
  points: number
  type: string
  params: Record<string, unknown>
  note: string
}

/** Documentation of one parameter of a calculation type, served by api2 (`param_specs` of the season overview). */
export interface RuleParamSpec {
  name: string
  type: 'bool' | 'choice' | 'list' | 'int'
  required: boolean
  default: unknown
  values?: unknown[]
  example?: unknown
  description: string
}

export interface ParamSpec {
  description: string
  template: Record<string, unknown>
  params: RuleParamSpec[]
}

export interface ClubRankingCategory {
  id: number
  code: string
  label: string
  entry_codes: string[]
  final_code: string | null
  regular_code: string | null
}

export interface StandingRow {
  rank: number
  club: string
  label: string
  department: string
  region: string
  total: number
  by_rule: Record<string, number>
}

export interface DetailLine {
  rule: string
  club: string
  points: number
  reason: string
  source_type: string
  source_id: string
  matric: number | null
  /** Engagements of the team of a team line, to open its composition (CNC-38) */
  teams?: { id: number, competition: string }[]
}

export interface RankingAlert {
  kind: string
  message: string
  rule: string | null
  blocking: boolean
  context: Record<string, unknown>
}

export interface SeasonState {
  status: SeasonStatus
  stale: boolean
  computed_at: string | null
}

export const MANUAL_TYPE = 'MANUAL_LIST'
const EDITABLE: readonly SeasonStatus[] = ['draft', 'computed']
const CSV_SEPARATOR = ';'

/** The rules grouped by article (7.1 … 7.4), for the two header rows of the ranking table. */
export function articleGroups(rules: ClubRankingRule[]): { article: string, rules: ClubRankingRule[] }[] {
  const groups = new Map<string, ClubRankingRule[]>()
  for (const rule of [...rules].sort(compareRules)) {
    groups.set(rule.article, [...(groups.get(rule.article) ?? []), rule])
  }
  return [...groups].map(([article, items]) => ({ article, rules: items }))
}

export function compareRules(a: { article: string, rank: number }, b: { article: string, rank: number }): number {
  return a.article === b.article ? a.rank - b.rank : a.article.localeCompare(b.article, 'fr', { numeric: true })
}

/** Actions of the life cycle (§ 8): what the page may offer for the season as it is. */
export function seasonActions(season: SeasonState) {
  const editable = EDITABLE.includes(season.status)
  return {
    editable,
    compute: editable,
    validate: season.status === 'computed' && !season.stale,
    publish: season.status === 'validated',
    reopen: season.status === 'validated' || season.status === 'published',
  }
}

/** Blocking alerts first, then by kind; each kind with its alerts, for the review. */
export interface AlertGroup { kind: string, rule: string | null, blocking: boolean, items: RankingAlert[] }

/** The alerts by kind and by rule (CNC-37), the blocking ones first. */
export function groupAlerts(alerts: RankingAlert[]): AlertGroup[] {
  const groups = new Map<string, AlertGroup>()
  for (const alert of alerts) {
    const key = `${alert.kind}|${alert.rule ?? ''}`
    const group = groups.get(key) ?? { kind: alert.kind, rule: alert.rule, blocking: false, items: [] }
    group.items.push(alert)
    group.blocking ||= alert.blocking
    groups.set(key, group)
  }
  return [...groups.values()]
    .sort((a, b) => Number(b.blocking) - Number(a.blocking) || a.kind.localeCompare(b.kind) || (a.rule ?? '').localeCompare(b.rule ?? '', undefined, { numeric: true }))
}

/** « 7.1.1 Équipe N1D… » for the title of a group of alerts, null when the alerts belong to no rule. */
export function alertGroupRule(code: string | null, rules: ClubRankingRule[]): string | null {
  if (code === null) {
    return null
  }
  const rule = rules.find(item => item.code === code)
  return rule ? `${code} ${rule.short_label}` : code
}

export interface AlertLink { label: string, to: string }

/** Link to a gameday in the Phases page: it needs the competition, the page lists nothing without one. */
export function gamedayLink(id: number, competition?: string): AlertLink {
  return { label: `#${id}`, to: `/gamedays?${competition ? `competition=${encodeURIComponent(competition)}&` : ''}search=${id}` }
}

/** Links to the gamedays and the competition an alert is about, to open in the admin pages. */
export function alertLinks(alert: RankingAlert): AlertLink[] {
  const gamedays = [...((alert.context.gamedays as number[] | undefined) ?? []), ...(typeof alert.context.gameday === 'number' ? [alert.context.gameday] : [])]
  const competitions = (alert.context.gameday_competitions as Record<string, string> | undefined) ?? {}
  const competition = typeof alert.context.competition === 'string' ? alert.context.competition : null
  return [
    ...gamedays.map(id => gamedayLink(id, competitions[String(id)])),
    ...(competition ? [{ label: competition, to: `/competitions?search=${encodeURIComponent(competition)}` }] : []),
  ]
}

/** Links to the composition of each engagement of the team a line of detail is about (CNC-38). */
export function teamLinks(line: DetailLine): AlertLink[] {
  return (line.teams ?? []).map(team => ({ label: team.competition, to: `/presence/team/${team.id}` }))
}

/** Names of gameday officials still to match with a licensee (N-5). */
export function unresolvedOfficials(alerts: RankingAlert[]): { name: string, gamedays: number[], competitions: Record<string, string>, candidates: number[] }[] {
  return alerts
    .filter(alert => alert.kind === 'official_unresolved')
    .map(alert => ({
      name: String(alert.context.name ?? ''),
      gamedays: (alert.context.gamedays as number[] | undefined) ?? [],
      competitions: (alert.context.gameday_competitions as Record<string, string> | undefined) ?? {},
      candidates: (alert.context.candidates as number[] | undefined) ?? [],
    }))
}

/** « N15*, N15A  CF15 » → ['N15*', 'N15A', 'CF15'] */
export function parseCodes(text: string): string[] {
  return text.split(/[\s,;]+/).map(code => code.trim().toUpperCase()).filter(code => code !== '')
}

function csvCell(value: string | number): string {
  const text = String(value)
  return /[";\n]/.test(text) ? `"${text.replaceAll('"', '""')}"` : text
}

function csv(rows: (string | number)[][]): string {
  return rows.map(row => row.map(csvCell).join(CSV_SEPARATOR)).join('\n')
}

/** The ranking as the calculation tab of the workbook: one column per rule (§ 8 step 3, export tableur). */
export function standingsCsv(standings: StandingRow[], rules: ClubRankingRule[], headers: { rank: string, club: string, number: string, department: string, region: string, total: string }): string {
  const ordered = [...rules].sort(compareRules)
  return csv([
    [headers.rank, headers.club, headers.number, headers.department, headers.region, ...ordered.map(rule => rule.code), headers.total],
    ...standings.map(row => [row.rank, row.label, row.club, row.department, row.region, ...ordered.map(rule => row.by_rule[rule.code] ?? ''), row.total]),
  ])
}

/** Every line of detail, to justify each point. */
export function linesCsv(lines: DetailLine[], clubLabel: (code: string) => string, headers: { rule: string, club: string, number: string, points: string, reason: string }): string {
  return csv([
    [headers.rule, headers.club, headers.number, headers.points, headers.reason],
    ...lines.map(line => [line.rule, clubLabel(line.club), line.club, line.points, line.reason]),
  ])
}

/** The JSON of the parameters of a type, ready to edit; api2 serves an empty template as `[]`. */
export function paramsTemplate(spec: ParamSpec): string {
  return JSON.stringify(Array.isArray(spec.template) ? {} : spec.template, null, 2)
}

/** Value written by « add »: the default, else an example, else the first allowed value. */
function suggestedValue(param: RuleParamSpec): unknown {
  if (param.default !== null && param.default !== undefined && !(Array.isArray(param.default) && param.default.length === 0)) {
    return param.default
  }
  return param.example ?? param.values?.[0] ?? null
}

function parseObject(json: string): Record<string, unknown> | null {
  try {
    const parsed = JSON.parse(json)
    return parsed !== null && typeof parsed === 'object' && !Array.isArray(parsed) ? parsed : null
  }
  catch {
    return null
  }
}

/** Adds a parameter to the JSON of a rule; leaves it as typed when it is not valid JSON or when the parameter is already set. */
export function addParam(json: string, param: RuleParamSpec): string {
  const current = parseObject(json)
  if (current === null || param.name in current) {
    return json
  }
  return JSON.stringify({ ...current, [param.name]: suggestedValue(param) }, null, 2)
}

/** Parameters written in the JSON that the type ignores (a typo would have no effect): api2 refuses them at the calculation. */
export function unknownParams(json: string, spec: ParamSpec): string[] {
  const current = parseObject(json)
  const known = new Set(spec.params.map(param => param.name))
  return current === null ? [] : Object.keys(current).filter(name => !known.has(name))
}
