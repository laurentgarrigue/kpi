import { joinURL } from 'ufo'

/** Crawling rules while the site is in beta, then once live (SITE_PLATFORM.md § 4.2). */

const BETA_ROBOTS_DIRECTIVE = 'noindex, nofollow'

/** Content of /robots.txt. */
export function robotsTxt({ beta, siteUrl }: { beta: boolean, siteUrl: string }): string {
  if (beta) {
    return 'User-agent: *\nDisallow: /\n'
  }
  return `User-agent: *\nAllow: /\n\nSitemap: ${joinURL(siteUrl, 'sitemap.xml')}\n`
}

/** Value of the X-Robots-Tag header and robots meta tag, or `null` when indexing is allowed. */
export function robotsDirective(beta: boolean): string | null {
  return beta ? BETA_ROBOTS_DIRECTIVE : null
}

/** Pages made for shared links, which name people (FEATURE_MEDAL_SHARING.md § 7, Q-S2): never indexed, links followed. */
const SHARED_PAGE_ROBOTS_DIRECTIVE = 'noindex, follow'

/** Robots meta tag of a page never indexed: the beta rule while it applies, which also stops the links (SHARE-10). */
export function sharedPageRobotsDirective(beta: boolean): string {
  return robotsDirective(beta) ?? SHARED_PAGE_ROBOTS_DIRECTIVE
}
