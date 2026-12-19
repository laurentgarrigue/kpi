// Component tests (project `nuxt`): moteur du tutoriel guidé (TUTORIEL_ADMIN2.md).
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { flushPromises } from '@vue/test-utils'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { useGuidedTour } from '../../composables/useGuidedTour'
import { track } from './modal-helpers'

const driverObj = { drive: vi.fn(), moveNext: vi.fn() }
const driver = vi.fn()
vi.mock('driver.js', () => ({ driver: (config: unknown) => driver(config) }))
vi.mock('driver.js/dist/driver.css', () => ({}))

const authStore = { isAuthenticated: true, profile: 2 }
mockNuxtImport('useAuthStore', () => () => authStore)

const mountTour = async (tourId: string, route = '/designations') => {
  let api!: ReturnType<typeof useGuidedTour>
  track(await mountSuspended(defineComponent({ setup() { api = useGuidedTour(tourId); return () => h('div') } }), { route }))
  return api
}

/** Simule la fin du tour par l'utilisateur (driver.js appelle onDestroyed). */
const finish = () => (driver.mock.calls.at(-1)![0] as { onDestroyed: () => void }).onDestroyed()

beforeEach(() => {
  vi.resetAllMocks()
  driver.mockReturnValue(driverObj)
  localStorage.clear()
  authStore.isAuthenticated = true
  authStore.profile = 2
})

describe('useGuidedTour', () => {
  it('never runs on the mandate choice page', async () => {
    const tour = await mountTour('designations', '/select-mandate')
    expect(tour.isAllowed.value).toBe(false)
    await tour.maybeAutoStart()
    expect(driver).not.toHaveBeenCalled()
  })

  it('starts on the first visit, then remembers it was seen', async () => {
    const tour = await mountTour('designations')
    expect(tour.isFirstVisit.value).toBe(true)
    await tour.maybeAutoStart()
    await flushPromises()
    expect(driverObj.drive).toHaveBeenCalledTimes(1)
    finish()
    expect(localStorage.getItem('kpi_admin_tour_designations_version')).toBe('1')
  })

  it('can be launched again after a failed start', async () => {
    driver.mockImplementationOnce(() => { throw new Error('driver.js failed') })
    const tour = await mountTour('designations')
    await tour.startTour()
    await flushPromises()
    expect(driverObj.drive).not.toHaveBeenCalled()
    await tour.startTour()
    await flushPromises()
    expect(driverObj.drive).toHaveBeenCalledTimes(1)
    finish()
  })
})
