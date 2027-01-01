/**
 * Direct overlay (FEATURE_DIRECT_OVERLAY.md): what the URL of the overlay designates, and the link the console hands out.
 *
 * `event` in the URL selects the event mode, unchanged; without it, `pitch` names a direct channel.
 */
type Query = Record<string, unknown>

export type OverlaySource =
  | { kind: 'event', event: number, pitch: string, token: string }
  | { kind: 'direct', channel: string }

/** The short link is enough by itself: everything is shown, with the clubs' full names. */
const DEFAULTS = {
  event: { blocks: 'score,clock', skin: 'inter' },
  direct: { blocks: 'score,clock,shotclock,penalty,next', skin: 'club' },
} as const

const text = (value: unknown): string => String(value ?? '')

export function overlaySource(query: Query): OverlaySource {
  const pitch = text(query.pitch)
  return query.event === undefined && pitch !== ''
    ? { kind: 'direct', channel: pitch }
    : { kind: 'event', event: Number(query.event ?? 0), pitch, token: text(query.token) }
}

/** The URL wins over the settings of TV → Incrustations, themselves over the default. */
export function overlayBlocks(query: Query, kind: OverlaySource['kind'], setting?: string | null): string[] {
  return text(query.blocks ?? setting ?? DEFAULTS[kind].blocks).split(',').map(block => block.trim())
}

export function overlaySkin(query: Query, kind: OverlaySource['kind'], setting?: string | null): string {
  return text(query.skin ?? setting ?? DEFAULTS[kind].skin)
}

export const shortTime = (date: string, locale: string): string =>
  new Date(date).toLocaleTimeString(locale, { hour: '2-digit', minute: '2-digit' })

/** Link of a channel; `background` only for the preview, the shared link stays as short as possible. */
export function directOverlayUrl(origin: string, baseUrl: string, channel: string, background?: string): string {
  const url = `${origin}${baseUrl.replace(/\/$/, '')}/live/overlay?pitch=${encodeURIComponent(channel)}`
  return background ? `${url}&bg=${encodeURIComponent(background)}` : url
}
