// PAGE_CMS.md § 2.2 — the target of an article link is searched by name or code; only a pick gives the ref.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import LinkTargetPicker from '../../components/cms/LinkTargetPicker.vue'

const get = vi.fn()
mockNuxtImport('useApi', () => () => ({ get }))

const alpha = { ref: 'C001', label: 'Club Alpha Lacville', detail: 'C001' }
const typeAndWait = async (wrapper: Awaited<ReturnType<typeof mountSuspended>>, text: string) => {
  await wrapper.find('input').setValue(text)
  vi.advanceTimersByTime(400)
  await flushPromises()
}

describe('CmsLinkTargetPicker', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    get.mockReset()
    get.mockResolvedValue([alpha])
  })
  afterEach(() => vi.useRealTimers())

  it('searches the targets of its kind by the typed name, and picks the ref', async () => {
    const wrapper = await mountSuspended(LinkTargetPicker, { props: { kind: 'club', modelValue: '' } })
    await typeAndWait(wrapper, 'alpha')
    expect(get).toHaveBeenCalledWith('/admin/cms/link-targets', { kind: 'club', q: 'alpha' })
    await wrapper.find('[role="option"] button').trigger('click')
    expect(wrapper.emitted('update:modelValue')).toEqual([['C001']])
    expect((wrapper.find('input').element as HTMLInputElement).value).toBe('Club Alpha Lacville (C001)')
  })

  it('does not search below two characters', async () => {
    const wrapper = await mountSuspended(LinkTargetPicker, { props: { kind: 'club', modelValue: '' } })
    await typeAndWait(wrapper, 'a')
    expect(get).not.toHaveBeenCalled()
  })

  it('forgets the picked target as soon as the term is edited', async () => {
    const wrapper = await mountSuspended(LinkTargetPicker, { props: { kind: 'club', modelValue: 'C001' } })
    await typeAndWait(wrapper, 'brav')
    expect(wrapper.emitted('update:modelValue')).toEqual([['']])
  })

  it('starts over when the kind changes', async () => {
    const wrapper = await mountSuspended(LinkTargetPicker, { props: { kind: 'club', modelValue: 'C001' } })
    await wrapper.setProps({ kind: 'event' })
    expect(wrapper.emitted('update:modelValue')).toEqual([['']])
    expect((wrapper.find('input').element as HTMLInputElement).value).toBe('')
  })
})
