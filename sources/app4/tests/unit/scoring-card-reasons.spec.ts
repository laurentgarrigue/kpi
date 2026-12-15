import { describe, expect, it } from 'vitest'
import { CARD_REASONS, REFEREE_BODY } from '../../utils/scoringCardReasons'
import fr from '../../i18n/locales/fr.json'

const codes = CARD_REASONS.map(r => r.code)
const iconOf = (code: string) => CARD_REASONS.find(r => r.code === code)!.icon

describe('card reasons order', () => {
  it('puts Remplacement above Antijeu, and Contestation right below it', () => {
    expect(codes.indexOf('r_rep')).toBeLessThan(codes.indexOf('r_un'))
    expect(codes.indexOf('r_ct')).toBe(codes.indexOf('r_un') + 1)
  })

  it('keeps « Autre / Non précisé » as the last choice, each reason has a pictogram', () => {
    expect(codes.at(-1)).toBe('unknown')
    expect(CARD_REASONS.every(r => r.icon.length > 0)).toBe(true)
  })
})

describe('card reasons labels and referee gestures', () => {
  it('SCO-MOT-01: shows « Éperonnage / Poussée » second and « Accrochage » third', () => {
    const labels = codes.map(code => fr.scoring.reason[code as keyof typeof fr.scoring.reason])
    expect(labels.slice(0, 3)).toEqual(['Pagaie', 'Éperonnage / Poussée', 'Accrochage'])
  })

  it('SCO-MOT-02: gives each reason its own gesture, Contestation being Antijeu plus a speech bubble', () => {
    expect(new Set(CARD_REASONS.map(r => r.icon)).size).toBe(CARD_REASONS.length)
    expect(iconOf('r_ct').startsWith(iconOf('r_un'))).toBe(true)
    expect(iconOf('r_ct').length).toBeGreaterThan(iconOf('r_un').length)
  })

  it('SCO-MOT-02: draws the referee for the fouls, not for Remplacement nor Autre / Non précisé', () => {
    const gestures = ['r_pad', 'r_kt', 'r_ht', 'r_p', 'r_o', 'r_un', 'r_ct']
    const referee = (code: string) => iconOf(code).includes(REFEREE_BODY)
    expect(gestures.every(referee)).toBe(true)
    expect(['r_rep', 'unknown'].some(referee)).toBe(false)
  })
})
