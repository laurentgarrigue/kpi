import type { ShortcutAction } from './scoringShortcuts'

/**
 * Does the keyboard reach the scoring console? (PAGE_SCORING.md §0.14). Pure — the focus
 * tracking lives in composables/useKeyboardFocus.
 *
 * - `window`: the console window has lost the focus (address bar, scoreboard window, OBS…):
 *   nothing typed reaches it. Takes precedence over everything else.
 * - `off`: shortcuts disabled by the console (dialog, card-reason list, no entry allowed).
 * - `field`: the focus is in an editable field, where keys type text.
 * - `ready`: every shortcut answers.
 */
export type KeyboardState = 'ready' | 'field' | 'off' | 'window'

export function keyboardState(input: { windowFocused: boolean, fieldFocused: boolean, enabled: boolean }): KeyboardState {
  if (!input.windowFocused) return 'window'
  if (!input.enabled) return 'off'
  if (input.fieldFocused) return 'field'
  return 'ready'
}

/** Amber frame + "click in the console" pill: lost window focus, on a device with a keyboard. */
export function keyboardFrameShown(state: KeyboardState, keyboardLikely: boolean): boolean {
  return state === 'window' && keyboardLikely
}

/** Keys printed on the buttons are shown as live only when they answer. */
export function keyboardKeysActive(state: KeyboardState): boolean {
  return state === 'ready'
}

/** Keys of the game clock and the shot clock: also live in a field keeping them (number of a shot, SHOT-20). */
export function clockKeysActive(state: KeyboardState, clockFieldFocused: boolean): boolean {
  return state === 'ready' || (state === 'field' && clockFieldFocused)
}

/** Inputs, text areas, selects and contenteditable: keys there type text, not shortcuts. */
export function isEditableTarget(target: EventTarget | null): boolean {
  if (typeof HTMLElement === 'undefined' || !(target instanceof HTMLElement)) return false
  const tag = target.tagName
  return tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || target.isContentEditable
}

/**
 * Fields marked with this attribute (the number of a shot or save, SHOT-20) keep the clock keys
 * live: the table types the number without losing the game clock nor the shot clock.
 */
export const CLOCK_KEYS_ATTRIBUTE = 'data-clock-keys'
const CLOCK_ACTIONS: readonly ShortcutAction[] = [
  'gameClockToggle', 'shotclockStart60Left', 'shotclockStart60Right', 'shotclockStart40', 'shotclockStop'
]
const DIGIT = /^\d$/

/**
 * May this shortcut run now? Every shortcut when they are on; the clock keys alone while only they are kept live
 * (card reason list open, SCO-NUM-02).
 */
export function shortcutAllowed(action: ShortcutAction, state: { enabled: boolean, clockEnabled: boolean }): boolean {
  return state.enabled || (state.clockEnabled && CLOCK_ACTIONS.includes(action))
}

/** Does a shortcut answer from this target? Everywhere outside fields; in a marked field, the clocks only. */
export function shortcutReaches(target: EventTarget | null, action: ShortcutAction, key: string): boolean {
  if (!isEditableTarget(target)) return true
  return (target as HTMLElement).hasAttribute(CLOCK_KEYS_ATTRIBUTE) && CLOCK_ACTIONS.includes(action) && !DIGIT.test(key)
}

/**
 * Number fields of the console (number of a shot, SHOT-20; player of a goal or a card, SCO-NUM-01): a printable
 * key other than a digit is not typed. It still bubbles, so the clock keys of a field marked `data-clock-keys`
 * answer. Combinations with Ctrl / Cmd / Alt (copy, paste…) keep their meaning.
 */
export function isNonDigitCharacter(event: Pick<KeyboardEvent, 'key' | 'ctrlKey' | 'metaKey' | 'altKey'>): boolean {
  return event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey && !DIGIT.test(event.key)
}

/** Digits of a value pasted or typed into a number field. */
export const digitsOnly = (value: string): string => value.replace(/\D/g, '')
