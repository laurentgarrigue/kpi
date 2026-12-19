// FEATURE_EVENT_PICTOGRAM.md § 2.4 — the event pictogram in the administration (EVI-09 to EVI-11, EVI-13).
import { afterEach, describe, expect, it, vi } from 'vitest'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import AdminHeader from '../../components/admin/Header.vue'
import ContextBadge from '../../components/admin/ContextBadge.vue'
import WorkContextSummary from '../../components/admin/WorkContextSummary.vue'
import EventsPage from '../../pages/events/index.vue'
import EventGamedaysPage from '../../pages/events/[id]/gamedays.vue'
import { useAuthStore } from '../../stores/authStore'
import { useWorkContextStore } from '../../stores/workContextStore'
import type { Event } from '../../types'
import { t } from './helpers'

const EVENT_ICON_CLASS = 'i-kpi:event'
const event = (id: number, libelle: string): Event => ({ id, libelle, lieu: 'Vaires', dateDebut: '2026-06-12', dateFin: '2026-06-14', publication: true, app: true, nbGamedays: 4 })

const api = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), del: vi.fn(), delete: vi.fn() }))
mockNuxtImport('useApi', () => () => api)

// UTooltip needs the provider of <UApp>, absent from a lone component mount: render its slot only.
const global = { stubs: { UTooltip: { template: '<slot />' } } }

const signIn = (profile: number) => useAuthStore().$patch({ user: { profile, capabilities: [] } as never, effectiveProfile: null })

const workOn = (selection: Record<string, unknown>) => useWorkContextStore().$patch({
  season: '2026',
  competitionCodes: ['N1H', 'N1D'],
  events: [{ id: 236, libelle: 'Finales des Championnats de France', dateDebut: '2026-06-12' }] as never,
  ...selection,
})

afterEach(() => {
  useAuthStore().$reset()
  useWorkContextStore().$reset()
})

describe('event pictogram in app4 (FEATURE_EVENT_PICTOGRAM.md)', () => {
  it('EVI-09: the « Events » entry of the administration menu uses the event pictogram, no longer calendar-days', async () => {
    signIn(1)
    const wrapper = await mountSuspended(AdminHeader, { props: { user: null, mobileMenuOpen: true }, global })
    await wrapper.findAll('button').find(button => button.text().includes(t('menu.administration')))!.trigger('click')
    const entry = wrapper.find('a[href="/admin2/events"], a[href="/events"]')
    expect(entry.find(`.${CSS.escape(EVENT_ICON_CLASS)}`).exists()).toBe(true)
    expect(entry.find('[class*="calendar-days"]').exists()).toBe(false)
  })

  it('EVI-10: an event work context shows the pictogram before the event name; a group context does not', async () => {
    workOn({ selectionType: 'event', eventId: 236 })
    for (const component of [WorkContextSummary, ContextBadge]) {
      const wrapper = await mountSuspended(component)
      const icon = wrapper.find('[data-event-icon]')
      expect(icon.exists()).toBe(true)
      expect(icon.attributes('aria-hidden')).toBe('true')
      expect(wrapper.text()).toContain('Finales des Championnats de France')
    }

    workOn({ selectionType: 'group', groupCode: 'N1' })
    for (const component of [WorkContextSummary, ContextBadge]) {
      expect((await mountSuspended(component)).find('[data-event-icon]').exists()).toBe(false)
    }
  })

  it('EVI-11: each event of the events list is labelled with the pictogram', async () => {
    signIn(1)
    api.get.mockResolvedValue({ items: [event(1, 'Open de Paris'), event(2, 'Finales')], total: 2, totalPages: 1 })
    const wrapper = await mountSuspended(EventsPage, { global })
    await vi.waitFor(() => expect(wrapper.text()).toContain('Open de Paris'))
    const rows = wrapper.findAll('tbody tr').filter(row => row.text().includes('Open de Paris') || row.text().includes('Finales'))
    expect(rows).toHaveLength(2)
    rows.forEach(row => expect(row.find('[data-event-icon]').exists()).toBe(true))
  })

  it('EVI-11: the title of the gamedays association page carries the pictogram', async () => {
    signIn(1)
    api.get.mockImplementation(async (path: string) => (path.startsWith('/admin/events/') ? event(7, 'Finales') : { items: [], total: 0, totalPages: 0 }))
    const wrapper = await mountSuspended(EventGamedaysPage, { route: '/events/7/gamedays', global })
    await vi.waitFor(() => expect(wrapper.find('h1').text()).toContain('Finales'))
    expect(wrapper.find('h1 [data-event-icon]').exists()).toBe(true)
  })
})
