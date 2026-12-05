/**
 * Old URLs of the legacy site (`kp*.php`…) and structural URLs of WordPress on `www` (SITE_REDIRECTS.md § 4 to § 7).
 * Pure functions: the middleware `legacy-paths.ts` only adds the active season of api2 when a target needs it.
 * WordPress permalinks (`/?p=`, `/{année}/{mois}/{slug}/`) are NOT handled here: table `kp_cms_redirect` (§ 6.1).
 */

export interface LegacyRequest {
  pathname: string
  query: Record<string, unknown>
  /** Raw query string (`?…` or empty), kept as is for the `frame_*.php` twins. */
  search: string
  /** `Sec-Fetch-Dest: iframe` was sent (§ 5.3). */
  iframe: boolean
  /** Absolute base URL of app2, target of `/app/` (Q-R9). */
  app2BaseUrl: string
}

export type LegacyResolution =
  | { kind: 'redirect', location: string }
  | { kind: 'gone' }
  /** The target needs the active season: `null` when api2 does not answer (fallback of rule 2). */
  | { kind: 'season', location: (activeSeason: string | null) => string }

type Query = Record<string, string>

const SEASON = /^\d{4}$/
const CODE = /^[A-Za-z0-9_-]{1,20}$/
const INTEGER = /^\d{1,10}$/
const DAY = /^\d{4}-\d{2}-\d{2}$/
const ALL = '*'
/** Campaign parameters of Matomo and of other tools: kept, so that the visit is attributed on the new page. */
const CAMPAIGN_PARAMETER = /^(mtm|utm|pk|matomo|piwik)_[a-z_]{1,20}$/
const CAMPAIGN_VALUE_MAX_LENGTH = 200

/** Legacy tools replaced by app4 (scoring, TV panel, overlays): nothing to keep (§ 5.2, Q-R8). */
const GONE_PAGES = new Set(['/kptv.php', '/kptvscenario.php', '/scenario.php', '/kpadmin.php', '/tv.php', '/feuillemarque.php', '/gamereport.php'])
const GONE_PREFIX = '/live/'

/** Legacy result pages that have a `frame_*.php` twin, for third-party iframes (§ 5.3). */
const FRAMES: Record<string, string> = {
  'kpmatchs': 'frame_matchs',
  'kpterrains': 'frame_terrains',
  'kpdetails': 'frame_details',
  'kpclassement': 'frame_classement',
  'kpchart': 'frame_chart',
  'kpphases': 'frame_phases',
  'kpstats': 'frame_stats',
  'kpequipes': 'frame_equipes',
}

const HOME_PATHS = new Set(['/index.php', '/fr', '/fr/', '/fr/index.php'])
const ENGLISH_HOME_PATHS = new Set(['/en/', '/en/index.php'])
const SITEMAPS = new Set(['/sitemap_index.xml', '/post-sitemap.xml', '/page-sitemap.xml', '/category-sitemap.xml', '/wp-sitemap.xml'])
const FEEDS = new Set(['/feed', '/feed/rss2', '/rss'])
const FEED_QUERIES = new Set(['rss', 'rss2'])

/** Paths of the competition tabs, and the legacy parameters each one keeps (§ 4, rule 4). */
interface ResultsPage {
  tab: string
  extra?: Query
  /** Keeps `event` on the competition page. */
  event?: boolean
  gameday?: boolean
  day?: boolean
  upcoming?: boolean
  /** Has a page per event (`/events/E/…`) when no competition is named. */
  eventPage?: boolean
  /** Has a page per group (`/groups/S/G/…`) when no competition is named. */
  groupPage?: boolean
}

const RESULTS_PAGES: Record<string, ResultsPage> = {
  kpmatchs: { tab: 'games', event: true, gameday: true, day: true, upcoming: true, eventPage: true, groupPage: true },
  kpterrains: { tab: 'pitches', event: true, day: true, eventPage: true, groupPage: true },
  kpdetails: { tab: 'info', event: true, eventPage: true },
  kpclassement: { tab: 'ranking', event: true, eventPage: true },
  kpchart: { tab: 'progress', event: true, eventPage: true },
  kpphases: { tab: 'progress', extra: { view: 'vertical' }, event: true, eventPage: true },
  kpstats: { tab: 'stats', event: true, eventPage: true },
}

function text(value: unknown): string | undefined {
  return typeof value === 'string' ? value : undefined
}

/** A value matching `pattern`, `*` and invalid values being absent (§ 4, rules 3 and 7). */
function valid(query: Record<string, unknown>, name: string, pattern: RegExp): string | undefined {
  const value = text(query[name])
  return value && value !== ALL && pattern.test(value) ? value : undefined
}

/** `event=0` is how the legacy links say « no event ». */
function eventOf(query: Record<string, unknown>): string | undefined {
  const event = valid(query, 'event', INTEGER)
  return event && Number(event) > 0 ? event : undefined
}

function campaignQuery(query: Record<string, unknown>): Query {
  return Object.fromEntries(Object.entries(query)
    .filter(([name, value]) => CAMPAIGN_PARAMETER.test(name) && typeof value === 'string' && value.length <= CAMPAIGN_VALUE_MAX_LENGTH)) as Query
}

function withQuery(path: string, ...queries: Query[]): string {
  const search = new URLSearchParams(Object.assign({}, ...queries) as Query).toString()
  return search ? `${path}?${search}` : path
}

function languagePrefix(query: Record<string, unknown>): string {
  return text(query.lang) === 'en' ? '/en' : ''
}

/** Internal target: language prefix (rule 1), campaign parameters kept. */
function target(request: LegacyRequest, path: string, query: Query = {}): string {
  const prefix = languagePrefix(request.query)
  const localized = prefix && path === '/' ? prefix : `${prefix}${path}`
  return withQuery(localized, query, campaignQuery(request.query))
}

function redirect(location: string): LegacyResolution {
  return { kind: 'redirect', location }
}

/** Target depending on the season: `Saison` when valid, else the active season (rule 2), else `/competitions`. */
function seasonal(request: LegacyRequest, build: (season: string) => [string, Query?]): LegacyResolution {
  const season = valid(request.query, 'Saison', SEASON)
  if (season) {
    return redirect(target(request, ...build(season)))
  }
  return { kind: 'season', location: active => (active ? target(request, ...build(active)) : target(request, '/competitions')) }
}

function defined(query: Record<string, string | undefined>): Query {
  return Object.fromEntries(Object.entries(query).filter(([, value]) => value !== undefined)) as Query
}

function resultsPage(request: LegacyRequest, page: ResultsPage): LegacyResolution {
  const { query } = request
  const competition = valid(query, 'Compet', CODE)
  const event = eventOf(query)
  const group = valid(query, 'Group', CODE)
  const filters = defined({
    day: page.day ? valid(query, 'filtreJour', DAY) : undefined,
    upcoming: page.upcoming && text(query.next) === 'next' ? '1' : undefined,
  })
  if (competition) {
    const competitionFilters = defined({
      event: page.event ? event : undefined,
      gameday: page.gameday ? valid(query, 'J', INTEGER) : undefined,
    })
    return seasonal(request, season => [`/competitions/${season}/${competition}/${page.tab}`, { ...page.extra, ...competitionFilters, ...filters }])
  }
  if (event && page.eventPage) {
    return redirect(target(request, `/events/${event}/${page.tab}`, { ...page.extra, ...filters }))
  }
  if (group && page.groupPage) {
    return seasonal(request, season => [`/groups/${season}/${group}/${page.tab}`, filters])
  }
  return competitionsList(request)
}

function competitionsList(request: LegacyRequest): LegacyResolution {
  const group = valid(request.query, 'Group', CODE)
  return seasonal(request, season => [`/competitions/${season}`, defined({ group })])
}

/** `kpclassements.php`: the season list, or the ranking of one competition. */
function rankingsPage(request: LegacyRequest): LegacyResolution {
  const competition = valid(request.query, 'Compet', CODE)
  return competition ? seasonal(request, season => [`/competitions/${season}/${competition}/ranking`]) : competitionsList(request)
}

function teamPage(request: LegacyRequest): LegacyResolution {
  const { query } = request
  const team = valid(query, 'Equipe', INTEGER)
  if (!team) {
    // `/teams` itself redirects to `/clubs`: target the final page (RDR-07).
    return redirect(target(request, '/clubs'))
  }
  return redirect(target(request, `/teams/${team}`, defined({ competition: valid(query, 'Compet', CODE), season: valid(query, 'Saison', SEASON) })))
}

function legacyPage(request: LegacyRequest, page: string): LegacyResolution | null {
  switch (page) {
    case 'kpcalendrier':
      return redirect(target(request, '/calendar'))
    case 'kpclassements':
      return rankingsPage(request)
    case 'kphistorique': {
      const group = valid(request.query, 'Group', CODE)
      return redirect(target(request, group ? `/history/${group}` : '/history'))
    }
    case 'kpequipes':
      return teamPage(request)
    case 'kpclubs': {
      const club = valid(request.query, 'clubId', CODE)
      return redirect(target(request, '/clubs', defined({ club })))
    }
    case 'kplogos':
      return redirect(target(request, '/clubs'))
    default: {
      const results = RESULTS_PAGES[page]
      return results ? resultsPage(request, results) : null
    }
  }
}

/** A `kp*.php` page embedded in a third-party iframe keeps its `frame_*.php` twin, same query (§ 5.3, RDR-09). */
function frameTarget(request: LegacyRequest, page: string, search: string): string | null {
  const frame = FRAMES[page]
  const embedded = request.iframe || Boolean(text(request.query.Css))
  return frame && embedded ? `/${frame}.php${search}` : null
}

/** Structural URLs of WordPress (§ 6.2), with or without the `/en` prefix of WP Multilang (Q-R4). */
function wordpressPath(request: LegacyRequest): LegacyResolution | null {
  const english = request.pathname === '/en' || request.pathname.startsWith('/en/')
  const pathname = english ? request.pathname.slice('/en'.length) || '/' : request.pathname
  const prefix = english ? '/en' : ''
  const to = (path: string, query: Query = {}) => redirect(withQuery(`${prefix}${path}`, query, campaignQuery(request.query)))
  const bare = pathname.replace(/\/+$/, '') || '/'

  if (bare === '/') {
    const feed = text(request.query.feed)
    if (feed && FEED_QUERIES.has(feed)) {
      return to('/rss.xml')
    }
    const term = text(request.query.s)
    return term !== undefined ? to('/search', defined({ q: term.trim() || undefined })) : null
  }
  if (bare === '/comments/feed' || /^\/\d{4}\/\d{2}\/[^/]+\/feed$/.test(bare)) {
    return { kind: 'gone' }
  }
  if (FEEDS.has(bare)) {
    return to('/rss.xml')
  }
  if (SITEMAPS.has(bare)) {
    return to('/sitemap.xml')
  }
  const category = /^\/category\/([a-z0-9-]{1,100})(\/page\/\d+)?$/.exec(bare)
  if (category) {
    return to('/news', { category: category[1]! })
  }
  if (/^\/(tag|author)\/[^/]+(\/page\/\d+)?$/.test(bare) || /^\/page\/\d+$/.test(bare) || /^\/\d{4}(\/\d{2})?$/.test(bare)) {
    return to('/news')
  }
  return null
}

/** What to answer for an old URL, or `null` when the path is not an old URL (the page of app3 answers). */
export function resolveLegacyPath(request: LegacyRequest): LegacyResolution | null {
  const { pathname } = request
  if (GONE_PAGES.has(pathname) || pathname === '/live' || pathname.startsWith(GONE_PREFIX)) {
    return { kind: 'gone' }
  }
  if (pathname === '/app' || pathname === '/app/') {
    return redirect(`${request.app2BaseUrl.replace(/\/+$/, '')}/`)
  }
  if (HOME_PATHS.has(pathname)) {
    return redirect(target(request, '/'))
  }
  if (ENGLISH_HOME_PATHS.has(pathname)) {
    return redirect(withQuery('/en', campaignQuery(request.query)))
  }
  const legacy = /^\/(kp[a-z]+)\.php$/.exec(pathname)
  if (legacy) {
    const page = legacy[1]!
    const frame = frameTarget(request, page, request.search)
    return frame ? redirect(frame) : legacyPage(request, page)
  }
  return wordpressPath(request)
}
