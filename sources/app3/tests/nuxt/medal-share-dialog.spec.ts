// The Médaille window (FEATURE_MEDAL_SHARING.md § 3, § 5.1, § 12, § 13), opened from the app3 surfaces, on the real
// api2 responses of season 2998 (game 9461 of 1 May 2998, Ana M. #1 of Medal Oscar, Powerplay).
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import { fakeApi2 } from '../fixtures/api2'
import { mountRoute } from './results-setup'

const { api2, events } = vi.hoisted(() => ({ api2: vi.fn(), events: [] as unknown[] }))
mockNuxtImport('useApi2', () => () => api2)
mockNuxtImport('useMatomo', () => () => ({ trackEvent: (event: unknown) => events.push(event), trackNotFound: () => {}, trackSiteSearch: () => {} }))

const jpeg = new Blob(['jpeg'], { type: 'image/jpeg' })
const share = vi.fn(async (_data: ShareData) => {})
const writeText = vi.fn(async (_text: string) => {})

beforeEach(() => {
  api2.mockReset()
  api2.mockImplementation(async (path: string) => fakeApi2(path))
  clearNuxtData()
  events.length = 0
  share.mockClear()
  writeText.mockClear()
  vi.stubGlobal('fetch', vi.fn(async () => new Response(jpeg)))
  setNavigator({ clipboard: { writeText }, canShare: undefined, share: undefined })
})
afterEach(() => {
  vi.unstubAllGlobals()
})

/** The browser abilities: navigator properties are getters in the test DOM. */
function setNavigator(abilities: Record<string, unknown>) {
  for (const [key, value] of Object.entries(abilities)) {
    Object.defineProperty(navigator, key, { value, configurable: true, writable: true })
  }
}

/** Opens the window from the « Partager » button of the share page. */
async function openFromSharePage(path = '/medals/share/s68Srkwk') {
  const wrapper = await mountRoute(path)
  await wrapper.find('[data-testid="medal-share-open"]').trigger('click')
  await flushPromises()
  return wrapper
}

const pageUrl = (source: string, origin = 'app3') =>
  `https://kpi.localhost/medals/share/s68Srkwk?mtm_campaign=medailles&mtm_medium=partage&mtm_source=${source}&mtm_content=powerplay&mtm_keyword=${origin}`

describe('the Médaille window (§ 3)', () => {
  it('SHARE-01: square preview, double name, explanation, Carré / Story and the three actions', async () => {
    const wrapper = await openFromSharePage()
    const dialog = wrapper.find('[data-testid="medal-share-dialog"]')
    expect(dialog.attributes('open')).toBeDefined()
    expect(dialog.attributes('aria-labelledby')).toBe('medal-share-dialog-title')
    expect(dialog.find('#medal-share-dialog-title').text()).toBe('Supériorité · Powerplay')
    const preview = dialog.find('[data-testid="medal-share-preview"]')
    expect(preview.attributes('src')).toBe('https://kpi.localhost/api2/medals/cards/s68Srkwk/square.jpg?lang=fr&from=app3')
    expect(preview.attributes('alt')).toBe('Supériorité — Ana M., Médailles Test, 1 mai 2998')
    expect(dialog.find('[data-testid="medal-share-dialog-explanation"]').text()).toBe('Marque pendant qu’un adversaire est exclu (supériorité numérique).')
    expect(dialog.findAll('input[type="radio"]').map(input => input.attributes('value'))).toEqual(['square', 'story'])
    expect(dialog.find('[data-testid="medal-share-native"]').text()).toBe('Partager')
    expect(dialog.find('[data-testid="medal-share-download"]').text()).toBe('Télécharger l’image')
    expect(dialog.find('[data-testid="medal-share-copy"]').text()).toBe('Copier le lien')
  })

  it('the Story choice changes the preview and the downloaded file', async () => {
    const wrapper = await openFromSharePage()
    await wrapper.find('input[value="story"]').setValue(true)
    await flushPromises()
    expect(wrapper.find('[data-testid="medal-share-preview"]').attributes('src')).toContain('/s68Srkwk/story.jpg?lang=fr&from=app3')
    expect(wrapper.find('[data-testid="medal-share-download"]').attributes('download')).toBe('kpi-medaille-powerplay-s68Srkwk-story.jpg')
  })

  it('SHARE-20: opening sends Médaille / ouvrir / {code}', async () => {
    await openFromSharePage()
    expect(events).toEqual([{ category: 'Médaille', action: 'ouvrir', name: 'powerplay' }])
  })

  it('SHARE-02: a browser sharing files gets the JPEG, the text and the page marked natif', async () => {
    setNavigator({ canShare: () => true, share })
    const wrapper = await openFromSharePage()
    await wrapper.find('[data-testid="medal-share-native"]').trigger('click')
    await flushPromises()
    const data = share.mock.calls[0]![0]
    expect(data.files?.[0]?.name).toBe('kpi-medaille-powerplay-s68Srkwk-square.jpg')
    expect(data.files?.[0]?.type).toBe('image/jpeg')
    expect(data.text).toBe('🏅 Supériorité · Powerplay pour Ana M. (Medal Oscar) en Médailles Test ! #KPI #médaillesKPI #kayakpolo')
    expect(data.url).toBe(pageUrl('natif'))
    expect(events.at(-1)).toEqual({ category: 'Partage', action: 'natif', name: 'powerplay', value: 1 })
  })

  it('SHARE-03: otherwise Partager shows the network links, measured with the format', async () => {
    const wrapper = await openFromSharePage()
    expect(wrapper.find('[data-testid="medal-share-networks"]').exists()).toBe(false)
    await wrapper.find('input[value="story"]').setValue(true)
    await wrapper.find('[data-testid="medal-share-native"]').trigger('click')
    await flushPromises()
    const links = wrapper.findAll('[data-testid="medal-share-networks"] a')
    expect(links.map(link => link.attributes('data-analytics-action'))).toEqual(['facebook', 'x', 'linkedin', 'whatsapp', 'email'])
    expect(links.every(link => link.attributes('data-analytics-category') === 'Partage' && link.attributes('data-analytics-name') === 'powerplay' && link.attributes('data-analytics-value') === '2')).toBe(true)
    expect(new URL(links[0]!.attributes('href')!).searchParams.get('u')).toBe(pageUrl('facebook'))
    expect(wrapper.find('[data-testid="medal-share-download"]').exists()).toBe(true)
  })

  it('Copier le lien copies the page marked copie', async () => {
    const wrapper = await openFromSharePage()
    await wrapper.find('[data-testid="medal-share-copy"]').trigger('click')
    await flushPromises()
    expect(writeText).toHaveBeenCalledWith(pageUrl('copie'))
    expect(wrapper.find('[data-testid="medal-share-copy"]').text()).toBe('Lien copié')
    expect(events.at(-1)).toEqual({ category: 'Partage', action: 'copie', name: 'powerplay', value: 1 })
  })

  it('Télécharger l’image is measured as telechargement', async () => {
    const wrapper = await openFromSharePage()
    const download = wrapper.find('[data-testid="medal-share-download"]')
    expect(download.attributes('download')).toBe('kpi-medaille-powerplay-s68Srkwk-square.jpg')
    expect(download.attributes('data-analytics-action')).toBe('telechargement')
    expect(download.attributes('data-analytics-value')).toBe('1')
  })

  it('§ 13: Close closes the window', async () => {
    const wrapper = await openFromSharePage()
    await wrapper.find('[data-testid="medal-share-close"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-testid="medal-share-dialog"]').attributes('open')).toBeUndefined()
  })

  it('a withdrawn attribution says it cannot be shared', async () => {
    api2.mockImplementation(async (path: string) => (path === '/medals/shares/s68Srkwk' && api2.mock.calls.length > 1 ? { token: 's68Srkwk', available: false } : fakeApi2(path)))
    const wrapper = await openFromSharePage()
    expect(wrapper.find('[data-testid="medal-share-unavailable"]').text()).toBe('Cette médaille ne peut pas être partagée pour l’instant.')
    expect(wrapper.find('[data-testid="medal-share-native"]').exists()).toBe(false)
  })

  it('in English, the English card and page', async () => {
    const wrapper = await openFromSharePage('/en/medals/share/s68Srkwk')
    expect(wrapper.find('[data-testid="medal-share-preview"]').attributes('src')).toContain('/square.jpg?lang=en&from=app3')
    expect(wrapper.find('#medal-share-dialog-title').text()).toBe('Powerplay')
  })
})

describe('surfaces of app3 (§ 5.1)', () => {
  it('LATEST-01: each row of « Dernières médailles » has a Partager button, shared from dernieres', async () => {
    const wrapper = await mountRoute('/medals/latest?season=2998')
    const row = wrapper.find('[data-testid="latest-row"][data-token="s68Srkwk"]')
    await row.find('[data-testid="medal-share-open"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-testid="medal-share-preview"]').attributes('src')).toContain('/s68Srkwk/square.jpg?lang=fr&from=dernieres')
  })

  it('team sheet: each game of a medal is shareable', async () => {
    const wrapper = await mountRoute('/teams/161')
    const opener = wrapper.find('[data-testid="team-medal"][data-medal="opener"]')
    const buttons = opener.findAll('[data-testid="medal-share-open"]')
    expect(buttons.map(button => button.attributes('data-token'))).toEqual(['gLQdLX4o', 'jgfr6Bj1'])
    await buttons[1]!.trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-testid="medal-share-preview"]').attributes('src')).toContain('/jgfr6Bj1/square.jpg?lang=fr&from=app3')
  })

  it('§ 13: a medal won once is a button named after it, opening the window', async () => {
    const wrapper = await mountRoute('/teams/161')
    const shield = wrapper.find('[data-testid="team-medal"][data-medal="powerplay"] [data-testid="medal-share-shield"]')
    expect(shield.element.tagName).toBe('BUTTON')
    expect(shield.attributes('aria-label')).toMatch(/^Supériorité, .+ — partager$/)
    await shield.trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-testid="medal-share-preview"]').attributes('src')).toContain('/CEd1TC80/square.jpg')
  })
})
