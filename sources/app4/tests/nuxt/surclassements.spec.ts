// PAGE_SURCLASSEMENTS.md § 4 and FEATURE_SURCLASSEMENTS_CNA.md § 4: the list page and the athlete block.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import AthleteSurclassements from '../../components/admin/AthleteSurclassements.vue'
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
  categorieSurclassement: 'CAD', date: '2027-01-10', dateDecision: statut === 'DEM' ? null : '2027-02-01', source, statut,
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

beforeEach(() => {
  vi.clearAllMocks()
  api.get.mockResolvedValue({ surclassements: [row(1, 'KPI', 'DEM'), row(2, 'PCE', 'VAL')], counts: { DEM: 1, VAL: 1, REF: 0 } })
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

    expect(api.get).toHaveBeenLastCalledWith('/admin/surclassements', { saison: '2027', statut: 'DEM' })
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
    const label = actions[actions.length - 1]!.text()

    await actions[actions.length - 1]!.trigger('click')
    expect(api.del).not.toHaveBeenCalled()
    await flushPromises()
    const confirm = [...document.body.querySelectorAll('button')].filter(b => b.textContent?.trim() === label).at(-1)!
    confirm.click()
    await flushPromises()

    expect(api.del).toHaveBeenCalledWith('/admin/athletes/2/surclassement?saison=2027&confirmOverwriteRisk=1')
  })

  it('adds a surclassement for the chosen player in the working season', async () => {
    const wrapper = await mountPage(2)

    wrapper.findComponent(PlayerAutocomplete).vm.$emit('update:modelValue', { matric: 42, nom: 'Martin', prenom: 'Lea' })
    await wrapper.find('input[type="date"]').setValue('2027-03-05')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(api.post).toHaveBeenCalledWith('/admin/athletes/42/surclassement', { saison: '2027', statut: 'DEM', date: '2027-03-05' })
  })

  it('exports the listed rows', async () => {
    const wrapper = await mountPage(3)

    await button(wrapper, 'PDF').trigger('click')
    await flushPromises()

    expect(api.getBlob.mock.calls[0]![0]).toMatch(/^\/admin\/surclassements\/export\/pdf\?saison=2027&locale=/)
  })

  it('says so when the season has no surclassement', async () => {
    api.get.mockResolvedValue({ surclassements: [], counts: { DEM: 0, VAL: 0, REF: 0 } })
    const wrapper = await mountPage(2)

    expect(wrapper.find('table').exists()).toBe(false)
  })
})

describe('athlete surclassements block', () => {
  const surclassement = (saison: string, source: 'PCE' | 'KPI', statut: 'DEM' | 'VAL' | 'REF') =>
    ({ saison, cat: 'CAD', date: '2027-01-10', source, statut, dateDecision: null, modifiePar: null })

  const mountBlock = async (profile: number, surclassements = [surclassement('2027', 'KPI', 'DEM'), surclassement('2026', 'PCE', 'VAL')]) => {
    signIn(profile)
    return track(await mountSuspended(AthleteSurclassements, { props: { matric: 7, surclassements, defaultSeason: '2027' } }))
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

    await wrapper.find('form').trigger('submit')
    await wrapper.find('li select').setValue('VAL')
    await wrapper.find('li button').trigger('click')
    await flushPromises()

    expect(api.post).toHaveBeenCalledWith('/admin/athletes/7/surclassement', { saison: '2027', statut: 'DEM' })
    expect(api.put).toHaveBeenCalledWith('/admin/athletes/7/surclassement', { saison: '2027', statut: 'VAL', confirmOverwriteRisk: false })
    expect(api.del).toHaveBeenCalledWith('/admin/athletes/7/surclassement?saison=2027')
    expect(wrapper.emitted('changed')).toBeTruthy()
  })

  it('profile 1 confirms the overwrite risk before touching a PCE row', async () => {
    const wrapper = await mountBlock(1, [surclassement('2026', 'PCE', 'VAL')])

    await wrapper.find('li select').setValue('REF')
    expect(api.put).not.toHaveBeenCalled()
    await flushPromises()
    bodyButton(useNuxtApp().$i18n.t('athletes.surclassements.pce_alert_confirm'))!.click()
    await flushPromises()

    expect(api.put).toHaveBeenCalledWith('/admin/athletes/7/surclassement', { saison: '2026', statut: 'REF', confirmOverwriteRisk: true })
  })
})
