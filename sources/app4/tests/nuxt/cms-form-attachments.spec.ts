// PAGE_CMS.md § 4 — the event and the competition a form is attached to are searched by name, not typed as codes.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import FormEditor from '../../pages/cms/forms/[id]/index.vue'
import { track } from './modal-helpers'
import { t } from './helpers'

const api = vi.hoisted(() => ({ form: vi.fn(), saveForm: vi.fn() }))
const get = vi.fn()
mockNuxtImport('useCmsApi', () => () => api)
mockNuxtImport('useApi', () => () => ({ get }))

const stored = {
  id: 5, slug: 'tournoi', title_fr: 'Tournoi', title_en: '', status: 'draft', updated_at: '2026-11-30 14:05:00', updated_by_name: 'Marie Dupont',
  intro_fr: '', intro_en: '', event_id: 77, competition: '2999/RCH', fields: [], public_list: false, public_columns: [], opens_at: null,
  closes_at: null, capacity: null, waiting_list: false, confirmation_mode: 'auto', payment_url: '', notify_emails: '', confirmation_text_fr: '',
  purpose_fr: '', retention_days: 365,
}

describe('form editor attachments', () => {
  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    get.mockReset()
    get.mockResolvedValue([{ ref: '78', label: 'Tournoi de printemps', detail: 'N° 78 · Lacville 2999' }])
    api.form.mockResolvedValue(stored)
    api.saveForm.mockImplementation(async form => form)
  })
  afterEach(() => vi.useRealTimers())

  it('shows the attached event and competition, and attaches another event picked by its name', async () => {
    const wrapper = track(await mountSuspended(FormEditor, { route: '/cms/forms/5' }))
    const inputs = await vi.waitFor(() => {
      const found = ['event', 'competition'].map(kind => wrapper.find(`input[placeholder="${t(`cms.articles.link_placeholder.${kind}`)}"]`))
      expect(found.every(input => input.exists())).toBe(true)
      return found
    })
    expect(inputs.map(input => (input.element as HTMLInputElement).value)).toEqual(['77', '2999/RCH'])

    await inputs[0]!.setValue('printemps')
    vi.advanceTimersByTime(400)
    await flushPromises()
    expect(get).toHaveBeenCalledWith('/admin/cms/link-targets', { kind: 'event', q: 'printemps' })
    await wrapper.find('[role="option"] button').trigger('click')

    await wrapper.findAll('button').find(button => button.text() === t('common.save'))!.trigger('click')
    await flushPromises()
    expect(api.saveForm).toHaveBeenCalledWith(expect.objectContaining({ event_id: 78, competition: '2999/RCH' }))
  })
})
