// Component test (project `nuxt`): groups given group medals in a season, FEATURE_MATCH_MEDALS.md § 13.9 (MED-103).
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import MedalGroupSelection from '../../components/MedalGroupSelection.vue'

const api = { get: vi.fn(), put: vi.fn() }
const toast = { add: vi.fn() }
mockNuxtImport('useApi', () => () => api)
mockNuxtImport('useToast', () => () => toast)

const group = (code: string, finished: boolean, selected = finished, level: string | null = 'NAT') => ({ code, label: `Groupe ${code}`, level, finished, selected })
const response = (selection: string[] | null) => ({ selection, groups: [group('N1H', true), group('N2H', true), group('N3H', false, false, null)] })

const open = async () => {
  const wrapper = await mountSuspended(MedalGroupSelection, { props: { season: '2027' } })
  const details = wrapper.find('details')
  ;(details.element as HTMLDetailsElement).open = true
  await details.trigger('toggle')
  await flushPromises()
  return wrapper
}
const button = (wrapper: Awaited<ReturnType<typeof open>>, text: string) => wrapper.findAll('button').find(item => item.text() === text)!

beforeEach(() => {
  vi.resetAllMocks()
  api.get.mockResolvedValue(response(null))
  api.put.mockImplementation(async (_path: string, body: { groups: string[] | null }) => response(body.groups))
})

describe('MedalGroupSelection', () => {
  it('loads the groups of the season on the first opening only, every finished group checked by default', async () => {
    const wrapper = await mountSuspended(MedalGroupSelection, { props: { season: '2027' } })
    expect(api.get).not.toHaveBeenCalled()
    expect(wrapper.find('summary').text()).not.toContain('every finished group')

    const opened = await open()
    expect(api.get).toHaveBeenCalledWith('/admin/medals/seasons/2027/groups')
    expect(opened.find('summary').text()).toContain('every finished group')
    const boxes = opened.findAll('input[type="checkbox"]').map(box => (box.element as HTMLInputElement).checked)
    expect(boxes).toEqual([true, true, false])
    expect(opened.findAll('li')[2]!.text()).toContain('not finished')
  })

  it('saves the groups checked, then says how many are selected', async () => {
    const wrapper = await open()
    await wrapper.findAll('input[type="checkbox"]')[1]!.setValue(false)
    await button(wrapper, 'Save the selection').trigger('click')
    await flushPromises()

    expect(api.put).toHaveBeenCalledWith('/admin/medals/seasons/2027/groups/selection', { groups: ['N1H'] })
    expect(wrapper.find('summary').text()).toContain('1 group selected')
    expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ color: 'success' }))
  })

  it('goes back to every finished group', async () => {
    api.get.mockResolvedValue(response(['N1H']))
    const wrapper = await open()
    await button(wrapper, 'Every finished group').trigger('click')
    await flushPromises()

    expect(api.put).toHaveBeenCalledWith('/admin/medals/seasons/2027/groups/selection', { groups: null })
    expect(wrapper.find('summary').text()).toContain('every finished group')
  })

  it('says when the selection could not be saved', async () => {
    api.put.mockRejectedValue(new Error('500'))
    const wrapper = await open()
    await button(wrapper, 'Save the selection').trigger('click')
    await flushPromises()

    expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ color: 'error' }))
  })
})
