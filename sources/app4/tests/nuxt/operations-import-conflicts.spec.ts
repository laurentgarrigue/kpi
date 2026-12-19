// Component test (project `nuxt`): Operations › Import/Export — an import refused for gameday id conflicts (EIS-5,
// GAMEDAY_IMPORT_AND_CREATION_SAFETY.md) lists the conflicts instead of a generic error.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import ImportExportTab from '../../components/operations/ImportExportTab.vue'
import { t } from './helpers'

const api = { get: vi.fn(), post: vi.fn(), upload: vi.fn() }
const toast = { add: vi.fn() }
mockNuxtImport('useApi', () => () => api)
mockNuxtImport('useToast', () => () => toast)

const conflict = {
  id: 99001,
  database: { competition: 'TSTCH', season: '2999' },
  file: { competition: 'SCA', season: '2997' },
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any
const mountReadyToImport = async (): Promise<{ wrapper: any, vm: any }> => {
  const wrapper = await mountSuspended(ImportExportTab)
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  const vm = wrapper.vm as any
  vm.activeSubTab = 'import'
  vm.importEventId = 80
  vm.importFile = new File(['{}'], 'event.json', { type: 'application/json' })
  vm.doubleConfirmInput = '80'
  await flushPromises()
  return { wrapper, vm }
}

beforeEach(() => {
  vi.resetAllMocks()
})

describe('EIS-5: import refused for gameday id conflicts', () => {
  it('lists each conflict (id, competition and season in the database and in the file), without a generic error', async () => {
    api.upload.mockRejectedValue({ status: 409, message: 'Import refusé', conflicts: [conflict] })
    const { wrapper, vm } = await mountReadyToImport()

    await vm.confirmImport()
    await flushPromises()

    const panel = wrapper.find('[data-testid="import-conflicts"]')
    expect(panel.exists()).toBe(true)
    expect(panel.text()).toContain(t('operations.import_export.conflict_title'))
    expect(panel.text()).toContain('99001')
    expect(panel.text()).toContain('TSTCH')
    expect(panel.text()).toContain('2999')
    expect(panel.text()).toContain('SCA')
    expect(panel.text()).toContain('2997')
    expect(toast.add).not.toHaveBeenCalledWith(expect.objectContaining({ color: 'error', description: t('operations.import_export.error_import') }))
    expect(vm.doubleConfirmModal).toBe(false)
  })

  it('does not let the API client raise its own error toast for the 409', async () => {
    api.upload.mockRejectedValue({ status: 409, conflicts: [conflict] })
    const { vm } = await mountReadyToImport()

    await vm.confirmImport()

    expect(api.upload).toHaveBeenCalledWith('/admin/operations/events/80/import', expect.any(FormData), [409])
  })

  it('keeps the generic error for any other failure and shows no conflict panel', async () => {
    api.upload.mockRejectedValue({ status: 500, message: 'boom' })
    const { wrapper, vm } = await mountReadyToImport()

    await vm.confirmImport()
    await flushPromises()

    expect(wrapper.find('[data-testid="import-conflicts"]').exists()).toBe(false)
    expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ color: 'error', description: t('operations.import_export.error_import') }))
  })

  it('forgets the conflicts when another file is chosen', async () => {
    api.upload.mockRejectedValue({ status: 409, conflicts: [conflict] })
    const { wrapper, vm } = await mountReadyToImport()
    await vm.confirmImport()
    await flushPromises()

    vm.clearImportFile()
    await flushPromises()

    expect(wrapper.find('[data-testid="import-conflicts"]').exists()).toBe(false)
  })
})
