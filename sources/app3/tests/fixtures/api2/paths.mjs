// api2 requests whose real responses are kept as fixtures (scripts/capture-api2-fixtures.mjs).
const COMPETITIONS = ['RCH', 'RCP', 'RMU', 'RAT']
const TABS = ['games', 'charts', 'ranking', 'info', 'stats', 'stats/scorers?limit=20', 'stats/scorers?limit=100']

// Match medals (FEATURE_MATCH_MEDALS.md): competition MED of season 2998, computed before the capture
// (php bin/console app:match-medals:compute --season=2998 on the fixtures database).
const MEDAL_STATS = ['medals_teams', 'medals_players', 'opener_wins', 'powerplay_rate', 'referee_games', 'medals_referees']

export const FIXTURE_PATHS = [
  '/events/all',
  '/seasons',
  '/groups/2999',
  '/group/2999/TSTRES/competitions',
  '/group/2999/TSTRES/games',
  '/group/2999/NOPE/competitions',
  '/event/77/competitions',
  '/event/77/games',
  '/event/78/competitions',
  '/event/79/competitions',
  '/event/79/games',
  '/competition/2999/NOPE',
  // PUBLIC_DISPLAY_RULES.md: a « Divers » group and meeting (info tab only, no live).
  '/group/2999/TSTDIV/competitions',
  '/competition/2999/RDV',
  '/competition/2999/RDV/info',
  ...COMPETITIONS.flatMap(code => [`/competition/2999/${code}`, ...TABS.map(tab => `/competition/2999/${code}/${tab}`)]),
  // Phase 3 (API_PUBLIC_TRANSVERSE.md): requests of the calendar, history, team, club and search pages tested.
  '/calendar?start=2999-04-01&end=2999-05-05',
  '/calendar?start=2999-04-01&end=2999-05-05&section=2&group=TSTRES',
  '/calendar?start=2999-04-01&end=2999-05-05&section=2',
  '/calendar/groups',
  '/calendar?start=2999-04-29&end=2999-06-02&group=TSTRES',
  '/calendar?start=2999-06-01&end=3000-05-31&group=TSTRES',
  '/history',
  '/history/TSTRES',
  '/history/NOPE',
  '/teams?q=alpha',
  '/teams?q=zzz',
  '/team/101',
  '/team/9999',
  '/team/101/roster/2999/RCH',
  '/team/101/roster/2998/RCP',
  '/clubs',
  '/clubs?q=lacville',
  '/clubs?q=zzz',
  '/club/C001',
  '/club/NOPE',
  '/search?q=resultats',
  '/search?q=alpha',
  '/search?q=zzz',
  // Phase 4 (FEATURE_CMS.md § 5.1, FEATURE_FORMS.md § 4): news, pages, menu, home blocks, forms.
  '/news',
  '/news?page=2',
  '/news?category=equipes-de-france',
  '/news?lang=en',
  '/news/categories',
  '/news/categories?lang=en',
  '/news/finale-resultats',
  '/news/finale-resultats?lang=en',
  '/news/nouveau-reglement',
  '/news/brouillon',
  '/news?competition=2999%2FRCH&limit=3',
  '/news?event=77&limit=3',
  '/news?event=78&limit=3',
  '/news?club=C001&limit=3',
  '/pages/le-kayak-polo',
  '/pages/arbitrage',
  '/pages/page-brouillon',
  '/menu',
  '/menu?lang=en',
  '/home',
  '/sitemap/content.xml',
  '/forms/tournoi-test',
  '/forms/stage-paiement',
  '/forms/stage-paiement?lang=en',
  '/forms/clos',
  '/forms/brouillon-form',
  '/forms/tournoi-test/entries',
  '/forms/clos/entries',
  '/forms?event=77',
  '/forms?event=78',
  '/forms?competition=2999%2FRCH',
  // Match medals (FEATURE_MATCH_MEDALS.md § 6.4)
  ...['', ...TABS, 'labels', ...MEDAL_STATS.map(kind => `stats/${kind}?limit=20`)].map(tab => `/competition/2998/MED${tab ? `/${tab}` : ''}`),
  '/medals/catalog',
  '/medals/catalog?season=2998',
  '/team/161',
  '/team/161/medals?season=2998',
  '/team/161/roster/2998/MED',
  // Medal sharing (FEATURE_MEDAL_SHARING.md § 11.2), on the same computation of season 2998. Tokens are derived from
  // the secret of the test environment: stable from one capture to the next. The season has no stars yet (a single
  // computed season): the tests that need rare medals set them on these bodies.
  '/medals/catalog?surface=app3',
  '/medals/latest',
  '/medals/latest?season=2998',
  '/medals/latest?season=2998&scope=referee',
  '/medals/latest?season=2998&min_stars=3',
  '/medals/latest?min_stars=4&limit=1',
  '/medals/shares/s68Srkwk',
  '/medals/shares/jgfr6Bj1',
  '/medals/shares/rJHsuT2J',
  // Team powerplay of Medal Oscar in game 9461, won once (its shield on the team sheet opens the window)
  '/medals/shares/CEd1TC80',
  '/medals/shares/zzzzzzzz',
]

/** File name of a request: `/competition/2999/RCH/stats/scorers?limit=20` → `competition_2999_RCH_stats_scorers_limit=20.json`. */
export function fixtureFile(path) {
  return `${path.replace(/^\//, '').replace(/[/?&%]/g, '_')}.json`
}
