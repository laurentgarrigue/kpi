// FEATURE_DIRECT_OVERLAY.md § 2, § 5: the URL selects the mode, existing event URLs keep theirs.
import { describe, expect, it } from 'vitest'
import { directOverlayUrl, overlayBlocks, overlaySkin, overlaySource } from '../../utils/directOverlay'

describe('overlay source', () => {
  it('DIR-10: an URL with an event stays in event mode, with or without token', () => {
    expect(overlaySource({ event: '236', pitch: '2', token: 'abc' })).toEqual({ kind: 'event', event: 236, pitch: '2', token: 'abc' })
    expect(overlaySource({ event: '236', pitch: '2' })).toEqual({ kind: 'event', event: 236, pitch: '2', token: '' })
  })

  it('reads the channel as a whole when there is no event, hyphens included', () => {
    expect(overlaySource({ pitch: 'corbeil-essonnes-1' })).toEqual({ kind: 'direct', channel: 'corbeil-essonnes-1' })
  })

  it('stays in (refused) event mode without event nor pitch', () => {
    expect(overlaySource({}).kind).toBe('event')
  })
})

describe('defaults', () => {
  it('keeps the event defaults and shows everything in direct mode', () => {
    expect(overlayBlocks({}, 'event')).toEqual(['score', 'clock'])
    expect(overlaySkin({}, 'event')).toBe('inter')
    expect(overlayBlocks({}, 'direct')).toEqual(['score', 'clock', 'shotclock', 'penalty', 'next'])
    expect(overlaySkin({}, 'direct')).toBe('club')
  })

  it('DIR-16: follows the settings, unless the URL says otherwise', () => {
    expect(overlayBlocks({}, 'event', 'score')).toEqual(['score'])
    expect(overlayBlocks({}, 'event', null)).toEqual(['score', 'clock'])
    expect(overlayBlocks({ blocks: 'next' }, 'direct', 'score')).toEqual(['next'])
    expect(overlaySkin({}, 'direct', 'inter')).toBe('inter')
    expect(overlaySkin({ skin: 'club' }, 'direct', 'inter')).toBe('club')
  })

  it('lets the URL win', () => {
    expect(overlayBlocks({ blocks: 'score, next' }, 'direct')).toEqual(['score', 'next'])
    expect(overlaySkin({ skin: 'inter' }, 'direct')).toBe('inter')
  })
})

describe('link', () => {
  it('holds the channel only, plus a background for the preview', () => {
    expect(directOverlayUrl('https://k.test', '/admin2/', 'bastia-2')).toBe('https://k.test/admin2/live/overlay?pitch=bastia-2')
    expect(directOverlayUrl('https://k.test', '/admin2', 'bastia-2', 'magenta')).toBe('https://k.test/admin2/live/overlay?pitch=bastia-2&bg=magenta')
  })
})
