import { joinURL } from 'ufo'

// Sitemap: application pages + published articles and pages from api2 (PAGE_CONTENT.md § 5, CNT-07). Without api2,
// the application pages are still listed.
// « Dernières médailles » is listed once a medal is published on app3 (FEATURE_MEDAL_SHARING.md § 13): an empty page
// is not offered to the search engines. The share pages are never listed (noindex, § 7).
export default defineEventHandler(async (event) => {
  const config = useRuntimeConfig(event)
  const api2 = config.api2InternalUrl || config.public.api2BaseUrl
  const [content, medals] = await Promise.all([
    $fetch<SitemapEntry[]>(joinURL(api2, 'sitemap/content.xml')).catch(() => []),
    $fetch<{ items: unknown[] }>(joinURL(api2, 'medals/catalog'), { query: { surface: 'app3' } }).catch(() => ({ items: [] })),
  ])
  setHeader(event, 'Content-Type', 'application/xml; charset=utf-8')
  setHeader(event, 'Cache-Control', 'public, max-age=3600')
  return sitemapXml(config.public.i18n.baseUrl, medals.items.length > 0 ? [LATEST_MEDALS_ENTRY, ...content] : content)
})
