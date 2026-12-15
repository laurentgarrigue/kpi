/**
 * Card reasons (motifs) offered by the scoring console, in display order (reused from
 * FMV3, spec §0.9). `unknown` (« Autre / Non précisé ») is the default and sits last.
 * `icon` is the inner markup of a 24×24 stroke pictogram (currentColor) — static content,
 * never user input. The fouls show the referee's gesture (spec §7.4, SCO-MOT-02): one arm
 * points the direction of play, the other one makes the signal.
 */

/** Stroke width of the pictograms, in viewBox units (CardReasonModal draws them with it). */
export const ICON_STROKE_WIDTH = 1.7

/** Referee seen from the front: head and shirt. */
export const REFEREE_BODY = '<circle cx="12" cy="4.8" r="2.3"/><path d="M9 10h6l-.8 12.5H9.8z"/>'
const POINTING_ARM = '<path d="M15 10.3 22.8 3"/>'
const fist = (x: number, y: number) => `<circle cx="${x}" cy="${y}" r="1.4" fill="currentColor"/>`
const RAISED_FIST = '<path d="M9 10.3 4 11V5.8"/>' + fist(4, 4.4)

/** The referee shrunk to leave room for a movement arrow; the stroke stays the same width on screen. */
const SHRINK = 0.82
const shrunk = (shiftX: number, figure: string) =>
  `<g transform="translate(${shiftX} 4.3) scale(${SHRINK})" stroke-width="${(ICON_STROKE_WIDTH / SHRINK).toFixed(2)}">${figure}</g>`

const PADDLE = REFEREE_BODY + POINTING_ARM
  + '<path d="M9 10.3 11.4 15.6 18.6 6.9"/><path d="M16.6 4.9 15.4 3.6M18.5 4.2 18.3 2.4M20.4 5.3l1.4-1.1"/>'
const FIST_ON_HIP = REFEREE_BODY + POINTING_ARM + '<path d="M9 10.3 4.2 14.6 8.6 17.6"/>' + fist(9.4, 17.9)
const HOLDING = shrunk(4.8, REFEREE_BODY + POINTING_ARM + RAISED_FIST)
  + '<path d="M1.6 6.4v7.2M.4 7.6l1.2-1.2 1.2 1.2M.4 12.4l1.2 1.2 1.2-1.2"/>'
const POSSESSION = REFEREE_BODY + POINTING_ARM
  + '<path d="M9 10.3 3.8 9.8V7.2"/><path d="M3.8 7.2 1.3 4.9M3.8 7.2 2.6 3.3M3.8 7.2 4.4 3M3.8 7.2 6.1 3.8M3.8 7.2 6.9 6"/>'
  + '<circle cx="20.7" cy="19.6" r="2.9"/><path d="M20.7 16.7v-1.2M19.6 15.5h2.2M23 17.2l.7-.7M20.7 19.6l1.2-1.2"/>'
const OBSTRUCTION = REFEREE_BODY + POINTING_ARM + RAISED_FIST
const UNSPORTING = shrunk(2.2, REFEREE_BODY + '<path d="M15 10.3 16.4 17.8"/><path d="M9 10.3 4 11V8.4"/>' + fist(4, 7.6) + '<path d="M4 6.4V4.4"/>')
  + '<path d="M2.2 2.2h6.6M3.6.8 2.2 2.2l1.4 1.4M7.4.8l1.4 1.4-1.4 1.4"/>'
/** Same gesture as Antijeu, plus a speech bubble: someone else than the referee is talking. */
const DISSENT = UNSPORTING
  + '<path d="M17.4 1.2h4a1.4 1.4 0 0 1 1.4 1.4v2.4a1.4 1.4 0 0 1-1.4 1.4h-.2l1.6 2.4-3.6-2.4h-1.8A1.4 1.4 0 0 1 16 5V2.6a1.4 1.4 0 0 1 1.4-1.4z"/><path d="M17.9 3.8h.01M19.4 3.8h.01M20.9 3.8h.01"/>'

export const CARD_REASONS = [
  { code: 'r_pad', icon: PADDLE },
  { code: 'r_kt', icon: FIST_ON_HIP },
  { code: 'r_ht', icon: HOLDING },
  { code: 'r_p', icon: POSSESSION },
  { code: 'r_o', icon: OBSTRUCTION },
  { code: 'r_rep', icon: '<path d="m17 2 4 4-4 4"/><path d="M3 11V9a3 3 0 0 1 3-3h15"/><path d="m7 22-4-4 4-4"/><path d="M21 13v2a3 3 0 0 1-3 3H3"/>' },
  { code: 'r_un', icon: UNSPORTING },
  { code: 'r_ct', icon: DISSENT },
  { code: 'unknown', icon: '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.4-1 .9-1 1.7M12 17h.01"/>' }
] as const

export type CardReasonCode = typeof CARD_REASONS[number]['code']
