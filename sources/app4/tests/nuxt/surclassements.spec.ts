// PAGE_SURCLASSEMENTS.md § 4 and FEATURE_SURCLASSEMENTS_CNA.md § 4: the list page and the athlete block.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import AthleteSurclassements from '../../components/admin/AthleteSurclassements.vue'
import CategoriesManager from '../../components/admin/SurclassementCategoriesManager.vue'
import PlayerAutocomplete from '../../components/admin/PlayerAutocomplete.vue'
import SurclassementsPage from '../../pages/surclassements/index.vue'
import { useAuthStore } from '../../stores/authStore'
import { useWorkContextStore } from '../../stores/workContextStore'
import type { SurclassementListRow } from '../../types/athletes'
import { bodyButton, track } from './modal-helpers'

const api = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), del: vi.fn(), delete: vi.fn(), getBlob: vi.fn() }))
mockNuxtImport('useApi', () => () => api)

const row = (licence: number, source: 'PCE' | 'KPI', statut: 'DEM' | 'VAL' | 'REF'): SurclassementListRow => ({
  licence, nom: `NOM${licence}`, prenom: 'Test', sexe: 'F', codeClub: '7500', club: 'Paris Kayak', categorieSaison: 'CAD',
  categorieId: 1, categorieSurclassement: 'U15 → U18', date: '2027-01-10', dateDecision: statut === 'DEM' ? null : '2027-02-01', source, statut,
})

const signIn = (profile: number) => useAuthStore().$patch({ user: { profile, capabilities: [] } as never, effectiveProfile: null })

const mountPage = async (profile: number) => {
  signIn(profile)
  useWorkContextStore().$patch({ season: '2027' })
  const wrapper = track(await mountSuspended(SurclassementsPage))
  await flushPromises()
  return wrapper
}

const button = (scope: { findAll: (selector: string) => { text: () => string, trigger: (event: string) => Promise<void> }[] }, text: string) =>
  scope.findAll('button').find(b => b.text() === text)!

const CATEGORIES = [
  { id: 1, libelle: 'U15 → U18', saisonDebut: '2027', active: true },
  { id: 2, libelle: 'U15 → SeniorD', saisonDebut: '2027', active: true },
]
const serve = (list: unknown, categories: unknown[] = CATEGORIES) =>
  api.get.mockImplementation((url: string) => Promise.resolve(url.endsWith('/categories') ? { categories } : list))

beforeEach(() => {
  vi.clearAllMocks()
  serve({ surclassements: [row(1, 'KPI', 'DEM'), row(2, 'PCE', 'VAL')], counts: { DEM: 1, VAL: 1, REF: 0 } })
  api.getBlob.mockResolvedValue(new Blob(['x']))
})

describe('surclassements page', () => {
  it('lists the season with its counts and offers no action to profile 3', async () => {
    const wrapper = await mountPage(3)

    expect(api.get).toHaveBeenCalledWith('/admin/surclassements', { saison: '2027' })
    expect(wrapper.text()).toContain('NOM1 Test')
    expect(wrapper.text()).toContain('2027-02-01')
    expect(wrapper.find('form').exists()).toBe(false)
    expect(wrapper.findAll('tbody button')).toHaveLength(0)
  })

  it('a counter filters the list by state', async () => {
    const wrapper = await mountPage(2)

    await wrapper.find('button[aria-pressed]').trigger('click')
    await flushPromises()

    expect(api.get.mock.calls.filter(([url]) => url === '/admin/surclassements').at(-1)![1]).toEqual({ saison: '2027', statut: 'DEM' })
  })

  it('profile 2 approves a pending request, without any action on the PCE row', async () => {
    const wrapper = await mountPage(2)
    const [kpi, pce] = wrapper.findAll('tbody tr')

    expect(pce!.findAll('button')).toHaveLength(0)
    await button(kpi!, kpi!.findAll('button')[0]!.text()).trigger('click')
    await flushPromises()

    expect(api.put).toHaveBeenCalledWith('/admin/athletes/1/surclassement', { saison: '2027', statut: 'VAL', confirmOverwriteRisk: false })
  })

  it('a deletion is confirmed first, and a PCE row sends the overwrite confirmation', async () => {
    const wrapper = await mountPage(1)
    const actions = wrapper.findAll('tbody tr')[1]!.findAll('button')

    await actions[actions.length - 1]!.trigger('click')
    expect(api.del).not.toHaveBeenCalled()
    await flushPromises()
    bodyButton(useNuxtApp().$i18n.t('athletes.surclassements.pce_alert_confirm'))!.click()
    await flushPromises()

    expect(api.del).toHaveBeenCalledWith('/admin/athletes/2/surclassement?saison=2027&confirmOverwriteRisk=1')
  })

  it('adds a surclassement for the chosen player in the working season', async () => {
    const wrapper = await mountPage(2)

    wrapper.findComponent(PlayerAutocomplete).vm.$emit('update:modelValue', { matric: 42, nom: 'Martin', prenom: 'Lea' })
    await flushPromises()
    expect(wrapper.find('form button[type="submit"]').attributes('disabled')).toBeDefined()
    await wrapper.find('form select[data-category]').setValue('2')
    await wrapper.find('input[type="date"]').setValue('2027-03-05')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(api.post).toHaveBeenCalledWith('/admin/athletes/42/surclassement', { saison: '2027', statut: 'DEM', date: '2027-03-05', categorieId: 2 })
  })

  it('changes the category of an editable request; a read-only row only shows it', async () => {
    const wrapper = await mountPage(2)
    const [kpi, pce] = wrapper.findAll('tbody tr')

    await kpi!.find('select[data-category]').setValue('2')
    await flushPromises()

    expect(api.put).toHaveBeenCalledWith('/admin/athletes/1/surclassement', { saison: '2027', statut: 'DEM', categorieId: 2, confirmOverwriteRisk: false })
    expect(pce!.find('select[data-category]').exists()).toBe(false)
    expect(pce!.text()).toContain('U15 → U18')
  })

  it('only profile 1 sees the administration of the categories', async () => {
    expect((await mountPage(2)).findComponent(CategoriesManager).exists()).toBe(false)
    expect((await mountPage(1)).findComponent(CategoriesManager).exists()).toBe(true)
  })

  it('exports the listed rows', async () => {
    const wrapper = await mountPage(3)

    await button(wrapper, 'PDF').trigger('click')
    await flushPromises()

    expect(api.getBlob.mock.calls[0]![0]).toMatch(/^\/admin\/surclassements\/export\/pdf\?saison=2027&locale=/)
  })

  it('says so when the season has no surclassement', async () => {
    serve({ surclassements: [], counts: { DEM: 0, VAL: 0, REF: 0 } })
    const wrapper = await mountPage(2)

    expect(wrapper.find('table').exists()).toBe(false)
  })
})

describe('athlete surclassements block', () => {
  const surclassement = (saison: string, source: 'PCE' | 'KPI', statut: 'DEM' | 'VAL' | 'REF') =>
    ({ saison, cat: 'CAD', categorieId: null, categorie: null, date: '2027-01-10', source, statut, dateDecision: null, modifiePar: null })

  const mountBlock = async (profile: number, surclassements = [surclassement('2027', 'KPI', 'DEM'), surclassement('2026', 'PCE', 'VAL')]) => {
    signIn(profile)
    const wrapper = track(await mountSuspended(AthleteSurclassements, { props: { matric: 7, surclassements, defaultSeason: '2027' } }))
    await flushPromises()
    return wrapper
  }

  it('is read-only for profile 3', async () => {
    const wrapper = await mountBlock(3)

    expect(wrapper.find('form').exists()).toBe(false)
    expect(wrapper.find('select').exists()).toBe(false)
    expect(wrapper.findAll('li')).toHaveLength(2)
  })

  it('says so when the athlete has none', async () => {
    const wrapper = await mountBlock(3, [])

    expect(wrapper.find('ul').exists()).toBe(false)
  })

  it('profile 2 creates, changes and deletes a KPI row', async () => {
    const wrapper = await mountBlock(2)

    await wrapper.find('form select[data-category]').setValue('1')
    await wrapper.find('form').trigger('submit')
    await wrapper.find('li select[data-category]').setValue('2')
    await wrapper.find('li select:not([data-category])').setValue('VAL')
    await wrapper.find('li button').trigger('click')
    await flushPromises()

    expect(api.post).toHaveBeenCalledWith('/admin/athletes/7/surclassement', { saison: '2027', statut: 'DEM', categorieId: 1 })
    expect(api.put).toHaveBeenCalledWith('/admin/athletes/7/surclassement', { saison: '2027', statut: 'DEM', categorieId: 2, confirmOverwriteRisk: false })
    expect(api.put).toHaveBeenCalledWith('/admin/athletes/7/surclassement', { saison: '2027', statut: 'VAL', confirmOverwriteRisk: false })
    expect(api.del).toHaveBeenCalledWith('/admin/athletes/7/surclassement?saison=2027')
    expect(wrapper.emitted('changed')).toBeTruthy()
  })

  it('profile 1 confirms the overwrite risk before touching a PCE row', async () => {
    const wrapper = await mountBlock(1, [surclassement('2026', 'PCE', 'VAL')])

    await wrapper.find('li select:not([data-category])').setValue('REF')
    expect(api.put).not.toHaveBeenCalled()
    await flushPromises()
    bodyButton(useNuxtApp().$i18n.t('athletes.surclassements.pce_alert_confirm'))!.click()
    await flushPromises()

    expect(api.put).toHaveBeenCalledWith('/admin/athletes/7/surclassement', { saison: '2026', statut: 'REF', confirmOverwriteRisk: true })
  })
})

describe('surclassement categories administration (profile 1)', () => {
  const mountManager = async () => {
    signIn(1)
    const wrapper = track(await mountSuspended(CategoriesManager, { props: { categories: CATEGORIES } }))
    await wrapper.find('button[aria-expanded]').trigger('click')
    return wrapper
  }

  it('adds, renames, disables and deletes a category', async () => {
    const wrapper = await mountManager()
    const first = wrapper.findAll('li')[0]!

    await first.find('input[type="text"]').setValue('U15 → U18 bis')
    await first.find('input[type="checkbox"]').setValue(false)
    await first.find('button[data-save]').trigger('click')
    await first.find('button[data-delete]').trigger('click')
    await wrapper.find('form input[type="text"]').setValue('U16 → U21')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(api.put).toHaveBeenCalledWith('/admin/surclassements/categories/1', { libelle: 'U15 → U18 bis', saisonDebut: '2027', active: false })
    expect(api.del).toHaveBeenCalledWith('/admin/surclassements/categories/1')
    expect(api.post).toHaveBeenCalledWith('/admin/surclassements/categories', expect.objectContaining({ libelle: 'U16 → U21' }))
    expect(wrapper.emitted('changed')).toBeTruthy()
  })
})
