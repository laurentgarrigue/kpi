// Page Équipes : « Init. titulaires » avec choix du périmètre, disponible feuilles de présence verrouillées (PAGE_EQUIPES.md).
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import TeamsPage from '../../pages/teams/index.vue'
import { useAuthStore } from '../../stores/authStore'
import { useWorkContextStore } from '../../stores/workContextStore'
import { track } from './modal-helpers'
import { t } from './helpers'

const api = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), del: vi.fn(), getBlob: vi.fn() }))
const route = vi.hoisted(() => ({ path: '/teams', fullPath: '/teams', name: 'teams', params: {}, hash: '', meta: {}, matched: [], query: {} }))
mockNuxtImport('useRoute', () => () => route)
mockNuxtImport('useApi', () => () => api)
mockNuxtImport('useToast', () => () => ({ add: vi.fn() }))
mockNuxtImport('useGuidedTour', () => () => ({ maybeAutoStart: vi.fn() }))

const team = { id: 7, libelle: 'Alpha', codeClub: 'C001', clubLibelle: 'Alpha', numero: 1, poule: '', tirage: 0, logo: null, colors: null, color1: null, color2: null, colorText: null, nbPlayers: 5 }
const journee = { id: 40, codeCompetition: 'N1H', phase: 'Poule A', etape: 1, dateDebut: '2026-06-06', lieu: 'Combourg', type: 'C', codeTypeclt: 'CP', authorized: true }

const mountPage = async (statut: string, verrou: boolean) => {
  api.get.mockImplementation(async (url: string) => {
    if (url === '/admin/games/journees') return { journees: [journee] }
    if (url === '/admin/competition-teams') return { teams: [team], competition: { code: 'N1H', libelle: 'N1H', statut, verrou, codeTypeclt: 'CP' }, total: 1 }
    return {}
  })
  useAuthStore().$patch({ user: { profile: 2, capabilities: [] } as never, effectiveProfile: null })
  useWorkContextStore().$patch({ season: '2026', initialized: true, competitionCodes: ['N1H'], pageCompetitionCode: 'N1H' })
  const wrapper = track(await mountSuspended(TeamsPage))
  await flushPromises()
  return wrapper
}
const startersButton = (wrapper: Awaited<ReturnType<typeof mountPage>>) =>
  wrapper.findAll('button').find(b => b.text() === t('teams_page.init_starters'))
const modalForm = () => document.querySelector<HTMLFormElement>('[data-testid="starters-form"]')!

beforeEach(() => {
  vi.resetAllMocks()
  localStorage.clear()
  api.post.mockResolvedValue({ matchCount: 3 })
})

describe('Init starters on the teams page', () => {
  it('is offered when the presence sheets are locked', async () => {
    expect(startersButton(await mountPage('ON', true))).toBeDefined()
  })

  it('is not offered on an ended competition', async () => {
    expect(startersButton(await mountPage('END', true))).toBeUndefined()
  })

  it('lets a selection of teams be initialised, and nothing else, when the presence sheets are locked', async () => {
    const wrapper = await mountPage('ON', true)
    await wrapper.find('tbody input[type="checkbox"]').trigger('change')
    const hasButton = (key: string) => wrapper.findAll('button').some(b => b.text() === t(key))
    expect(hasButton('teams_page.bulk.init_starters')).toBe(true)
    expect(hasButton('teams_page.bulk.delete')).toBe(false)
  })

  it('offers no selection on an ended competition', async () => {
    const wrapper = await mountPage('END', true)
    expect(wrapper.find('tbody input[type="checkbox"]').exists()).toBe(false)
  })

  it.each([['team', '7'], ['journee', '40'], ['competition', 'N1H']])('initialises the %s chosen in the window', async (scope, value) => {
    const wrapper = await mountPage('ON', false)
    await startersButton(wrapper)!.trigger('click')
    await flushPromises()
    const radio = modalForm().querySelector<HTMLInputElement>(`input[value="${scope}"]`)!
    radio.click()
    await flushPromises()
    modalForm().dispatchEvent(new Event('submit'))
    await flushPromises()
    expect(api.post).toHaveBeenCalledWith('/admin/games/bulk/init-starters', { season: '2026', scope, value })
  })
})
