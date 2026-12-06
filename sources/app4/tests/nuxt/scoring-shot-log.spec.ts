// PAGE_SCORING.md §0.19 T6 — the shot log: totals of each team on its pitch side, the last shots and saves, each removable.
import { beforeEach, describe, expect, it } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import ShotLog from '../../components/scoring/ShotLog.vue'
import type { ScoringPlayer, ScoringShot } from '../../types/scoring'
import { t } from './helpers'

const shot = (uid: string, kind: ScoringShot['kind'], team: ScoringShot['team'], overrides: Partial<ScoringShot> = {}): ScoringShot => ({
  uid, kind, team, period: 'M1', tpsJeu: '06:42', player: null, number: null, ...overrides,
})
const player = (team: 'A' | 'B', numero: number, matric: number): ScoringPlayer => ({ matric, nom: 'N' + matric, prenom: 'P', numero, capitaine: '-', team })
const players = { A: [player('A', 1, 101), player('A', 8, 108)], B: [player('B', 5, 205)] }
const base = { canScore: true, leftTeam: 'A' as const, players }
const rows = (wrapper: Awaited<ReturnType<typeof mountSuspended>>) => wrapper.findAll('li')

// The « Masquer » choice is kept on the device: every test starts with the block shown.
beforeEach(() => localStorage.removeItem('kpi.scoring.shotLogHidden'))

describe('ScoringShotLog (§0.19)', () => {
  it('gives the totals of each team (SHOT-10)', async () => {
    const shots = [shot('1', 'SHOT', 'A'), shot('2', 'SHOT', 'A'), shot('3', 'SHOT', 'A'), shot('4', 'SAVE', 'B'), shot('5', 'SHOT', '')]
    const wrapper = await mountSuspended(ShotLog, { props: { ...base, shots } })
    expect(wrapper.find('[data-totals="A"]').text()).toContain(t('scoring.shots.shots_total', { n: 3 }))
    expect(wrapper.find('[data-totals="B"]').text()).toContain(t('scoring.shots.saves_total', { n: 1 }))
    expect(wrapper.text()).toContain(t('scoring.shots.unknown_count', { n: 1 }))
  })

  it('puts each team on its pitch side, like the rosters', async () => {
    const order = async (leftTeam: 'A' | 'B') => {
      const wrapper = await mountSuspended(ShotLog, { props: { ...base, leftTeam, shots: [] } })
      return ['A', 'B'].map(team => wrapper.find(`[data-totals="${team}"]`).attributes('data-side'))
    }
    expect(await order('A')).toEqual(['left', 'right'])
    expect(await order('B')).toEqual(['right', 'left'])
  })

  it('lists the newest first, with its team letter and number, the newest highlighted', async () => {
    const shots = [shot('new', 'SAVE', 'B', { number: 1 }), shot('old', 'SHOT', 'A')]
    const wrapper = await mountSuspended(ShotLog, { props: { ...base, shots, highlightUid: 'new' } })
    expect(rows(wrapper)[0]!.text()).toContain(t('scoring.shots.save'))
    expect(rows(wrapper)[0]!.text()).toContain('B')
    expect(rows(wrapper)[0]!.text()).toContain('1')
    expect(rows(wrapper)[0]!.attributes('data-highlight')).toBe('true')
    expect(rows(wrapper)[1]!.attributes('data-highlight')).toBeUndefined()
  })

  it('marks a shot without team (SHOT-04)', async () => {
    const wrapper = await mountSuspended(ShotLog, { props: { ...base, shots: [shot('1', 'SHOT', '')] } })
    expect(rows(wrapper)[0]!.text()).toContain(t('scoring.shots.unknown_team'))
  })

  it('gives its team to a line without team with the A and B buttons (SHOT-18)', async () => {
    const wrapper = await mountSuspended(ShotLog, { props: { ...base, shots: [shot('x', 'SHOT', ''), shot('y', 'SAVE', 'A')] } })
    const teamButtons = rows(wrapper)[0]!.findAll('[data-set-team]')
    expect(teamButtons.map(b => b.text())).toEqual(['A', 'B'])
    await teamButtons[1]!.trigger('click')
    expect(wrapper.emitted('set-team')).toEqual([['x', 'B', null]])
    expect(rows(wrapper)[1]!.find('[data-set-team]').exists()).toBe(false)
  })

  it('switches a line to the other team with a click on its letter, the number looked up again (SHOT-21)', async () => {
    const shots = [shot('t', 'SHOT', 'A', { number: 5, player: '999' }), shot('s', 'SAVE', 'A', { number: 9, player: '998' }), shot('b', 'SHOT', 'B')]
    const wrapper = await mountSuspended(ShotLog, { props: { ...base, shots } })
    const letter = (row: number) => rows(wrapper)[row]!.find('[data-switch-team]')
    expect(letter(0).text()).toBe('A')
    await letter(0).trigger('click')
    await letter(1).trigger('click')
    await letter(2).trigger('click')
    expect(wrapper.emitted('set-team')).toEqual([['t', 'B', players.B[0]], ['s', 'B', null], ['b', 'A', null]])
  })

  it('keeps the letter as text without the right to score', async () => {
    const wrapper = await mountSuspended(ShotLog, { props: { ...base, canScore: false, shots: [shot('t', 'SHOT', 'A')] } })
    expect(wrapper.find('[data-switch-team]').exists()).toBe(false)
    expect(rows(wrapper)[0]!.text()).toContain('A')
  })

  it('offers no team buttons without the right to score', async () => {
    const wrapper = await mountSuspended(ShotLog, { props: { ...base, canScore: false, shots: [shot('x', 'SHOT', '')] } })
    expect(wrapper.find('[data-set-team]').exists()).toBe(false)
  })

  it('removes a line with its bin (SHOT-11)', async () => {
    const wrapper = await mountSuspended(ShotLog, { props: { ...base, shots: [shot('x', 'SHOT', 'A')] } })
    await wrapper.find(`button[aria-label="${t('scoring.shots.remove')}"]`).trigger('click')
    expect(wrapper.emitted('remove')).toEqual([['x']])
  })

  it('offers no bin without the right to score', async () => {
    const wrapper = await mountSuspended(ShotLog, { props: { ...base, canScore: false, shots: [shot('x', 'SHOT', 'A')] } })
    expect(wrapper.find(`button[aria-label="${t('scoring.shots.remove')}"]`).exists()).toBe(false)
  })

  it('shows the « n° ? » prompt while a number may still be typed (SHOT-05)', async () => {
    const wrapper = await mountSuspended(ShotLog, { props: { ...base, shots: [shot('x', 'SHOT', 'A')], numberPrompt: { uid: 'x', digits: '2', unknown: null } } })
    expect(wrapper.find('[data-number-prompt]').text()).toContain(t('scoring.shots.number_prompt'))
    expect(wrapper.find('[data-number-prompt]').text()).toContain('2')
  })

  it('says when the number typed is not on the roster (SHOT-08)', async () => {
    const wrapper = await mountSuspended(ShotLog, { props: { ...base, shots: [shot('x', 'SHOT', 'A')], numberPrompt: { uid: 'x', digits: '', unknown: 23 } } })
    expect(wrapper.text()).toContain(t('scoring.shots.number_unknown', { n: 23 }))
  })

  describe('Tout voir, Masquer/Afficher (SHOT-16)', () => {
    const seven = Array.from({ length: 7 }, (_, i) => shot(String(i), 'SHOT', 'A'))
    const button = (wrapper: Awaited<ReturnType<typeof mountSuspended>>, label: string) =>
      wrapper.findAll('button').find(b => b.text().startsWith(label))

    it('shows the last five, then all of them with « Tout voir »', async () => {
      const wrapper = await mountSuspended(ShotLog, { props: { ...base, shots: seven } })
      expect(rows(wrapper)).toHaveLength(5)
      await button(wrapper, t('scoring.shots.show_all', { n: 7 }))!.trigger('click')
      expect(rows(wrapper)).toHaveLength(7)
      await button(wrapper, t('scoring.shots.show_recent'))!.trigger('click')
      expect(rows(wrapper)).toHaveLength(5)
    })

    it('offers no « Tout voir » while every shot is listed', async () => {
      const wrapper = await mountSuspended(ShotLog, { props: { ...base, shots: seven.slice(0, 3) } })
      expect(button(wrapper, t('scoring.shots.show_recent'))).toBeUndefined()
      expect(wrapper.text()).not.toContain(t('scoring.shots.show_all', { n: 3 }))
    })

    it('folds the whole block on its title, and remembers it', async () => {
      const shots = [...seven, shot('x', 'SAVE', '')]
      const wrapper = await mountSuspended(ShotLog, { props: { ...base, shots } })
      await button(wrapper, t('scoring.shots.hide'))!.trigger('click')
      expect(rows(wrapper)).toHaveLength(0)
      expect(wrapper.find('[data-totals]').exists()).toBe(false)
      expect(wrapper.text()).toContain(t('scoring.shots.title'))
      expect(wrapper.text()).not.toContain(t('scoring.shots.unofficial'))
      expect(wrapper.text()).not.toContain(t('scoring.shots.unknown_count', { n: 1 }))

      const again = await mountSuspended(ShotLog, { props: { ...base, shots: seven } })
      expect(rows(again)).toHaveLength(0)
      await button(again, t('scoring.shots.show'))!.trigger('click')
      expect(rows(again)).toHaveLength(5)
    })

    it('keeps the line waiting for a number while hidden (SHOT-05)', async () => {
      localStorage.setItem('kpi.scoring.shotLogHidden', '1')
      const wrapper = await mountSuspended(ShotLog, { props: { ...base, shots: seven, numberPrompt: { uid: '0', digits: '', unknown: null } } })
      expect(rows(wrapper)).toHaveLength(1)
      expect(wrapper.find('[data-number-prompt]').exists()).toBe(true)
    })
  })
})

describe('ScoringShotLog — number of the player (SHOT-19)', () => {
  const lines = [shot('save', 'SAVE', 'A', { number: 8, player: '108' }), shot('shot', 'SHOT', 'B'), shot('none', 'SHOT', '')]
  const mount = (props = {}) => mountSuspended(ShotLog, { props: { ...base, shots: lines, ...props } })
  const numberButton = (w: Awaited<ReturnType<typeof mountSuspended>>, row: number) => rows(w)[row]!.find('[data-edit-number]')
  const type = async (w: Awaited<ReturnType<typeof mountSuspended>>, value: string, key = 'Enter') => {
    const input = w.find('[data-number-input]')
    await input.setValue(value)
    await input.trigger('keydown', { key })
  }

  it('shows the number as a button, « n° ? » when missing, none without team', async () => {
    const w = await mount()
    expect(numberButton(w, 0).text()).toBe('n° 8')
    expect(numberButton(w, 1).text()).toBe(t('scoring.shots.number_prompt'))
    expect(numberButton(w, 2).exists()).toBe(false)
  })

  it('changes the player from the team roster', async () => {
    const w = await mountSuspended(ShotLog, { props: { ...base, shots: lines }, attachTo: document.body })
    await numberButton(w, 0).trigger('click')
    expect((w.find('[data-number-input]').element as HTMLInputElement).value).toBe('8')
    expect(document.activeElement).toBe(w.find('[data-number-input]').element)
    await type(w, '1')
    expect(w.emitted('set-player')).toEqual([['save', players.A[0]]])
    expect(w.find('[data-number-input]').exists()).toBe(false)
    w.unmount()
  })

  it('says when the number is not on the roster, and records nothing', async () => {
    const w = await mount()
    await numberButton(w, 1).trigger('click')
    await type(w, '23')
    expect(w.emitted('set-player')).toBeUndefined()
    expect(w.text()).toContain(t('scoring.shots.number_unknown', { n: 23 }))
    await type(w, '5')
    expect(w.emitted('set-player')).toEqual([['shot', players.B[0]]])
  })

  it('removes the player with an empty field', async () => {
    const w = await mount()
    await numberButton(w, 0).trigger('click')
    await type(w, '')
    expect(w.emitted('set-player')).toEqual([['save', null]])
  })

  it('takes digits only (SHOT-20)', async () => {
    const w = await mount()
    await numberButton(w, 0).trigger('click')
    const input = w.find('[data-number-input]')
    expect(input.attributes('data-clock-keys')).toBeDefined()
    const press = async (key: string) => {
      const event = new KeyboardEvent('keydown', { key, cancelable: true, bubbles: true })
      input.element.dispatchEvent(event)
      return event.defaultPrevented
    }
    expect(await press('a')).toBe(true)
    expect(await press('/')).toBe(true)
    expect(await press('7')).toBe(false)
    expect(await press('Backspace')).toBe(false)
    await input.setValue('1a2/')
    expect((input.element as HTMLInputElement).value).toBe('12')
  })

  it('cancels with Échap', async () => {
    const w = await mount()
    await numberButton(w, 0).trigger('click')
    await type(w, '1', 'Escape')
    expect(w.emitted('set-player')).toBeUndefined()
    expect(w.find('[data-number-input]').exists()).toBe(false)
  })

  it('keeps the number as text without the right to score', async () => {
    const w = await mount({ canScore: false })
    expect(numberButton(w, 0).exists()).toBe(false)
    expect(rows(w)[0]!.text()).toContain('n° 8')
  })
})
