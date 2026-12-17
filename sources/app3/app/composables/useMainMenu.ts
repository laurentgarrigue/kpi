import { withQuery } from 'ufo'
import { MAIN_MENU, MEDAL_LINK_IDS, withoutLink, currentMenuLink, isMenuGroup, resolveMenu, stripLocalePrefix, withEditorialMenu, type EditorialMenuEntry, type ResolvedLink } from '~/utils/navigation'
import { cmsLanguageQuery } from '~/utils/news'
import { PREFIXED_LOCALES } from '~~/shared/locales'

/**
 * Main menu resolved for the current language, configuration and route (SITE_NAVIGATION.md), with the editorial
 * entries of api2 `GET /menu` (PAGE_CONTENT.md § 3): rendered by the server, cached with the page; an api2 error
 * only hides the editorial entry (CNT-04).
 */
export async function useMainMenu() {
  const { locale } = useI18n()
  const localePath = useLocalePath()
  const route = useRoute()
  const api2 = useApi2()
  const { legacyBaseUrl, app2BaseUrl } = useRuntimeConfig().public

  // Both requests start before the first `await`: the Nuxt context is lost after it in a plain composable (SSR 500).
  const editorialRequest = useAsyncData(
    () => `editorial-menu:${locale.value}`,
    () => api2<EditorialMenuEntry[]>(withQuery('/menu', cmsLanguageQuery(locale.value))).catch(() => []),
  )

  // Nothing published on app2 nor app3 (surface `public` = app2 OR app3): the explanation page and the latest medals
  // are pointless (MED-MENU, LATEST-06).
  const medalsRequest = useAsyncData(
    'medals-published',
    () => api2<{ items: unknown[] }>('/medals/catalog').then(catalog => catalog.items.length > 0).catch(() => false),
  )
  const [{ data: editorial }, { data: hasMedals }] = await Promise.all([editorialRequest, medalsRequest])
  const menu = computed(() => hasMedals.value ? [...MAIN_MENU] : MEDAL_LINK_IDS.reduce((items, id) => withoutLink(items, id), [...MAIN_MENU]))

  const items = computed(() => withEditorialMenu(
    resolveMenu(menu.value, {
      locale: locale.value,
      legacyBaseUrl,
      app2BaseUrl,
      localePath: path => localePath(path),
    }),
    editorial.value ?? [],
    path => localePath(path),
  ))

  const currentPath = computed(() => stripLocalePrefix(route.path, PREFIXED_LOCALES))

  const internalLinks = computed(() => items.value
    .flatMap(item => (isMenuGroup(item) ? item.children : [item]))
    .flatMap(link => [link, ...(link.subLinks ?? [])])
    .flatMap(link => (link.kind === 'internal' ? [link.to] : [])))
  const current = computed(() => currentMenuLink(internalLinks.value, currentPath.value))

  const isActive = (link: ResolvedLink): boolean => link.kind === 'internal' && link.to === current.value

  return { items, isActive }
}
