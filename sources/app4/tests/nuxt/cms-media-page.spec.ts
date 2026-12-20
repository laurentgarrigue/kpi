// PAGE_CMS.md § 4 — media library page: chosen files open the upload dialog (ADM-CMS-22), checked media open the bulk
// edit instead of the details (ADM-CMS-24); after a bulk delete, only the media kept because in use stay checked (ADM-CMS-25);
// keywords in the details (ADM-CMS-27), search and filters (ADM-CMS-28), icon of the type of a document (ADM-CMS-32).
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import MediaPage from '../../pages/cms/media.vue'
import type { CmsMedia } from '../../types/cms'
import { track } from './modal-helpers'
import { t } from './helpers'

const media = (overrides: Partial<CmsMedia> = {}): CmsMedia => ({
  id: 1, url: '/media/content/a.jpg', thumbnail: '/media/content/a-320.webp', name: 'a.jpg', mime: 'image/jpeg',
  width: 800, height: 600, size: 1000, alt_fr: 'A', alt_en: '', credit: '', album_id: null, keywords: [], created_at: '', updated_at: '', ...overrides,
})

const api = vi.hoisted(() => ({ media: vi.fn(), albums: vi.fn(), uploadMedia: vi.fn(), updateMedia: vi.fn(), bulkUpdateMedia: vi.fn(), bulkDeleteMedia: vi.fn(), mediaKeywords: vi.fn() }))
mockNuxtImport('useCmsApi', () => () => api)

const mount = async () => {
  const wrapper = track(await mountSuspended(MediaPage))
  await vi.waitFor(() => expect(wrapper.findAll('[data-testid="media-check"]')).toHaveLength(2))
  return wrapper
}
const checks = (wrapper: Awaited<ReturnType<typeof mount>>) => wrapper.findAll<HTMLInputElement>('[data-testid="media-check"]')

beforeEach(() => {
  api.media.mockReset().mockResolvedValue({ items: [media(), media({ id: 2, name: 'b.jpg' })], pages: 1 })
  api.albums.mockReset().mockResolvedValue([])
  api.mediaKeywords.mockReset().mockResolvedValue([{ keyword: 'jeunes', count: 1 }, { keyword: 'arbitres', count: 0 }])
  api.updateMedia.mockReset().mockImplementation((id: number, meta: Partial<CmsMedia>) => Promise.resolve(media({ id, ...meta })))
})

describe('Media library page', () => {
  it('opens the upload dialog with the chosen files instead of sending them at once', async () => {
    const wrapper = await mount()
    const input = wrapper.find<HTMLInputElement>('[data-testid="media-input"]')
    Object.defineProperty(input.element, 'files', { value: [new File(['x'], 'new.jpg', { type: 'image/jpeg' })], configurable: true })
    await input.trigger('change')
    await nextTick()
    expect(document.body.querySelector('[data-testid="media-upload-files"]')?.textContent).toContain('new.jpg')
    expect(api.uploadMedia).not.toHaveBeenCalled()
  })

  it('shows the bulk edit once a media is checked, and the tiles then check instead of opening', async () => {
    const wrapper = await mount()
    expect(wrapper.find('[data-testid="media-bulk"]').exists()).toBe(false)
    await checks(wrapper)[0]!.setValue(true)
    expect(wrapper.find('[data-testid="media-bulk"]').exists()).toBe(true)

    await wrapper.findAll('ul li button')[1]!.trigger('click')
    expect(checks(wrapper).map(check => check.element.checked)).toEqual([true, true])
    expect(wrapper.find('[data-testid="media-details"]').exists()).toBe(false)
  })

  it('keeps checked only the media kept because in use, and reloads, after a bulk delete', async () => {
    const wrapper = await mount()
    await checks(wrapper)[0]!.setValue(true)
    await checks(wrapper)[1]!.setValue(true)
    api.media.mockResolvedValue({ items: [media()], pages: 1 })
    wrapper.findComponent({ name: 'CmsMediaBulkPanel' }).vm.$emit('deleted', { deleted: 1, in_use: [1] })
    await vi.waitFor(() => expect(checks(wrapper)).toHaveLength(1))
    expect(wrapper.find('[data-testid="media-selected-count"]').text()).toBe(t('cms.media.selected', { n: 1 }, 1))
  })

  it('checks and unchecks the whole page', async () => {
    const wrapper = await mount()
    wrapper.findComponent({ name: 'UCheckbox' }).vm.$emit('update:modelValue', true)
    await nextTick()
    expect(checks(wrapper).map(check => check.element.checked)).toEqual([true, true])
    wrapper.findComponent({ name: 'UCheckbox' }).vm.$emit('update:modelValue', false)
    await nextTick()
    expect(checks(wrapper).map(check => check.element.checked)).toEqual([false, false])
  })

  // ADM-CMS-28
  it('searches the library from page 1 once typing pauses', async () => {
    const wrapper = await mount()
    api.media.mockClear()
    await wrapper.find<HTMLInputElement>('[data-testid="media-search"] input, input[data-testid="media-search"]').setValue('  finale  ')
    await vi.waitFor(() => expect(api.media).toHaveBeenCalledWith({ page: 1, q: 'finale', type: '', album: '', keyword: '' }))
    expect(api.media).toHaveBeenCalledTimes(1)
  })

  it('tells that nothing matches the search, rather than that the library is empty', async () => {
    const wrapper = await mount()
    api.media.mockResolvedValue({ items: [], pages: 1 })
    await wrapper.find<HTMLInputElement>('[data-testid="media-search"] input, input[data-testid="media-search"]').setValue('zzz')
    await vi.waitFor(() => expect(wrapper.text()).toContain(t('cms.media.no_result')))
  })

  // ADM-CMS-27
  it('saves the keywords of the media in its details', async () => {
    api.media.mockResolvedValue({ items: [media({ keywords: ['jeunes'] }), media({ id: 2, name: 'b.jpg' })], pages: 1 })
    const wrapper = await mount()
    await wrapper.findAll('ul li button').find(button => button.text().includes('a.jpg'))!.trigger('click')
    const details = wrapper.find('[data-testid="media-details"]')
    expect(details.find('[data-testid="media-keywords"]').text()).toContain('jeunes')
    await details.findAll('button').find(button => button.text() === 'arbitres')!.trigger('click')
    await details.findAll('button').find(button => button.text() === t('common.save'))!.trigger('click')
    await vi.waitFor(() => expect(api.updateMedia).toHaveBeenCalledWith(1, expect.objectContaining({ keywords: ['jeunes', 'arbitres'] })))
    expect(api.mediaKeywords).toHaveBeenCalledTimes(2)
  })

  // ADM-CMS-34
  it('shows the address of the selected media above the copy button', async () => {
    api.media.mockResolvedValue({ items: [media({ url: '/media/content/a.jpg?v=3' }), media({ id: 2, name: 'b.jpg' })], pages: 1 })
    const wrapper = await mount()
    await wrapper.findAll('ul li button').find(button => button.text().includes('a.jpg'))!.trigger('click')
    const path = wrapper.find('[data-testid="media-path"]')
    expect(path.text()).toBe('/media/content/a.jpg')
    expect(path.element.nextElementSibling?.textContent).toContain(t('cms.media.copy_url'))

    const writeText = vi.fn().mockResolvedValue(undefined)
    Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true })
    await wrapper.findAll('[data-testid="media-details"] button').find(button => button.text() === t('cms.media.copy_url'))!.trigger('click')
    expect(writeText).toHaveBeenCalledWith('/media/content/a.jpg')
  })

  it('offers to open an image in a new tab and to download any other file', async () => {
    api.media.mockResolvedValue({ items: [media({ url: '/media/content/a.jpg?v=3' }), media({ id: 2, name: 'b.pdf', mime: 'application/pdf', url: '/media/content/b.pdf' })], pages: 1 })
    const wrapper = await mount()
    await wrapper.findAll('ul li button').find(button => button.text().includes('a.jpg'))!.trigger('click')
    const open = wrapper.find('[data-testid="media-open"]')
    expect(open.attributes('href')).toBe('/media/content/a.jpg')
    expect(open.attributes('target')).toBe('_blank')
    expect(wrapper.find('[data-testid="media-download"]').exists()).toBe(false)

    await wrapper.findAll('ul li button').find(button => button.text().includes('b.pdf'))!.trigger('click')
    expect(wrapper.find('[data-testid="media-open"]').exists()).toBe(false)
    const download = wrapper.find('[data-testid="media-download"]')
    expect(download.attributes('href')).toBe('/media/content/b.pdf')
    expect(download.attributes('download')).toBe('b.pdf')
  })

  it('enlarges the selected image on click, and closes it by a click or Escape', async () => {
    const wrapper = await mount()
    await wrapper.findAll('ul li button').find(button => button.text().includes('a.jpg'))!.trigger('click')
    const zoomed = () => document.body.querySelector<HTMLButtonElement>('[data-testid="media-zoomed"]')
    expect(zoomed()).toBeNull()

    // `!`: the unlayered `button { cursor: pointer }` of admin.css would win over the utility.
    expect(wrapper.find('[data-testid="media-zoom"]').classes()).toContain('cursor-zoom-in!')
    await wrapper.find('[data-testid="media-zoom"]').trigger('click')
    await nextTick()
    expect(zoomed()?.classList).toContain('cursor-zoom-out!')
    expect(zoomed()?.querySelector('img')?.getAttribute('src')).toContain('/media/content/a.jpg')
    zoomed()!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    await nextTick()
    expect(zoomed()).toBeNull()

    await wrapper.find('[data-testid="media-zoom"]').trigger('click')
    await nextTick()
    zoomed()!.click()
    await nextTick()
    expect(zoomed()).toBeNull()
  })

  // ADM-CMS-32
  it('shows a document by the icon of its type', async () => {
    api.media.mockResolvedValue({ items: [media(), media({ id: 2, name: 'classement.ods', mime: 'application/vnd.oasis.opendocument.spreadsheet' })], pages: 1 })
    const wrapper = await mount()
    const badge = wrapper.find('[data-testid="document-badge"]')
    expect(badge.text()).toBe('ods')
    expect(badge.classes()).toContain('kpi-doc-badge--sheet')
  })
})
