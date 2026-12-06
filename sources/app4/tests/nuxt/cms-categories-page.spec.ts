// PAGE_CMS.md § 2.1, ADM-CMS-33 — categories of the news, managed by profile 1: add (slug from the FR label when
// empty), rename, order, delete only when no article uses the category.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import CategoriesPage from '../../pages/cms/categories.vue'
import type { CmsManagedCategory } from '../../types/cms'
import { track } from './modal-helpers'
import { t } from './helpers'

const category = (id: number, articles: number): CmsManagedCategory => ({ id, slug: `cat-${id}`, label_fr: `Catégorie ${id}`, label_en: '', articles })

const api = vi.hoisted(() => ({ managedCategories: vi.fn(), createCategory: vi.fn(), updateCategory: vi.fn(), reorderCategories: vi.fn(), deleteCategory: vi.fn() }))
mockNuxtImport('useCmsApi', () => () => api)

const mount = async () => {
  const wrapper = track(await mountSuspended(CategoriesPage))
  await vi.waitFor(() => expect(wrapper.findAll('[data-testid="category-row"]')).toHaveLength(3))
  return wrapper
}
const rows = (wrapper: Awaited<ReturnType<typeof mount>>) => wrapper.findAll('[data-testid="category-row"]')
const button = (row: ReturnType<typeof rows>[number], label: string) => row.findAll('button').find(item => item.attributes('aria-label') === label || item.text() === label)!

beforeEach(() => {
  api.managedCategories.mockReset().mockResolvedValue([category(1, 2), category(2, 0), category(3, 1)])
  api.createCategory.mockReset().mockResolvedValue({ id: 4 })
  api.updateCategory.mockReset().mockResolvedValue({ updated: true })
  api.reorderCategories.mockReset().mockImplementation((ids: number[]) => Promise.resolve(ids.map(id => category(id, 0))))
  api.deleteCategory.mockReset().mockResolvedValue({ deleted: true })
})

describe('News categories page', () => {
  it('adds a category with its labels and the optional address', async () => {
    const wrapper = await mount()
    const inputs = wrapper.find('[data-testid="category-add"]').findAll('input')
    await inputs[0]!.setValue('Jeunes')
    await inputs[1]!.setValue('Youth')
    await wrapper.find('[data-testid="category-add"]').trigger('submit')
    await vi.waitFor(() => expect(api.createCategory).toHaveBeenCalledWith({ label_fr: 'Jeunes', label_en: 'Youth', slug: '' }))
    expect(api.managedCategories).toHaveBeenCalledTimes(2)
  })

  it('saves the labels of a category', async () => {
    const wrapper = await mount()
    await rows(wrapper)[1]!.findAll('input')[0]!.setValue('Vie fédérale')
    await button(rows(wrapper)[1]!, t('common.save')).trigger('click')
    expect(api.updateCategory).toHaveBeenCalledWith(2, { label_fr: 'Vie fédérale', label_en: '' })
  })

  it('moves a category down by sending the whole new order', async () => {
    const wrapper = await mount()
    expect(button(rows(wrapper)[0]!, t('cms.category_admin.move_up', { label: 'Catégorie 1' })).attributes('disabled')).toBeDefined()
    await button(rows(wrapper)[0]!, t('cms.category_admin.move_down', { label: 'Catégorie 1' })).trigger('click')
    expect(api.reorderCategories).toHaveBeenCalledWith([2, 1, 3])
  })

  it('deletes only an unused category, after confirmation', async () => {
    const wrapper = await mount()
    expect(button(rows(wrapper)[0]!, t('common.delete')).attributes('disabled')).toBeDefined()
    await button(rows(wrapper)[1]!, t('common.delete')).trigger('click')
    await nextTick()
    expect(document.body.textContent).toContain(t('cms.category_admin.delete_confirm', { label: 'Catégorie 2' }))
    wrapper.findComponent({ name: 'AdminConfirmModal' }).vm.$emit('confirm')
    await vi.waitFor(() => expect(api.deleteCategory).toHaveBeenCalledWith(2))
  })

  it('shows the errors of a refused category under its fields', async () => {
    api.createCategory.mockRejectedValue({ error: 'validation_failed', errors: { slug: 'taken' } })
    const wrapper = await mount()
    await wrapper.find('[data-testid="category-add"]').trigger('submit')
    await vi.waitFor(() => expect(wrapper.find('[data-testid="category-add"]').text()).toContain(t('cms.errors.taken')))
  })

  it('shows the errors of refused labels on their row', async () => {
    api.updateCategory.mockRejectedValue({ error: 'validation_failed', errors: { label_fr: 'required' } })
    const wrapper = await mount()
    await button(rows(wrapper)[2]!, t('common.save')).trigger('click')
    await vi.waitFor(() => expect(rows(wrapper)[2]!.text()).toContain(t('cms.errors.required')))
  })

  it('moves a category up', async () => {
    const wrapper = await mount()
    await button(rows(wrapper)[2]!, t('cms.category_admin.move_up', { label: 'Catégorie 3' })).trigger('click')
    expect(api.reorderCategories).toHaveBeenCalledWith([1, 3, 2])
  })

  it('reloads the list when the deletion is refused, and closes the confirmation on cancel', async () => {
    api.deleteCategory.mockRejectedValue({ error: 'in_use' })
    const wrapper = await mount()
    await button(rows(wrapper)[1]!, t('common.delete')).trigger('click')
    wrapper.findComponent({ name: 'AdminConfirmModal' }).vm.$emit('close')
    await nextTick()
    expect(wrapper.findComponent({ name: 'AdminConfirmModal' }).props('open')).toBe(false)
    await button(rows(wrapper)[1]!, t('common.delete')).trigger('click')
    wrapper.findComponent({ name: 'AdminConfirmModal' }).vm.$emit('confirm')
    await vi.waitFor(() => expect(api.managedCategories).toHaveBeenCalledTimes(2))
  })
})
