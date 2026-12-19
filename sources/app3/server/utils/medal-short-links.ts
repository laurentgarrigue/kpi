/**
 * Short address of a medal card, `/m/{token}` (FEATURE_MEDAL_SHARING.md § 8, SHARE-09): a 301 to the share page,
 * marked for the Matomo campaign `medailles`. Pure function: the route only asks api2 for the medal code.
 */

/** Places a share can start from, written in the QR code by api2 (`?q=`): the only values kept as `mtm_keyword`. */
const ORIGINS = new Set(['app2', 'app3', 'dernieres'])
export const SHARE_TOKEN = /^[0-9A-Za-z]{8}$/
const CAMPAIGN = 'medailles'

export function shortLinkLocation(token: string, query: Record<string, unknown>, code: string | null): string {
  const scanned = 'q' in query
  const origin = typeof query.q === 'string' && ORIGINS.has(query.q) ? query.q : null
  const campaign = new URLSearchParams({
    mtm_campaign: CAMPAIGN,
    mtm_medium: scanned ? 'qr' : 'carte',
    mtm_source: scanned ? 'carte' : 'adresse',
  })
  if (code) {
    campaign.set('mtm_content', code)
  }
  if (origin) {
    campaign.set('mtm_keyword', origin)
  }
  const prefix = query.lang === 'en' ? '/en' : ''
  return `${prefix}/medals/share/${token}?${campaign.toString()}`
}
