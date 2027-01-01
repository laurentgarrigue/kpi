// Contrôle équipement d'une compétition terminée : lecture seule (PAGE_SCRUTINEERING.md, ADM-SCR-24).
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import TeamPage from '../../pages/scrutineering/team/[teamId].vue'
import { track } from './modal-helpers'
import { t } from './helpers'

const api = vi.hoisted(() => ({ get: vi.fn(), put: vi.fn(), del: vi.fn() }))
const route = vi.hoisted(() => ({ path: '/scrutineering/team/9381', fullPath: '/scrutineering/team/9381', name: 'scrutineering-team', params: { teamId: '9381' }, hash: '', meta: {}, matched: [], query: {} }))
mockNuxtImport('useRoute', () => () => route)
mockNuxtImport('useApi', () => () => api)
mockNuxtImport('useToast', () => () => ({ add: vi.fn() }))

const sheet = (ended: boolean) => ({
  team: { team_id: 9381, label: 'Alpha', club: 'C001', club_label: 'Alpha', logo: null, competition_code: 'SCA', competition_label: 'SCA', season: '2026', locked: ended, ended },
  players: [{ player_id: 1, last_name: 'DOE', first_name: 'Jo', num: 1, cap: '-', kayak_status: 0, vest_status: 0, helmet_status: 0, paddle_count: 0, comment: '' }],
  lastUpdate: null,
})

const mountPage = async (ended: boolean) => {
  api.get.mockImplementation(async (url: string) => (url.endsWith('/players') ? sheet(ended) : []))
  const wrapper = track(await mountSuspended(TeamPage))
  await flushPromises()
  return wrapper
}
const writeButtons = (wrapper: Awaited<ReturnType<typeof mountPage>>) => [
  ...['kayak_status', 'vest_status', 'helmet_status', 'paddle_count'].map(p => wrapper.find(`[data-testid="${p}-1"]`)),
  wrapper.find(`button[title="${t('scrutineering.add_comment')}"]`),
]
const resetButton = (wrapper: Awaited<ReturnType<typeof mountPage>>) => wrapper.findAll('button').find(b => b.text() === t('scrutineering.reset'))

beforeEach(() => vi.resetAllMocks())

describe('ADM-SCR-24: equipment control of an ended competition', () => {
  it('is read-only and says why', async () => {
    const wrapper = await mountPage(true)
    for (const button of writeButtons(wrapper)) expect(button.attributes('disabled')).toBeDefined()
    expect(resetButton(wrapper)).toBeUndefined()
    expect(wrapper.text()).toContain(t('scrutineering.ended_notice'))
  })

  it('stays editable while the competition runs', async () => {
    const wrapper = await mountPage(false)
    for (const button of writeButtons(wrapper)) expect(button.attributes('disabled')).toBeUndefined()
    expect(resetButton(wrapper)).toBeDefined()
  })
})
