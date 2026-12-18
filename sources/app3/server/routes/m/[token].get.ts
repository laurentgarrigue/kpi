import { joinURL } from 'ufo'

/** The part of `GET /medals/shares/{token}` the redirection needs. */
interface SharedMedalCode {
  available: boolean
  medal?: { code: string }
}

/**
 * Short address of a medal card, written on it and encoded in its QR code (FEATURE_MEDAL_SHARING.md § 8, SHARE-09):
 * a 301 to the share page, marked for the Matomo campaign. An unknown token is a 404, as on the share page.
 */
export default defineEventHandler(async (event) => {
  const token = getRouterParam(event, 'token') ?? ''
  if (!SHARE_TOKEN.test(token)) {
    throw createError({ statusCode: 404 })
  }
  const config = useRuntimeConfig(event)
  // api2 unavailable: the visitor still reaches the share page, the campaign without the medal code.
  const unknownMedal: SharedMedalCode = { available: false }
  const share = await $fetch<SharedMedalCode>(joinURL(config.api2InternalUrl || config.public.api2BaseUrl, 'medals/shares', token))
    .catch((error: { statusCode?: number }) => (error.statusCode === 404 ? null : unknownMedal))
  if (share === null) {
    throw createError({ statusCode: 404 })
  }
  return sendRedirect(event, shortLinkLocation(token, getQuery(event), share.medal?.code ?? null), 301)
})
