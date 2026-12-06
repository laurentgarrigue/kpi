// PAGE_CMS.md ADM-CMS-35 — article, page and form editors: the action buttons sit in the right column, above the
// last modification, and the whole column stays in view while the content scrolls (.cms-editor-aside).
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import ArticleEditor from '../../pages/cms/articles/[id].vue'
import PageEditor from '../../pages/cms/pages/[id].vue'
import FormEditor from '../../pages/cms/forms/[id]/index.vue'
import { track } from './modal-helpers'
import { t } from './helpers'

const revision = { id: 5, slug: 'contenu', title_fr: 'Contenu', title_en: '', status: 'draft', updated_at: '2026-11-30 14:05:00', updated_by_name: 'Marie Dupont' }
const api = vi.hoisted(() => ({ article: vi.fn(), categories: vi.fn(), page: vi.fn(), pages: vi.fn(), form: vi.fn() }))
mockNuxtImport('useCmsApi', () => () => api)

beforeEach(() => {
  api.categories.mockResolvedValue([])
  api.article.mockResolvedValue({ ...revision, lead_fr: '', lead_en: '', body_fr: '', body_en: '', cover_media_id: null, published_at: null, signature: '', categories: [], links: [], seo_title_fr: '', seo_title_en: '', seo_description_fr: '', seo_description_en: '' })
  api.pages.mockResolvedValue([])
  api.page.mockResolvedValue({ ...revision, body_fr: '', body_en: '', parent_id: null, seo_title_fr: '', seo_title_en: '', seo_description_fr: '', seo_description_en: '' })
  api.form.mockResolvedValue({ ...revision, intro_fr: '', intro_en: '', event_id: null, competition: null, fields: [
    { key: 'age', type: 'number', label_fr: 'Âge', label_en: '', required: true, help_fr: '', help_en: '', options: [], min: 8, max: 99 },
    { key: 'taille', type: 'select', label_fr: 'Taille', label_en: '', required: false, help_fr: '', help_en: '', options: [{ value: 's', label_fr: 'S', label_en: '' }], min: null, max: null },
  ], public_list: true, public_columns: ['taille'], opens_at: null, closes_at: null, capacity: null, waiting_list: false, confirmation_mode: 'auto', payment_url: '', notify_emails: '', confirmation_text_fr: '', purpose_fr: '', retention_days: 365 })
})

describe.each([
  ['article', ArticleEditor, '/cms/articles/5'],
  ['page', PageEditor, '/cms/pages/5'],
  ['form', FormEditor, '/cms/forms/5'],
])('%s editor', (_name, editor, route) => {
  it('puts the action buttons in the sticky right column, above the last modification', async () => {
    const wrapper = track(await mountSuspended(editor, { route }))
    const aside = await vi.waitFor(() => {
      const found = wrapper.find('[data-testid="editor-aside"]')
      expect(found.exists()).toBe(true)
      return found
    })
    expect(aside.classes()).toContain('cms-editor-aside')
    const actions = aside.find('[data-testid="editor-actions"]')
    expect(actions.text()).toContain(t('common.save'))
    const revisionInfo = aside.find('[data-testid="revision-info"]')
    expect(revisionInfo.text()).toContain('Marie Dupont')
    expect(actions.element.compareDocumentPosition(revisionInfo.element) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
    expect(wrapper.findAll('button').filter(button => button.text() === t('common.save'))).toHaveLength(1)
  })
})
