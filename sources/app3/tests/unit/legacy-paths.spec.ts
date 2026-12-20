import { describe, expect, it } from 'vitest'
import { firstKnownRedirect, resolveLegacyPath, type LegacyRequest } from '../../server/utils/legacy-paths'

// SITE_REDIRECTS.md § 4 to § 7: old URLs of the legacy site and of WordPress (structural ones) on `www`.
const APP2 = 'https://app.kpi.test'
const ACTIVE = '2026'

function request(url: string, options: Partial<Omit<LegacyRequest, 'pathname' | 'query' | 'search'>> = {}): LegacyRequest {
  const parsed = new URL(url, 'https://www.kpi.test')
  return { pathname: parsed.pathname, query: Object.fromEntries(parsed.searchParams), search: parsed.search, iframe: false, app2BaseUrl: APP2, ...options }
}

/** Location of the 301, the active season being `2026` (or unknown with `active: null`). */
function location(url: string, options: Partial<LegacyRequest> & { active?: string | null } = {}): string | null {
  const { active = ACTIVE, ...rest } = options
  const resolution = resolveLegacyPath(request(url, rest))
  if (resolution?.kind === 'redirect') {
    return resolution.location
  }
  if (resolution?.kind === 'season') {
    return resolution.location(active)
  }
  return null
}

describe('legacy results pages (SITE_REDIRECTS.md § 5.1)', () => {
  it.each([
    ['/kpcalendrier.php', '/calendar'],
    ['/kpclassements.php?Saison=2025', '/competitions/2025'],
    ['/kpclassements.php?Saison=2025&Group=N1H', '/competitions/2025?group=N1H'],
    ['/kpclassements.php?Saison=2025&Compet=N1H', '/competitions/2025/N1H/ranking'],
    ['/kpmatchs.php?Saison=2025&Compet=N1H&event=12&J=345&filtreJour=2025-05-10&next=next', '/competitions/2025/N1H/games?event=12&gameday=345&day=2025-05-10&upcoming=1'],
    ['/kpmatchs.php?event=12&filtreJour=2025-05-10&next=next', '/events/12/games?day=2025-05-10&upcoming=1'],
    ['/kpmatchs.php?Saison=2025&Group=CE&Compet=*', '/groups/2025/CE/games'],
    ['/kpterrains.php?Saison=2025&Compet=N1H&event=12&filtreJour=2025-05-10', '/competitions/2025/N1H/pitches?event=12&day=2025-05-10'],
    ['/kpterrains.php?event=12&filtreJour=2025-05-10', '/events/12/pitches?day=2025-05-10'],
    ['/kpterrains.php?Saison=2025&Group=CE&Compet=*', '/groups/2025/CE/pitches'],
    ['/kpdetails.php?Saison=2025&Compet=N1H&event=12', '/competitions/2025/N1H/info?event=12'],
    ['/kpdetails.php?event=12', '/events/12/info'],
    ['/kpclassement.php?Saison=2025&Compet=N1H&event=12', '/competitions/2025/N1H/ranking?event=12'],
    ['/kpclassement.php?event=12', '/events/12/ranking'],
    ['/kpchart.php?Saison=2025&Compet=N1H', '/competitions/2025/N1H/progress'],
    ['/kpphases.php?Saison=2025&Compet=N1H&event=12', '/competitions/2025/N1H/progress?view=vertical&event=12'],
    ['/kpchart.php?event=12', '/events/12/progress'],
    ['/kpphases.php?event=12', '/events/12/progress?view=vertical'],
    ['/kpstats.php?Saison=2025&Compet=N1H', '/competitions/2025/N1H/stats'],
    ['/kpstats.php?event=12', '/events/12/stats'],
    ['/kphistorique.php?Group=N1H', '/history/N1H'],
    ['/kphistorique.php', '/history'],
    ['/kpequipes.php?Equipe=42&Compet=N1H&Saison=2025', '/teams/42?competition=N1H&season=2025'],
    ['/kpequipes.php?Equipe=42', '/teams/42'],
    ['/kpclubs.php?clubId=1101', '/clubs?club=1101'],
    ['/kpclubs.php', '/clubs'],
    ['/kplogos.php', '/clubs'],
  ])('RDR-01: %s → %s', (from, to) => {
    expect(location(from)).toBe(to)
  })

  it('RDR-07: no target is a page of app3 that redirects again (/teams → /clubs)', () => {
    expect(location('/kpequipes.php')).toBe('/clubs')
  })

  it('RDR-02: lang=en adds the /en prefix; fr, absent or cn do not', () => {
    expect(location('/kpcalendrier.php?lang=en')).toBe('/en/calendar')
    expect(location('/kpstats.php?lang=en&event=12')).toBe('/en/events/12/stats')
    expect(location('/kpcalendrier.php?lang=fr')).toBe('/calendar')
    expect(location('/kpcalendrier.php?lang=cn')).toBe('/calendar')
  })

  it('RDR-03: dropped and unknown parameters never reach the target', () => {
    expect(location('/kpmatchs.php?Saison=2025&Compet=N1H&Round=2&private=1&nbLignes=30&typ=CP&Css=&navGroup=1&foo=bar'))
      .toBe('/competitions/2025/N1H/games')
  })

  it('RDR-03: campaign parameters (mtm_*, utm_*, pk_*, matomo_*, piwik_*) are kept, as the visit is counted on the target page', () => {
    expect(location('/kpcalendrier.php?mtm_campaign=qr&mtm_source=pdf&utm_medium=print&Round=2'))
      .toBe('/calendar?mtm_campaign=qr&mtm_source=pdf&utm_medium=print')
    expect(location('/kpcalendrier.php?pk_campaign=a&matomo_kwd=b&piwik_source=c'))
      .toBe('/calendar?pk_campaign=a&matomo_kwd=b&piwik_source=c')
  })

  it('RDR-04: the « all » value * equals an absent parameter', () => {
    expect(location('/kpmatchs.php?Saison=2025&Compet=*&J=*&Round=*')).toBe('/competitions/2025')
    expect(location('/kpmatchs.php?Saison=2025&Compet=N1H&J=*')).toBe('/competitions/2025/N1H/games')
    expect(location('/kpclassements.php?Saison=2025&Group=*')).toBe('/competitions/2025')
  })

  it('RDR-04: event=0 (no event in the legacy links) equals an absent event', () => {
    expect(location('/kpdetails.php?lang=en&event=0&Saison=2025&Group=CE&Compet=ECM&J=*&Round=*&Css=&navGroup=1&typ=CP'))
      .toBe('/en/competitions/2025/ECM/info')
  })

  it('RDR-05: without Saison, the active season of api2', () => {
    expect(location('/kpmatchs.php?Compet=N1H')).toBe('/competitions/2026/N1H/games')
    expect(location('/kpclassements.php?Group=N1H')).toBe('/competitions/2026?group=N1H')
    expect(location('/kpmatchs.php?Compet=N1H&lang=en', { active: null })).toBe('/en/competitions')
  })

  it('RDR-05: only pages needing a season ask api2 for it', () => {
    expect(resolveLegacyPath(request('/kpmatchs.php?Compet=N1H'))?.kind).toBe('season')
    expect(resolveLegacyPath(request('/kpmatchs.php?Saison=2025&Compet=N1H'))?.kind).toBe('redirect')
    expect(resolveLegacyPath(request('/kpmatchs.php?event=12'))?.kind).toBe('redirect')
    expect(resolveLegacyPath(request('/kpcalendrier.php'))?.kind).toBe('redirect')
  })

  it('RDR-06: invalid values are ignored, the request still redirects inside the site', () => {
    expect(location('/kpmatchs.php?Saison=20x5&Compet=N1H')).toBe('/competitions/2026/N1H/games')
    expect(location('/kpmatchs.php?Saison=2025&Compet=<script>')).toBe('/competitions/2025')
    expect(location('/kpmatchs.php?event=abc&filtreJour=x&J=1e3')).toBe('/competitions/2026')
    expect(location('/kphistorique.php?Group=//evil.test')).toBe('/history')
    expect(location('/kpclassements.php?Saison=2025&Group=%2F%2Fevil.test')).toBe('/competitions/2025')
    expect(location('/kpcalendrier.php?mtm_campaign=%2F%2Fevil.test')).toBe('/calendar?mtm_campaign=%2F%2Fevil.test')
  })

  it('RDR-06: no target leaves the site', () => {
    const targets = ['/kphistorique.php?Group=//evil.test', '/kpclubs.php?clubId=http://evil.test', '/kpequipes.php?Equipe=//1'].map(url => location(url))
    for (const target of targets) {
      expect(target).toMatch(/^\/(?!\/)/)
      expect(target).not.toContain('evil')
    }
  })
})

describe('embedded legacy pages (SITE_REDIRECTS.md § 5.3)', () => {
  it('RDR-09: Sec-Fetch-Dest: iframe → the matching frame_*.php, same query', () => {
    const query = 'lang=en&event=0&Saison=2025&Group=CE&Compet=ECM&J=*&Round=*&Css=&navGroup=1&typ=CP'
    expect(location(`/kpdetails.php?${query}`, { iframe: true })).toBe(`/frame_details.php?${query}`)
  })

  it('RDR-09: a non-empty Css theme is an iframe too', () => {
    const query = 'lang=en&Saison=2018&Group=CM&Compet=*&Round=&Css=welland2018&navGroup=1'
    expect(location(`/kpmatchs.php?${query}`)).toBe(`/frame_matchs.php?${query}`)
  })

  it.each([
    ['kpmatchs', 'frame_matchs'], ['kpterrains', 'frame_terrains'], ['kpdetails', 'frame_details'],
    ['kpclassement', 'frame_classement'], ['kpchart', 'frame_chart'], ['kpphases', 'frame_phases'],
    ['kpstats', 'frame_stats'], ['kpequipes', 'frame_equipes'],
  ])('RDR-09: %s.php in an iframe → %s.php', (page, frame) => {
    expect(location(`/${page}.php?Saison=2025`, { iframe: true })).toBe(`/${frame}.php?Saison=2025`)
  })

  it('RDR-09: without the header and with an empty Css, the page of app3', () => {
    expect(location('/kpmatchs.php?Saison=2025&Compet=N1H&Css=')).toBe('/competitions/2025/N1H/games')
  })

  it('RDR-09: pages without a frame_*.php equivalent go to app3 even in an iframe', () => {
    expect(location('/kpcalendrier.php', { iframe: true })).toBe('/calendar')
  })
})

describe('other legacy URLs (SITE_REDIRECTS.md § 5.2)', () => {
  it.each([
    ['/index.php', '/'], ['/fr/', '/'], ['/fr/index.php', '/'], ['/en/', '/en'], ['/en/index.php', '/en'],
    ['/index.php?lang=en', '/en'],
  ])('RDR-10: %s → %s', (from, to) => {
    expect(location(from)).toBe(to)
  })

  it('RDR-21: /app/ → app2', () => {
    expect(location('/app/')).toBe(`${APP2}/`)
    expect(location('/app')).toBe(`${APP2}/`)
  })

  it.each([
    '/kptv.php', '/kptvscenario.php', '/scenario.php', '/kpadmin.php', '/tv.php', '/feuillemarque.php', '/gamereport.php',
    '/live/', '/live/tv2.php', '/live/score.php?terrain=1',
  ])('RDR-20: %s → 410', (url) => {
    expect(resolveLegacyPath(request(url))).toEqual({ kind: 'gone' })
  })

  it('RDR-08: the pages of app3 are not handled', () => {
    for (const url of ['/', '/en', '/competitions/2025', '/news', '/calendar?lang=en', '/clubs?club=1101', '/livestream', '/application']) {
      expect(resolveLegacyPath(request(url))).toBeNull()
    }
  })
})

describe('structural WordPress URLs (SITE_REDIRECTS.md § 6.2)', () => {
  it.each([
    ['/feed/', '/rss.xml'], ['/feed/rss2/', '/rss.xml'], ['/rss/', '/rss.xml'], ['/?feed=rss2', '/rss.xml'], ['/?feed=rss', '/rss.xml'],
    ['/category/championnat/', '/news?category=championnat'], ['/category/championnat/page/2/', '/news?category=championnat'],
    ['/tag/finale/', '/news'], ['/author/laurent/', '/news'], ['/page/3/', '/news'], ['/2024/', '/news'], ['/2024/05/', '/news'],
    ['/?s=finale', '/search?q=finale'],
    ['/sitemap_index.xml', '/sitemap.xml'], ['/post-sitemap.xml', '/sitemap.xml'], ['/page-sitemap.xml', '/sitemap.xml'],
    ['/category-sitemap.xml', '/sitemap.xml'], ['/wp-sitemap.xml', '/sitemap.xml'],
    ['/en/feed/', '/en/rss.xml'], ['/en/category/championnat/', '/en/news?category=championnat'],
  ])('RDR-13: %s → %s', (from, to) => {
    expect(location(from)).toBe(to)
  })

  it('RDR-13: comment feeds → 410', () => {
    expect(resolveLegacyPath(request('/comments/feed/'))).toEqual({ kind: 'gone' })
    expect(resolveLegacyPath(request('/2020/06/finale/feed/'))).toEqual({ kind: 'gone' })
  })

  it('RDR-13: a search term is encoded, never injected', () => {
    expect(location('/?s=a%26b%3D%2F%2Fx')).toBe('/search?q=a%26b%3D%2F%2Fx')
  })

  it('RDR-13: permalinks of articles and pages are left to the redirect table of api2 (§ 6.1)', () => {
    expect(resolveLegacyPath(request('/2020/06/finale/'))).toBeNull()
    expect(resolveLegacyPath(request('/le-club/'))).toBeNull()
    expect(resolveLegacyPath(request('/?p=101'))).toBeNull()
  })
})

describe('WordPress retirement (WORDPRESS_RETIREMENT.md § 5.2)', () => {
  const UPLOADS = '/wordpress/wp-content/uploads'

  it('WPR-11: a file of uploads is looked up in the redirects of api2', () => {
    expect(resolveLegacyPath(request(`${UPLOADS}/2019/05/fichier.pdf`))).toEqual({ kind: 'lookup', paths: [`${UPLOADS}/2019/05/fichier.pdf`] })
  })

  it('WPR-11: the path is looked up decoded, as the import recorded it', () => {
    expect(resolveLegacyPath(request(`${UPLOADS}/2019/05/R%C3%A8glement%202019.pdf`))).toEqual({ kind: 'lookup', paths: [`${UPLOADS}/2019/05/Règlement 2019.pdf`] })
  })

  it('WPR-12: a thumbnail is brought back to its original, scaled or not', () => {
    expect(resolveLegacyPath(request(`${UPLOADS}/2024/06/photo-300x200.jpg`))).toEqual({
      kind: 'lookup',
      paths: [`${UPLOADS}/2024/06/photo-300x200.jpg`, `${UPLOADS}/2024/06/photo.jpg`, `${UPLOADS}/2024/06/photo-scaled.jpg`],
    })
    expect(resolveLegacyPath(request(`${UPLOADS}/2024/06/photo.jpg`))).toEqual({
      kind: 'lookup',
      paths: [`${UPLOADS}/2024/06/photo.jpg`, `${UPLOADS}/2024/06/photo-scaled.jpg`],
    })
  })

  it.each([
    '/wp-login.php', '/wp-login.php?action=lostpassword', '/wp-admin', '/wp-admin/', '/wp-admin/post.php', '/wp-json/', '/wp-json/wp/v2/posts',
    '/xmlrpc.php', '/wp-cron.php', '/wordpress', '/wordpress/', '/wordpress/wp-content/themes/kpi/style.css', '/wordpress/wp-login.php',
    `${UPLOADS}/%E0%A4%A.pdf`,
  ])('WPR-13: %s → 410', (url) => {
    expect(resolveLegacyPath(request(url))).toEqual({ kind: 'gone' })
  })

  it('WPR-13: pages of app3 that merely look alike are not handled', () => {
    for (const url of ['/wordpress-history', '/news/wp-admin', '/wp-adminx']) {
      expect(resolveLegacyPath(request(url))).toBeNull()
    }
  })

  describe('firstKnownRedirect (api2 simulated)', () => {
    const known: Record<string, string> = {
      [`${UPLOADS}/2019/05/fichier.pdf`]: '/media/content/2026/12/fichier.pdf',
      [`${UPLOADS}/2024/06/photo-scaled.jpg`]: '/media/content/2026/12/photo-scaled.jpg',
    }
    const lookup = async (path: string) => (known[path] ? { to: known[path]!, code: 301 } : null)

    it('WPR-11: the redirect of the file itself', async () => {
      await expect(firstKnownRedirect([`${UPLOADS}/2019/05/fichier.pdf`], lookup)).resolves.toBe('/media/content/2026/12/fichier.pdf')
    })

    it('WPR-12: the redirect of the original of a thumbnail', async () => {
      const paths = [`${UPLOADS}/2024/06/photo-300x200.jpg`, `${UPLOADS}/2024/06/photo.jpg`, `${UPLOADS}/2024/06/photo-scaled.jpg`]
      await expect(firstKnownRedirect(paths, lookup)).resolves.toBe('/media/content/2026/12/photo-scaled.jpg')
    })

    it('WPR-13: nothing known (or api2 down) → null, answered 410', async () => {
      await expect(firstKnownRedirect([`${UPLOADS}/2019/05/autre.pdf`], lookup)).resolves.toBeNull()
      await expect(firstKnownRedirect([`${UPLOADS}/2019/05/autre.pdf`], async () => null)).resolves.toBeNull()
    })

    it('a redirect outside the site is ignored', async () => {
      await expect(firstKnownRedirect(['/x'], async () => ({ to: 'https://evil.example/', code: 301 }))).resolves.toBeNull()
    })
  })
})
