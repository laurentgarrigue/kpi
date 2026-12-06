import { describe, expect, it } from 'vitest'
import { clockKeysActive, digitsOnly, shortcutAllowed, isNonDigitCharacter, keyboardState, keyboardFrameShown, keyboardKeysActive } from '../../utils/scoringKeyboard'

/**
 * Le clavier répond-il ? (PAGE_SCORING.md §0.14) — état calculé pour le liseré, les touches
 * affichées sur les boutons et l'icône de l'entête.
 */
const ready = { windowFocused: true, fieldFocused: false, enabled: true }

describe('keyboardState — pourquoi les raccourcis répondent ou non', () => {
  it('est prêt quand la fenêtre a le focus, hors champ, raccourcis actifs', () => {
    expect(keyboardState(ready)).toBe('ready')
  })

  it('signale la fenêtre sans focus avant tout le reste (rien ne répond au clavier)', () => {
    expect(keyboardState({ windowFocused: false, fieldFocused: true, enabled: false })).toBe('window')
  })

  it('signale des raccourcis coupés (modale, liste des motifs) avant le focus dans un champ', () => {
    expect(keyboardState({ ...ready, fieldFocused: true, enabled: false })).toBe('off')
  })

  it('signale le focus dans un champ de saisie', () => {
    expect(keyboardState({ ...ready, fieldFocused: true })).toBe('field')
  })
})

describe('keyboardFrameShown — liseré et pastille', () => {
  it('s’affiche quand la fenêtre a perdu le focus et qu’un clavier est probable', () => {
    expect(keyboardFrameShown('window', true)).toBe(true)
  })

  it('ne s’affiche pas sans clavier probable (tablette)', () => {
    expect(keyboardFrameShown('window', false)).toBe(false)
  })

  it('ne s’affiche ni pour un champ, ni pour des raccourcis coupés, ni quand tout répond', () => {
    for (const state of ['field', 'off', 'ready'] as const) expect(keyboardFrameShown(state, true)).toBe(false)
  })
})

describe('keyboardKeysActive — touches affichées sur les boutons', () => {
  it('ne sont actives que dans l’état prêt', () => {
    expect(keyboardKeysActive('ready')).toBe(true)
    for (const state of ['window', 'off', 'field'] as const) expect(keyboardKeysActive(state)).toBe(false)
  })
})

describe('clockKeysActive — touches des chronos affichées actives (SHOT-20)', () => {
  it('sont actives dans l’état prêt', () => {
    expect(clockKeysActive('ready', false)).toBe(true)
  })

  it('restent actives dans le champ du n° d’un tir, pas dans un autre champ', () => {
    expect(clockKeysActive('field', true)).toBe(true)
    expect(clockKeysActive('field', false)).toBe(false)
  })

  it('sont coupées fenêtre sans focus ou raccourcis coupés', () => {
    expect(clockKeysActive('window', true)).toBe(false)
    expect(clockKeysActive('off', true)).toBe(false)
  })
})

describe('champs de numéro — chiffres seuls (SHOT-20, SCO-NUM-01)', () => {
  const key = (k: string, modifiers: Partial<Record<'ctrlKey' | 'metaKey' | 'altKey', boolean>> = {}) =>
    ({ key: k, ctrlKey: false, metaKey: false, altKey: false, ...modifiers })

  it('n’écrit pas une lettre, un signe ou une espace', () => {
    for (const k of ['a', 'B', '/', '*', '-', '+', ' ']) expect(isNonDigitCharacter(key(k))).toBe(true)
  })

  it('écrit les chiffres et laisse les touches de contrôle et les combinaisons', () => {
    for (const k of ['0', '7', 'Enter', 'Escape', 'Backspace', 'ArrowLeft', 'Tab']) expect(isNonDigitCharacter(key(k))).toBe(false)
    expect(isNonDigitCharacter(key('v', { ctrlKey: true }))).toBe(false)
    expect(isNonDigitCharacter(key('v', { metaKey: true }))).toBe(false)
  })

  it('ne garde que les chiffres d’une valeur collée', () => {
    expect(digitsOnly(' A12b ')).toBe('12')
  })
})

describe('shortcutAllowed — liste des motifs ouverte : chronos seuls (SCO-NUM-02)', () => {
  it('laisse tout passer quand les raccourcis sont actifs', () => {
    expect(shortcutAllowed('factGoal', { enabled: true, clockEnabled: true })).toBe(true)
  })

  it('ne garde que les chronos quand seuls eux restent actifs', () => {
    for (const action of ['gameClockToggle', 'shotclockStart60Left', 'shotclockStart60Right', 'shotclockStart40', 'shotclockStop'] as const) {
      expect(shortcutAllowed(action, { enabled: false, clockEnabled: true })).toBe(true)
    }
    for (const action of ['factGoal', 'factYellow', 'statShot', 'penaltiesClearExpired'] as const) {
      expect(shortcutAllowed(action, { enabled: false, clockEnabled: true })).toBe(false)
    }
  })

  it('coupe tout sinon', () => {
    expect(shortcutAllowed('gameClockToggle', { enabled: false, clockEnabled: false })).toBe(false)
  })
})
