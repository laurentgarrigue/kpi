// PAGE_SCORING.md §0.19 SHOT-20 — in the number field of a shot, the clock keys stay live (DOM needed).
import { describe, expect, it } from 'vitest'
import { shortcutReaches } from '../../utils/scoringKeyboard'

describe('shortcutReaches — champ du n° d\'un tir : chronos actifs, chiffres au champ (SHOT-20)', () => {
  const input = (clockKeys: boolean) => {
    const el = document.createElement('input')
    if (clockKeys) el.setAttribute('data-clock-keys', '')
    return el
  }

  it('laisse passer tout raccourci hors champ', () => {
    expect(shortcutReaches(document.createElement('div'), 'factGoal', 'b')).toBe(true)
  })

  it('coupe tout raccourci dans un champ ordinaire', () => {
    expect(shortcutReaches(input(false), 'gameClockToggle', ' ')).toBe(false)
  })

  it('laisse passer les chronos de jeu et de tir dans un champ marqué', () => {
    for (const [action, key] of [['gameClockToggle', ' '], ['shotclockStart60Left', '/'], ['shotclockStart60Right', '*'], ['shotclockStart40', '-'], ['shotclockStop', '+']] as const) {
      expect(shortcutReaches(input(true), action, key)).toBe(true)
    }
  })

  it('y coupe les faits et les autres actions', () => {
    expect(shortcutReaches(input(true), 'statSave', 'a')).toBe(false)
    expect(shortcutReaches(input(true), 'penaltiesClearExpired', 'x')).toBe(false)
  })

  it('y garde les chiffres pour le champ, même assignés à un chrono', () => {
    expect(shortcutReaches(input(true), 'shotclockStart40', '4')).toBe(false)
  })
})
