// PAGE_ENTENTES.md § 4: page of the ententes between clubs, and the club column of the presence sheet.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import ClubAutocomplete from '../../components/admin/ClubAutocomplete.vue'
import PresenceComplianceCell from '../../components/admin/PresenceComplianceCell.vue'
import TeamAutocomplete from '../../components/admin/TeamAutocomplete.vue'
import EntentesPage from '../../pages/ententes/index.vue'
import { useAuthStore } from '../../stores/authStore'
import { useWorkContextStore } from '../../stores/workContextStore'
import type { EntentesResponse } from '../../types/ententes'
import type { Player } from '../../types/presence'
import { bodyButton, track } from './modal-helpers'

const api = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), del: vi.fn(), delete: vi.fn(), getBlob: vi.fn() }))
mockNuxtImport('useApi', () => () => api)

const ALPHA = { code: 'C001', label: 'Club Alpha' }
const BRAVO = { code: 'C002', label: 'Club Bravo' }
const RESPONSE: EntentesResponse = {
  season: '2027',
  ententes: [{ teamNumber: 101, label: 'Alpha I', club: 'C001', clubs: [ALPHA, BRAVO] }],
  toCheck: [{ teamNumber: 102, label: 'Charlie I', club: 'C003', entries: [{ id: 9, competition: 'N1H' }], clubs: [{ ...BRAVO, players: [{ matric: 5, name: 'MARTIN Lou' }] }] }],
  renewable: [{ teamNumber: 103, label: 'Delta I', club: 'C001', clubs: [ALPHA, BRAVO] }],
}

const mountPage = async (profile: number) => {
  useAuthStore().$patch({ user: { profile, capabilities: [] } as never, effectiveProfile: null })
  useWorkContextStore().$patch({ season: '2027', initialized: true })
  const wrapper = track(await mountSuspended(EntentesPage))
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  vi.clearAllMocks()
  api.get.mockResolvedValue(RESPONSE)
})

describe('ententes page', () => {
  it('lists the ententes of the working season and links the teams to check to their presence sheet', async () => {
    const wrapper = await mountPage(2)

    expect(api.get).toHaveBeenCalledWith('/admin/ententes', { season: '2027' })
    expect(wrapper.find('[data-declared]').text()).toContain('Club Bravo')
    expect(wrapper.find('[data-to-check]').text()).toContain('MARTIN Lou')
    expect(wrapper.find('[data-to-check] a').attributes('href')).toContain('/presence/team/9')
  })

  it('reads the working season itself when the page is opened directly', async () => {
    useAuthStore().$patch({ user: { profile: 2, capabilities: [] } as never, effectiveProfile: null })
    const workContext = useWorkContextStore()
    workContext.$patch({ season: '', initialized: false })
    const initContext = vi.spyOn(workContext, 'initContext').mockImplementation(async () => workContext.$patch({ season: '2027', initialized: true }))

    track(await mountSuspended(EntentesPage))
    await flushPromises()

    expect(initContext).toHaveBeenCalled()
    expect(api.get).toHaveBeenCalledWith('/admin/ententes', { season: '2027' })
    initContext.mockRestore()
  })

  it('does not load anything for profile 3', async () => {
    await mountPage(3)

    expect(api.get).not.toHaveBeenCalled()
  })

  it('declares the partner club chosen in the form', async () => {
    const wrapper = await mountPage(2)

    wrapper.findComponent(TeamAutocomplete).vm.$emit('update:modelValue', 104)
    wrapper.findComponent(ClubAutocomplete).vm.$emit('update:modelValue', 'C002')
    await flushPromises()
    await wrapper.find('[data-declared] form').trigger('submit')
    await flushPromises()

    expect(api.post).toHaveBeenCalledWith('/admin/ententes', { season: '2027', teamNumber: 104, club: 'C002' })
  })

  it('declares in one click the club of a team to check', async () => {
    const wrapper = await mountPage(2)

    await wrapper.find('[data-to-check] button').trigger('click')
    await flushPromises()

    expect(api.post).toHaveBeenCalledWith('/admin/ententes', { season: '2027', teamNumber: 102, club: 'C002' })
    expect(api.get).toHaveBeenCalledTimes(2)
  })

  it('removes a partner club after a confirmation, never the club of the team', async () => {
    const wrapper = await mountPage(1)
    const buttons = wrapper.findAll('[data-declared] li button')
    expect(buttons).toHaveLength(1)

    await buttons[0]!.trigger('click')
    await flushPromises()
    expect(api.del).not.toHaveBeenCalled()
    bodyButton(useNuxtApp().$i18n.t('common.delete'))!.click()
    await flushPromises()

    expect(api.del).toHaveBeenCalledWith('/admin/ententes/2027/101/C002')
  })

  it('renews only the ticked ententes', async () => {
    const wrapper = await mountPage(2)
    const submit = wrapper.find('[data-renewable] button[type="submit"]')
    expect(submit.attributes('disabled')).toBeDefined()

    await wrapper.find('[data-renewable] input').setValue(true)
    await wrapper.find('[data-renewable] form').trigger('submit')
    await flushPromises()

    expect(api.post).toHaveBeenCalledWith('/admin/ententes/renew', { season: '2027', teams: [103] })
  })
})

describe('club of a presence-sheet player', () => {
  const html = async (capitaine: string, eligibilityErrors: string[]) =>
    (await mountSuspended(PresenceComplianceCell, {
      props: { player: { matric: 1, numeroClub: 'C002', capitaine, eligibilityErrors } as unknown as Player, field: 'club', season: '2027', enforcement: 'block' },
    })).html()

  it('is red for a player of another club, neutral for a coach, plain when compliant', async () => {
    expect(await html('-', ['Autre_club'])).toContain('bg-danger-600')
    const coach = await html('E', ['Autre_club'])
    expect(coach).toContain('issue-pill')
    expect(coach).not.toContain('bg-danger-600')
    expect(await html('-', [])).not.toContain('issue-pill')
  })
})
