// Component test (project `nuxt`): the « KPI » menu of the admin header (components/admin/Header.vue).
// Since the switch-over of www (SITE_REDIRECTS.md, phase 5), it holds two entries only: the public website and
// the live results app (app2); « KPI Public » and « KPI Admin 1 (legacy) » are gone.
import { describe, expect, it } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { useRuntimeConfig } from '#imports'
import AdminHeader from '../../components/admin/Header.vue'
import { t } from './helpers'

const kpiUrls = () => {
  const { publicSiteUrl, app2BaseUrl } = useRuntimeConfig().public
  return { publicSiteUrl: publicSiteUrl as string, app2BaseUrl: app2BaseUrl as string }
}

const kpiLinks = (links: { attributes: (name: string) => string | undefined, text: () => string }[]) =>
  links
    .filter(link => Object.values(kpiUrls()).includes(link.attributes('href') ?? ''))
    .map(link => ({ href: link.attributes('href'), target: link.attributes('target'), text: link.text() }))

// UTooltip needs the provider of <UApp>, absent from a lone component mount: render its slot only.
const global = { stubs: { UTooltip: { template: '<slot />' } } }

const expectedLinks = () => [
  { href: kpiUrls().publicSiteUrl, target: '_blank', text: t('menu.public_site') },
  { href: kpiUrls().app2BaseUrl, target: '_blank', text: t('menu.live_app') },
]

describe('AdminHeader — KPI menu', () => {
  it('opens on the desktop with the public website and the live results app, in a new tab', async () => {
    const wrapper = await mountSuspended(AdminHeader, { props: { user: null, mobileMenuOpen: false }, global })
    const toggle = wrapper.findAll('button').find(button => button.text().trim() === 'KPI')
    expect(toggle).toBeDefined()
    await toggle!.trigger('click')

    expect(kpiLinks(wrapper.findAll('a'))).toEqual(expectedLinks())
    expect(wrapper.text()).not.toContain('KPI Public')
    expect(wrapper.text()).not.toContain('legacy')
  })

  it('lists the same two entries in the mobile menu', async () => {
    const wrapper = await mountSuspended(AdminHeader, { props: { user: null, mobileMenuOpen: true }, global })

    expect(kpiLinks(wrapper.findAll('a'))).toEqual(expectedLinks())
    expect(wrapper.findAll('a').some(link => link.attributes('href')?.endsWith('/admin'))).toBe(false)
  })
})
