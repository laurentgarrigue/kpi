// Admin page of the national club ranking (PAGE_CLASSEMENT_NATIONAL_CLUBS.md § 8): pure display rules.
import { describe, expect, it } from 'vitest'
import { addParam, alertGroupRule, alertLinks, articleGroups, groupAlerts, linesCsv, paramsTemplate, parseCodes, seasonActions, standingsCsv, unknownParams, unresolvedOfficials, type ClubRankingRule, type ParamSpec, type RankingAlert, type RuleParamSpec, teamLinks, type DetailLine } from '../../utils/clubRanking'

const rule = (article: string, rank: number, points = 10): ClubRankingRule => ({
  id: rank, code: `${article}.${rank}`, article, rank, label: `Rubrique ${article}.${rank}`, short_label: `R${rank}`, points, type: 'TEAM_OF_CLUB', params: {}, note: '',
})

const alert = (kind: string, blocking = false, context: Record<string, unknown> = {}): RankingAlert => ({ kind, message: kind, rule: null, blocking, context })

describe('columns of the ranking', () => {
  it('groups the rules by article, in the order of the annex (7.4.10 after 7.4.9)', () => {
    const groups = articleGroups([rule('7.4', 10), rule('7.1', 2), rule('7.4', 9), rule('7.1', 1)])
    expect(groups.map(group => group.article)).toEqual(['7.1', '7.4'])
    expect(groups[1]!.rules.map(item => item.code)).toEqual(['7.4.9', '7.4.10'])
  })
})

describe('life cycle of a season (§ 8)', () => {
  it('computes while draft or computed, validates an up-to-date calculation, publishes a validated one', () => {
    expect(seasonActions({ status: 'draft', stale: false, computed_at: null })).toMatchObject({ compute: true, validate: false, publish: false, reopen: false })
    expect(seasonActions({ status: 'computed', stale: false, computed_at: 'x' })).toMatchObject({ compute: true, validate: true })
    expect(seasonActions({ status: 'computed', stale: true, computed_at: 'x' }).validate).toBe(false)
    expect(seasonActions({ status: 'validated', stale: false, computed_at: 'x' })).toMatchObject({ editable: false, compute: false, publish: true, reopen: true })
    expect(seasonActions({ status: 'published', stale: false, computed_at: 'x' })).toMatchObject({ editable: false, publish: false, reopen: true })
  })
})

describe('alerts of a calculation', () => {
  it('shows the blocking alerts first, grouped by kind', () => {
    const groups = groupAlerts([alert('organiser_unknown'), alert('ranking_not_published', true), alert('organiser_unknown')])
    expect(groups.map(group => [group.kind, group.items.length, group.blocking])).toEqual([['ranking_not_published', 1, true], ['organiser_unknown', 2, false]])
  })

  it('CNC-37: groups the alerts of each rule apart and names the rule', () => {
    const selection = (ruleCode: string | null): RankingAlert => ({ ...alert('selection_team'), rule: ruleCode })
    const groups = groupAlerts([selection('7.1.1'), selection('7.1.3'), selection('7.1.1'), alert('multi_club_team')])
    expect(groups.map(group => [group.kind, group.rule, group.items.length])).toEqual([['multi_club_team', null, 1], ['selection_team', '7.1.1', 2], ['selection_team', '7.1.3', 1]])
    expect(alertGroupRule('7.1.1', [rule('7.1', 1)])).toBe('7.1.1 R1')
    expect(alertGroupRule('7.9.9', [rule('7.1', 1)])).toBe('7.9.9')
    expect(alertGroupRule(null, [rule('7.1', 1)])).toBeNull()
  })

  it('lists the officials to match with a licensee', () => {
    expect(unresolvedOfficials([alert('official_unresolved', false, { name: 'MARTIN Paul', gamedays: [3], candidates: [1, 2] }), alert('selection_team')]))
      .toEqual([{ name: 'MARTIN Paul', gamedays: [3], competitions: {}, candidates: [1, 2] }])
  })
})

describe('links of an alert', () => {
  it('points to the gamedays and to the competition of the alert', () => {
    expect(alertLinks(alert('organiser_unknown', false, { gamedays: [12, 13], gameday_competitions: { 12: 'N1D', 13: 'N1D' } })).map(link => link.to)).toEqual(['/gamedays?competition=N1D&search=12', '/gamedays?competition=N1D&search=13'])
    expect(alertLinks(alert('gameday_without_date', false, { gameday: 7 })).map(link => link.label)).toEqual(['#7'])
    expect(alertLinks(alert('ranking_not_published', true, { category: 'N1D', competition: 'N1D' }))).toEqual([{ label: 'N1D', to: '/competitions?search=N1D' }])
    expect(alertLinks(alert('after_season'))).toEqual([])
  })
})

describe('codes and exports', () => {
  it('reads competition codes separated by commas or spaces', () => {
    expect(parseCodes(' n15*, N15A  cf15;')).toEqual(['N15*', 'N15A', 'CF15'])
  })

  it('exports the ranking with one column per rule and the lines of detail', () => {
    const headers = { rank: 'Rang', club: 'Club', number: 'N°', department: 'Dpt', region: 'Région', total: 'Total' }
    const text = standingsCsv([{ rank: 1, club: '5006', label: 'CANOE CLUB D\'AVRANCHES', department: 'Manche', region: 'Normandie', total: 30, by_rule: { '7.1.1': 20, '7.1.3': 10 } }], [rule('7.1', 3), rule('7.1', 1), rule('7.2', 1)], headers)
    expect(text.split('\n')).toEqual(['Rang;Club;N°;Dpt;Région;7.1.1;7.1.3;7.2.1;Total', '1;CANOE CLUB D\'AVRANCHES;5006;Manche;Normandie;20;10;;30'])
    const detail = linesCsv([{ rule: '7.1.1', club: '5006', points: 20, reason: 'Équipe "Avranches I"; U15', source_type: 'team', source_id: '1:U15', matric: null }], () => 'Avranches', { rule: 'Rubrique', club: 'Club', number: 'N°', points: 'Points', reason: 'Motif' })
    expect(detail.split('\n')[1]).toBe('7.1.1;Avranches;5006;20;"Équipe ""Avranches I""; U15"')
  })
})

describe('help to fill the parameters (JSON) of a rule', () => {
  const flag: RuleParamSpec = { name: 'ententes', type: 'bool', required: false, default: true, values: [true, false], description: 'Ententes' }
  const choice: RuleParamSpec = { name: 'presence', type: 'choice', required: false, default: 'played', values: ['played', 'roster'], description: 'Présence' }
  const required: RuleParamSpec = { name: 'unit', type: 'choice', required: true, default: null, values: ['club', 'licensee'], description: 'Unité' }
  const list: RuleParamSpec = { name: 'exclude_rules', type: 'list', required: false, default: [], example: ['7.3.1'], description: 'Exclusions' }
  const spec: ParamSpec = { description: 'Test', template: { unit: 'club' }, params: [flag, choice, required, list] }

  it('offers the template of the type as formatted JSON, an empty object included', () => {
    expect(paramsTemplate(spec)).toBe('{\n  "unit": "club"\n}')
    expect(paramsTemplate({ ...spec, template: [] as unknown as Record<string, unknown> })).toBe('{}')
  })

  it('adds a parameter with its default, else its example, else its first value, keeping the others', () => {
    expect(JSON.parse(addParam('{"unit":"club"}', flag))).toEqual({ unit: 'club', ententes: true })
    expect(JSON.parse(addParam('{}', list))).toEqual({ exclude_rules: ['7.3.1'] })
    expect(JSON.parse(addParam('{}', required))).toEqual({ unit: 'club' })
  })

  it('does not overwrite a parameter already set and leaves an invalid JSON untouched', () => {
    expect(JSON.parse(addParam('{"ententes":false}', flag))).toEqual({ ententes: false })
    expect(addParam('{oops', flag)).toBe('{oops')
  })

  it('lists the parameters that the type does not know, empty while the JSON is invalid', () => {
    expect(unknownParams('{"unit":"club","entente":true}', spec)).toEqual(['entente'])
    expect(unknownParams('{"unit":"club"}', spec)).toEqual([])
    expect(unknownParams('{oops', spec)).toEqual([])
  })
})

describe('justification of a cell', () => {
  const line = (teams?: { id: number, competition: string }[]): DetailLine => ({ rule: '7.1.1', club: '5635', points: 20, reason: 'Équipe', source_type: 'team', source_id: '7:U18', matric: null, teams })

  it('CNC-38: links a team line to the composition of each engagement of the team', () => {
    expect(teamLinks(line([{ id: 11, competition: 'N18A' }, { id: 12, competition: 'N18' }]))).toEqual([{ label: 'N18A', to: '/presence/team/11' }, { label: 'N18', to: '/presence/team/12' }])
    expect(teamLinks(line([]))).toEqual([])
    expect(teamLinks(line())).toEqual([])
  })
})
