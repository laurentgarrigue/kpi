// Tutoriel de la page Désignations (DOC/specs/TUTORIEL_ADMIN2.md, tour "designations", TUT-DES-01 à 03).
import { describe, expect, it } from 'vitest'
import fr from '../../i18n/locales/fr.json'
import en from '../../i18n/locales/en.json'
import { DESIGNATIONS_TOUR, TOURS } from '../../utils/tourSteps'

const translate = (messages: Record<string, unknown>, key: string): unknown =>
  key.split('.').reduce<unknown>((node, part) => (node as Record<string, unknown> | undefined)?.[part], messages)

describe('designations tour', () => {
  it('TUT-DES-01: starts by itself on /designations, for the profiles that open the page (1 to 3)', () => {
    expect(TOURS.designations).toBe(DESIGNATIONS_TOUR)
    expect(DESIGNATIONS_TOUR.autoStartRoute).toBe('/designations')
    expect(DESIGNATIONS_TOUR.maxProfile).toBe(3)
    expect(DESIGNATIONS_TOUR.steps.every(step => step.route === '/designations')).toBe(true)
  })

  it('TUT-DES-02: points at the tabs, the display menu, the gameday table and the RC copy, framed by an intro and an outro', () => {
    expect(DESIGNATIONS_TOUR.steps.map(step => step.anchor)).toEqual([
      '', 'designations-tabs', 'designations-display', 'designations-gameday-table', 'designations-copy-rc', '',
    ])
  })

  it('TUT-DES-03: every label, title and body exists in French and in English', () => {
    const keys = [DESIGNATIONS_TOUR.labelKey, ...DESIGNATIONS_TOUR.steps.flatMap(step => [step.titleKey, step.bodyKey])]
    for (const key of keys) {
      expect(typeof translate(fr, key), `fr ${key}`).toBe('string')
      expect(typeof translate(en, key), `en ${key}`).toBe('string')
    }
  })
})
