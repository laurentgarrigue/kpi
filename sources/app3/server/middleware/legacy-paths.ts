import { joinURL } from 'ufo'

interface Seasons {
  active: string | null
}

/** Active season of api2 (same source as `/competitions`, Q-R1), or `null` when api2 does not answer (RDR-05). */
async function activeSeason(api2Url: string): Promise<string | null> {
  const seasons = await $fetch<Seasons>(joinURL(api2Url, 'seasons')).catch(() => null)
  return typeof seasons?.active === 'string' && /^\d{4}$/.test(seasons.active) ? seasons.active : null
}

/**
 * Old URLs of the legacy site and structural URLs of WordPress (SITE_REDIRECTS.md): 301 to the page of app3, or 410.
 * Runs before any page rendering; paths that are not old URLs go on untouched (RDR-08).
 */
export default defineEventHandler(async (event) => {
  if (event.method !== 'GET' && event.method !== 'HEAD') {
    return
  }
  const url = getRequestURL(event)
  const config = useRuntimeConfig(event)
  const resolution = resolveLegacyPath({
    pathname: url.pathname,
    query: getQuery(event),
    search: url.search,
    iframe: getHeader(event, 'sec-fetch-dest') === 'iframe',
    app2BaseUrl: config.public.app2BaseUrl,
  })
  if (!resolution) {
    return
  }
  if (resolution.kind === 'gone') {
    throw createError({ statusCode: 410, statusMessage: 'Gone' })
  }
  const location = resolution.kind === 'redirect'
    ? resolution.location
    : resolution.location(await activeSeason(config.api2InternalUrl || config.public.api2BaseUrl))
  return sendRedirect(event, location, 301)
})
