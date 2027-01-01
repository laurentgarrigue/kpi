// Page Matchs sur une compétition terminée : aucune action d'écriture n'est proposée, api2 les refuserait (PAGE_MATCHS.md).
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import GamesPage from '../../pages/games/index.vue'
import { useAuthStore } from '../../stores/authStore'
import { useWorkContextStore } from '../../stores/workContextStore'
import { track } from './modal-helpers'
import { t } from './helpers'

const api = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), del: vi.fn(), getBlob: vi.fn() }))
const route = vi.hoisted(() => ({ path: '/games', fullPath: '/games', name: 'games', params: {}, hash: '', meta: {}, matched: [], query: {} }))
mockNuxtImport('useRoute', () => () => route)
mockNuxtImport('useApi', () => () => api)
mockNuxtImport('useToast', () => () => ({ add: vi.fn() }))
mockNuxtImport('useGuidedTour', () => () => ({ maybeAutoStart: vi.fn() }))

const game = (id: number, competitionStatut: string) => ({
  id, idJournee: id, numeroOrdre: id, dateMatch: '2026-06-06', heureMatch: '10:00', libelle: 'M', terrain: '1', type: 'C',
  statut: 'ATT', periode: null, publication: 'N', validation: 'N', imprime: 'N', coeffA: 1, coeffB: 1, scoreA: '', scoreB: '',
  scoreDetailA: '', scoreDetailB: '', idEquipeA: 1, idEquipeB: 2, equipeA: 'A', equipeB: 'B', codeCompetition: 'N1H',
  competitionStatut, authorized: true,
})

const mountPage = async (games: ReturnType<typeof game>[]) => {
  api.get.mockImplementation(async (url: string) => {
    if (url === '/admin/games') return { games, total: games.length, totalPages: 1, page: 1, phaseLibelle: false, dates: [] }
    if (url === '/admin/games/journees') return { journees: [] }
    return {}
  })
  useAuthStore().$patch({ user: { profile: 2, capabilities: [] } as never, effectiveProfile: null })
  useWorkContextStore().$patch({ season: '2026', initialized: true, competitionCodes: ['N1H'], pageCompetitionCodeAll: 'N1H' })
  const wrapper = track(await mountSuspended(GamesPage))
  await flushPromises()
  return wrapper
}
type Page = Awaited<ReturnType<typeof mountPage>>
const toggles = (wrapper: Page, titleKey: string) => wrapper.findAll(`tbody button[title="${t(titleKey)}"]`)
const selectAll = async (wrapper: Page) => {
  await wrapper.find('thead input[type="checkbox"]').trigger('change')
}
const hasButton = (wrapper: Page, labelKey: string) => wrapper.findAll('button').some(b => b.text() === t(labelKey))

beforeEach(() => {
  vi.resetAllMocks()
  localStorage.clear()
})

const TOGGLE_TITLES = ['games.unpublished', 'games.unlocked', 'games.field.printed']

describe('Games of an ended competition', () => {
  it.each(TOGGLE_TITLES)('disables the "%s" toggle and calls nothing', async (titleKey) => {
    const wrapper = await mountPage([game(1, 'END')])
    const button = toggles(wrapper, titleKey)[0]!
    expect(button.attributes('disabled')).toBeDefined()
    await button.trigger('click')
    expect(api.patch).not.toHaveBeenCalled()
  })

  it('offers no edit button', async () => {
    const wrapper = await mountPage([game(1, 'END')])
    expect(wrapper.findAll(`button[title="${t('common.edit')}"]`)).toHaveLength(0)
  })

  it('keeps the match sheets but no write among the bulk actions', async () => {
    const wrapper = await mountPage([game(1, 'END')])
    await selectAll(wrapper)
    expect(hasButton(wrapper, 'games.bulk.match_sheets')).toBe(true)
    for (const key of ['games.bulk.publish', 'games.bulk.lock', 'games.bulk.toggle_printed', 'games.bulk.change_date', 'games.bulk.delete']) {
      expect(hasButton(wrapper, key), key).toBe(false)
    }
  })

  it('sends only the games of the other competitions in a bulk write', async () => {
    api.patch.mockResolvedValue({ updated: 1 })
    const wrapper = await mountPage([game(1, 'END'), game(2, 'ON')])
    await selectAll(wrapper)
    await wrapper.findAll('button').find(b => b.text() === t('games.bulk.toggle_printed'))!.trigger('click')
    await flushPromises()
    expect(api.patch.mock.calls.map(([url]) => url)).toEqual(['/admin/games/2/printed'])
  })

  it('leaves the toggles of a running competition enabled', async () => {
    const wrapper = await mountPage([game(1, 'ON')])
    for (const key of TOGGLE_TITLES) expect(toggles(wrapper, key)[0]!.attributes('disabled'), key).toBeUndefined()
  })
})
