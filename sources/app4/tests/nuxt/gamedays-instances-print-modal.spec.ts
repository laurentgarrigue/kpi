// Component tests (project `nuxt`): jury d'appel modifiable avant l'impression de la feuille d'instances
// (PDF_GOTENBERG.md § 7.2, INST-05).
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import InstancesPrintModal from '../../components/gamedays/InstancesPrintModal.vue'
import { track } from './modal-helpers'
import { t } from './helpers'

const api = { get: vi.fn() }
const pdf = { openDocument: vi.fn() }
mockNuxtImport('useApi', () => () => api)
mockNuxtImport('usePdf', () => () => pdf)

const gameday = { id: 9801, codeSaison: '2998', codeCompetition: 'NDES' }
const proposed = [
  { role: 'Délégué CNA (président du jury)', name: 'DESIGNE Délégué' },
  { role: "Responsable de l'organisation (R1)", name: 'DESIGNE Arbitre' },
  { role: 'Représentant des compétiteurs', name: 'DESIGNE Sansclub' },
  { role: "Membre du jury d'appel", name: '' },
]

const mount = async () => {
  const wrapper = track(await mountSuspended(InstancesPrintModal, { props: { open: true, gameday } }))
  await flushPromises()
  return wrapper
}
const inputs = (label: string) => [...document.body.querySelectorAll<HTMLInputElement>('input')].filter(input => input.getAttribute('aria-label')?.startsWith(label))
const type = (input: HTMLInputElement, value: string) => {
  input.value = value
  input.dispatchEvent(new Event('input'))
}

beforeEach(() => {
  vi.resetAllMocks()
  api.get.mockResolvedValue({ jury: proposed })
})

describe('InstancesPrintModal', () => {
  it('INST-05 : the 4 members of the appeal jury are proposed by api2, role and name editable', async () => {
    await mount()

    expect(api.get).toHaveBeenCalledWith('/admin/pdf/instances/appeal-jury', expect.objectContaining({ season: '2998', competition: 'NDES', gameday: 9801 }))
    expect(inputs(t('gamedays.instances_print.role')).map(input => input.value)).toEqual(proposed.map(member => member.role))
    expect(inputs(t('gamedays.instances_print.name')).map(input => input.value)).toEqual(proposed.map(member => member.name))
  })

  it('INST-05 : printing sends the edited jury to the instances document and closes the window', async () => {
    const wrapper = await mount()
    const names = inputs(t('gamedays.instances_print.name'))
    type(names[2]!, 'NOUVEAU Représentant')
    type(names[3]!, 'QUATRIEME Membre')

    document.body.querySelector('form')!.dispatchEvent(new Event('submit'))
    await flushPromises()

    expect(pdf.openDocument).toHaveBeenCalledWith('instances', expect.objectContaining({
      season: '2998',
      competition: 'NDES',
      gameday: 9801,
      jury1_name: 'DESIGNE Délégué',
      jury3_name: 'NOUVEAU Représentant',
      jury4_role: "Membre du jury d'appel",
      jury4_name: 'QUATRIEME Membre',
    }))
    expect(wrapper.emitted('close')).toHaveLength(1)
  })
})
