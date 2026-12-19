// COMMON_ADMIN_SPECS.md § 3.9 — AdminToggleButton (TGL-01) and the « App » toggle of the events list (TGL-02).
import { describe, expect, it, vi } from 'vitest'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import ToggleButton from '../../components/admin/ToggleButton.vue'
import EventsPage from '../../pages/events/index.vue'
import { useAuthStore } from '../../stores/authStore'
import type { Event } from '../../types'

const api = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), del: vi.fn(), delete: vi.fn() }))
mockNuxtImport('useApi', () => () => api)

const global = { stubs: { UTooltip: { template: '<slot />' } } }
const MUTED = ['text-header-400', 'opacity-60']
const event = (id: number, libelle: string, app: boolean): Event => ({ id, libelle, lieu: 'Vaires', dateDebut: '2026-06-12', dateFin: '2026-06-14', publication: true, app, nbGamedays: 4 })

describe('AdminToggleButton (COMMON_ADMIN_SPECS.md § 3.9)', () => {
  it('TGL-01: a muted toggle is dimmed when off and takes the active colour, undimmed, when on', async () => {
    const off = await mountSuspended(ToggleButton, { props: { active: false, activeColor: 'success', inactiveTone: 'muted' } })
    MUTED.forEach(name => expect(off.find('button').classes()).toContain(name))
    expect(off.find('button').classes()).not.toContain('text-success-700')

    const on = await mountSuspended(ToggleButton, { props: { active: true, activeColor: 'success', inactiveTone: 'muted' } })
    expect(on.find('button').classes()).toContain('text-success-700')
    MUTED.forEach(name => expect(on.find('button').classes()).not.toContain(name))
  })

  it('TGL-01: the default tone of an inactive toggle is unchanged', async () => {
    const off = await mountSuspended(ToggleButton, { props: { active: false } })
    expect(off.find('button').classes()).toContain('text-header-600')
    expect(off.find('button').classes()).not.toContain('opacity-60')
  })

  it('TGL-02: in the events list, an enabled app is a solid green phone, a disabled one a dimmed outline', async () => {
    useAuthStore().$patch({ user: { profile: 1, capabilities: [] } as never, effectiveProfile: null })
    api.get.mockResolvedValue({ items: [event(1, 'Open de Paris', true), event(2, 'Finales', false)], total: 2, totalPages: 1 })
    const wrapper = await mountSuspended(EventsPage, { global })
    await vi.waitFor(() => expect(wrapper.text()).toContain('Open de Paris'))
    const appToggle = (libelle: string) => wrapper.findAll('tbody tr').find(row => row.text().includes(libelle))!
      .findAll('button').find(button => button.find('[class*="device-phone-mobile"]').exists())!

    const enabled = appToggle('Open de Paris')
    expect(enabled.classes()).toContain('text-success-700')
    expect(enabled.find('[class*="device-phone-mobile-solid"]').exists()).toBe(true)

    const disabled = appToggle('Finales')
    MUTED.forEach(name => expect(disabled.classes()).toContain(name))
    expect(disabled.find('[class*="device-phone-mobile-solid"]').exists()).toBe(false)
    useAuthStore().$reset()
  })
})
