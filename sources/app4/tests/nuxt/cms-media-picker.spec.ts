// PAGE_CMS.md § 4 — media library in a modal: search and filters (ADM-CMS-28), pick an existing file, or send new ones
// through the upload dialog of the media library (ADM-CMS-29).
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import MediaPicker from '../../components/cms/MediaPicker.vue'
import MediaUploadDialog from '../../components/cms/MediaUploadDialog.vue'
import type { CmsMedia } from '../../types/cms'
import { track } from './modal-helpers'
import { t } from './helpers'

const media = (overrides: Partial<CmsMedia> = {}): CmsMedia => ({
  id: 1, url: 'https://kpi.localhost/img/cms/photo.jpg?v=2', thumbnail: '/img/cms/photo-thumb.jpg', name: 'photo.jpg', mime: 'image/jpeg',
  width: 800, height: 600, size: 1000, alt_fr: 'Une photo', alt_en: 'A photo', credit: '', album_id: null, keywords: [], created_at: '', updated_at: '', ...overrides,
})

const api = vi.hoisted(() => ({ media: vi.fn(), uploadMedia: vi.fn(), albums: vi.fn(), mediaKeywords: vi.fn() }))
mockNuxtImport('useCmsApi', () => () => api)

const mount = async (props: Record<string, unknown> = {}) => track(await mountSuspended(MediaPicker, { props: { open: false, ...props } }))
const open = async (props: Record<string, unknown> = {}) => {
  const wrapper = await mount(props)
  await wrapper.setProps({ open: true })
  await vi.waitFor(() => expect(api.media).toHaveBeenCalled())
  await nextTick()
  return wrapper
}
const flush = async () => { await nextTick(); await nextTick() }
const items = () => [...document.body.querySelectorAll<HTMLButtonElement>('[data-testid="media-picker-grid"] li button')]
const fileInput = () => document.body.querySelector<HTMLInputElement>('[data-testid="media-file"]')!
const chooseFiles = async (files: File[]) => {
  Object.defineProperty(fileInput(), 'files', { value: files, configurable: true })
  fileInput().dispatchEvent(new Event('change', { bubbles: true }))
  await nextTick()
}
const png = () => new File(['x'], 'logo.png', { type: 'image/png' })
const pdf = () => new File(['x'], 'rules.pdf', { type: 'application/pdf' })

beforeEach(() => {
  api.media.mockReset().mockResolvedValue({ items: [media(), media({ id: 2, name: 'rules.pdf', mime: 'application/pdf' })], pages: 1 })
  api.uploadMedia.mockReset()
  api.albums.mockReset().mockResolvedValue([{ id: 3, slug: 'cdf', title_fr: 'Championnat de France', title_en: '', cover_media_id: null, media_count: 4 }])
  api.mediaKeywords.mockReset().mockResolvedValue([{ keyword: 'jeunes', count: 2 }, { keyword: 'arbitres', count: 0 }])
})

describe('CmsMediaPicker — library', () => {
  it('loads the library only when it opens', async () => {
    const wrapper = await mount()
    expect(api.media).not.toHaveBeenCalled()
    await wrapper.setProps({ open: true })
    await vi.waitFor(() => expect(api.media).toHaveBeenCalledWith({ page: 1 }))
    expect(api.media).toHaveBeenCalledTimes(1)
  })

  it('asks the library for one type of media when told so, and hides the type filter', async () => {
    await open({ type: 'image' })
    expect(api.media).toHaveBeenCalledWith({ page: 1, type: 'image' })
    expect(document.body.querySelector('[data-testid="media-filter-type"]')).toBeNull()
  })

  it('shows images as thumbnails with their alternative text, documents by the icon of their type and their name', async () => {
    await open()
    await flush()
    const img = document.body.querySelector<HTMLImageElement>('[data-testid="media-picker-grid"] img')!
    expect(img.alt).toBe('Une photo')
    expect(items()).toHaveLength(2)
    expect(items()[1]!.textContent).toContain('rules.pdf')
    expect(items()[1]!.querySelector('img')).toBeNull()
    expect(items()[1]!.querySelector('[data-testid="document-badge"]')!.className).toContain('kpi-doc-badge--pdf')
  })

  it('selects the media that is clicked', async () => {
    const wrapper = await open()
    await flush()
    items()[1]!.click()
    expect(wrapper.emitted('select')![0]![0]).toMatchObject({ id: 2 })
  })

  it('says when nothing matches', async () => {
    api.media.mockResolvedValue({ items: [], pages: 1 })
    await open()
    await flush()
    expect(document.body.textContent).toContain(t('cms.media.no_result'))
  })

  it('has no pager for a single page', async () => {
    await open()
    await flush()
    expect(document.body.querySelector(`button[aria-label="${t('cms.next_page')}"]`)).toBeNull()
  })

  it('shows the pager when the library has several pages and loads the next one', async () => {
    api.media.mockResolvedValue({ items: [media()], pages: 3 })
    await open()
    await flush()
    const next = document.body.querySelector<HTMLButtonElement>(`button[aria-label="${t('cms.next_page')}"]`)!
    expect(next).not.toBeNull()
    next.click()
    await vi.waitFor(() => expect(api.media).toHaveBeenLastCalledWith({ page: 2 }))
  })

  it('closes from the modal', async () => {
    const wrapper = await open()
    document.body.querySelector<HTMLElement>('.bg-black\\/50')!.click()
    expect(wrapper.emitted('close')).toHaveLength(1)
  })
})

describe('CmsMediaPicker — search (ADM-CMS-28)', () => {
  it('searches the library once typing pauses, from page 1', async () => {
    api.media.mockResolvedValue({ items: [media()], pages: 3 })
    await open()
    await flush()
    document.body.querySelector<HTMLButtonElement>(`button[aria-label="${t('cms.next_page')}"]`)!.click()
    await vi.waitFor(() => expect(api.media).toHaveBeenLastCalledWith({ page: 2 }))
    const search = document.body.querySelector<HTMLInputElement>('[data-testid="media-search"] input, input[data-testid="media-search"]')!
    search.value = 'finale gardien'
    search.dispatchEvent(new Event('input', { bubbles: true }))
    await vi.waitFor(() => expect(api.media).toHaveBeenLastCalledWith({ page: 1, q: 'finale gardien' }))
  })

  it('filters on an album and a keyword, the used keywords only', async () => {
    const wrapper = await open()
    await flush()
    // Filters in order: type, album, keyword.
    const [, albumSelect, keywordSelect] = wrapper.findAllComponents({ name: 'USelect' })
    if (!albumSelect || !keywordSelect) throw new Error('filters not found')
    expect(keywordSelect.props('items')).toEqual([{ label: t('cms.media.all_keywords'), value: 'all' }, { label: 'jeunes (2)', value: 'jeunes' }])
    keywordSelect.vm.$emit('update:modelValue', 'jeunes')
    await vi.waitFor(() => expect(api.media).toHaveBeenLastCalledWith({ page: 1, keyword: 'jeunes' }))
    albumSelect.vm.$emit('update:modelValue', '3')
    await vi.waitFor(() => expect(api.media).toHaveBeenLastCalledWith({ page: 1, keyword: 'jeunes', album: '3' }))
  })
})

describe('CmsMediaPicker — upload (ADM-CMS-29)', () => {
  const dialog = (wrapper: Awaited<ReturnType<typeof open>>) => wrapper.findComponent(MediaUploadDialog)

  it('opens the upload dialog of the media library with the chosen files', async () => {
    const wrapper = await open()
    expect(dialog(wrapper).props('files')).toEqual([])
    await chooseFiles([png(), pdf()])
    expect(dialog(wrapper).props('files').map((file: File) => file.name)).toEqual(['logo.png', 'rules.pdf'])
    expect(document.body.querySelector('[data-testid="media-upload-dialog"]')).not.toBeNull()
    expect(document.body.querySelector('[data-testid="media-upload-keywords"]')).not.toBeNull()
  })

  it('picks the media at once when a single file was sent', async () => {
    const wrapper = await open()
    await chooseFiles([png()])
    dialog(wrapper).vm.$emit('uploaded', [media({ id: 9, name: 'logo.png' })])
    await flush()
    expect(wrapper.emitted('select')).toEqual([[expect.objectContaining({ id: 9 })]])
    expect(dialog(wrapper).props('files')).toEqual([])
  })

  it('reloads the library, search cleared, when several files were sent', async () => {
    const wrapper = await open()
    await chooseFiles([png(), pdf()])
    api.media.mockClear()
    dialog(wrapper).vm.$emit('uploaded', [media({ id: 9 }), media({ id: 10 })])
    await vi.waitFor(() => expect(api.media).toHaveBeenCalledWith({ page: 1 }))
    expect(wrapper.emitted('select')).toBeUndefined()
  })

  it('picks nothing when no file could be sent', async () => {
    const wrapper = await open()
    await chooseFiles([pdf()])
    dialog(wrapper).vm.$emit('uploaded', [])
    await flush()
    expect(wrapper.emitted('select')).toBeUndefined()
  })

  it('accepts the images and the documents of the library', async () => {
    await open()
    expect(fileInput().accept).toContain('.xlsx')
    expect(fileInput().accept).toContain('image/jpeg')
    expect(fileInput().multiple).toBe(true)
  })
})
