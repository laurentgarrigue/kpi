import { joinURL, withQuery } from 'ufo'

// What the Médaille window shares (FEATURE_MEDAL_SHARING.md § 3, § 6.2, § 8, § 12). Self-contained: copied as is
// into app2/utils/ (app2 does not use the layer before phase 6), checked identical by app3's medal-share-links.spec.ts.

export interface ShareableMedal {
  medal: { code: string, name_fr: string, name_en: string }
  holder: { scope: 'player' | 'team' | 'referee', display_name: string | null, team: { name: string } }
  competition: { label: string }
}

export type CardFormat = 'square' | 'story'
/** Where the share starts, written in the QR code and the `mtm_keyword` of the shared address (§ 8). */
export type ShareOrigin = 'app2' | 'app3' | 'dernieres'
export type ShareNetwork = 'facebook' | 'x' | 'linkedin' | 'whatsapp' | 'email'
/** The `Partage` event actions and the `mtm_source` of the shared address (§ 8, § 12). */
export type ShareSource = 'natif' | ShareNetwork | 'copie' | 'telechargement'

/** What opens the Médaille window: an attribution (its token), its medal and where the share starts. */
export interface MedalShareRequest {
  token: string
  code: string
  origin: ShareOrigin
}

export interface MedalShareLink {
  id: ShareNetwork
  href: string
}

/** Value of the `Partage` event (§ 12): which card was shared. */
export const SHARE_FORMAT_VALUE: Readonly<Record<CardFormat, number>> = { square: 1, story: 2 }

const SHARE_NETWORKS: readonly ShareNetwork[] = ['facebook', 'x', 'linkedin', 'whatsapp', 'email']

/** « 🏅 {Nom FR} · {Nom EN} pour {porteur} en {compétition} ! #KPI … » (§ 6.2); English: the English name only. */
export function shareText(item: ShareableMedal, locale: string): string {
  const english = locale === 'en'
  const { name_fr: french, name_en: other } = item.medal
  const name = english ? other : (other && other !== french ? `${french} · ${other}` : french)
  const holder = item.holder.display_name ?? ''
  const team = item.holder.team.name
  if (english) {
    const who = { player: `${holder} (${team})`, team, referee: `referee ${holder}` }[item.holder.scope]
    return `🏅 ${name} for ${who} in ${item.competition.label}! #KPI #KPImedals #canoepolo`
  }
  const who = { player: `${holder} (${team})`, team, referee: `l'arbitre ${holder}` }[item.holder.scope]
  return `🏅 ${name} pour ${who} en ${item.competition.label} ! #KPI #médaillesKPI #kayakpolo`
}

/** The share page of app3, marked as shared through `source` (§ 8). */
export function sharePageUrl(siteUrl: string, token: string, locale: string, mark: { source: ShareSource, code: string, origin: ShareOrigin }): string {
  const path = locale === 'en' ? joinURL(siteUrl, 'en/medals/share', token) : joinURL(siteUrl, 'medals/share', token)
  return withQuery(path, {
    mtm_campaign: 'medailles',
    mtm_medium: 'partage',
    mtm_source: mark.source,
    mtm_content: mark.code,
    mtm_keyword: mark.origin,
  })
}

/** Plain links to the networks, no third-party script (§ 3, SHARE-03), each with its own marked address. */
export function medalShareLinks(item: ShareableMedal, siteUrl: string, locale: string, share: { token: string, origin: ShareOrigin }): MedalShareLink[] {
  const text = shareText(item, locale)
  const page = (source: ShareNetwork) => sharePageUrl(siteUrl, share.token, locale, { source, code: item.medal.code, origin: share.origin })
  const href: Record<ShareNetwork, () => string> = {
    facebook: () => withQuery('https://www.facebook.com/sharer/sharer.php', { u: page('facebook') }),
    x: () => withQuery('https://x.com/intent/post', { url: page('x'), text }),
    linkedin: () => withQuery('https://www.linkedin.com/sharing/share-offsite/', { url: page('linkedin') }),
    whatsapp: () => withQuery('https://wa.me/', { text: `${text} ${page('whatsapp')}` }),
    email: () => `mailto:?subject=${encodeURIComponent(text)}&body=${encodeURIComponent(`${text}\n\n${page('email')}`)}`,
  }
  return SHARE_NETWORKS.map(id => ({ id, href: href[id]() }))
}

/** Image card of an attribution, rendered by api2 (§ 4, § 11.2); `origin` is written in its QR code (§ 8). */
export function cardUrl(api2BaseUrl: string, token: string, format: CardFormat | 'og', lang: string, origin: ShareOrigin): string {
  return withQuery(joinURL(api2BaseUrl, 'medals/cards', token, `${format}.jpg`), { lang, from: origin })
}

/** Name of the downloaded card: `kpi-medaille-{code}-{token}-{format}.jpg`. */
export function cardFileName(code: string, token: string, format: CardFormat): string {
  return `kpi-medaille-${code}-${token}-${format}.jpg`
}
