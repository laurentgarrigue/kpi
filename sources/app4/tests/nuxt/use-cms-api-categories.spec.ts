// PAGE_CMS.md § 2.1, ADM-CMS-33 — api2 routes of the categories screen (profile 1).
import { describe, expect, it, vi } from 'vitest'
import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import { useCmsApi } from '../../composables/useCmsApi'

const api = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), put: vi.fn(), del: vi.fn() }))
mockNuxtImport('useApi', () => () => api)

describe('useCmsApi — categories', () => {
  it('calls the category routes of api2', () => {
    const cms = useCmsApi()
    cms.managedCategories()
    cms.createCategory({ slug: '', label_fr: 'Jeunes', label_en: '' })
    cms.updateCategory(4, { label_fr: 'Vie fédérale', label_en: '' })
    cms.reorderCategories([2, 1])
    cms.deleteCategory(3)
    expect(api.get).toHaveBeenCalledWith('/admin/cms/categories/manage')
    expect(api.post).toHaveBeenCalledWith('/admin/cms/categories', { slug: '', label_fr: 'Jeunes', label_en: '' })
    expect(api.put).toHaveBeenCalledWith('/admin/cms/categories/4', { label_fr: 'Vie fédérale', label_en: '' })
    expect(api.put).toHaveBeenCalledWith('/admin/cms/categories/order', { ids: [2, 1] })
    expect(api.del).toHaveBeenCalledWith('/admin/cms/categories/3')
  })
})
