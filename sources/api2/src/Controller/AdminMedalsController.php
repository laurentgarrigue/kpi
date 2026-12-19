<?php

namespace App\Controller;

use App\MatchMedals\Catalog\MedalCatalog;
use App\MatchMedals\Catalog\MedalSurface;
use App\MatchMedals\GroupMedalService;
use App\MatchMedals\MatchMedalReader;
use App\MatchMedals\MedalAudit;
use App\MatchMedals\MatchMedalService;
use App\MatchMedals\MedalComputeJob;
use App\MatchMedals\MedalSeasonSettings;
use App\MatchMedals\MedalSettings;
use App\MatchMedals\MedalThresholds;
use App\MatchMedals\Model\TimelineIssue;
use App\MatchMedals\SeasonComputeLauncher;
use App\MatchMedals\Stats\MedalScope;
use App\MatchMedals\Stats\MedalStats;
use Doctrine\DBAL\Connection;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Admin of the match medals, profile 1 only (FEATURE_MATCH_MEDALS.md § 9.3, § 13.13): catalogue (names, explanations,
 * surfaces, status), frozen seasons, every active statistic of the work context, medals of a game.
 */
#[Route('/admin/medals')]
#[IsGranted('ROLE_SUPER_ADMIN')]
#[OA\Tag(name: 'Admin - Médailles')]
final class AdminMedalsController extends AbstractController
{
    private const SEASON_PATTERN = '/^\d{4}$/';
    private const CODE_PATTERN = '/^[A-Za-z0-9_-]{1,12}$/';
    /** Code of a catalogue element in a route: tiers end with their digit (fast_start_2, scoring_run_3). */
    private const ELEMENT_CODE = '[a-z0-9_]{1,40}';
    private const DEFAULT_LIMIT = 100;
    private const MAX_LIMIT = 500;

    public function __construct(
        private readonly MedalCatalog $catalog,
        private readonly MedalStats $stats,
        private readonly MatchMedalReader $reader,
        private readonly MatchMedalService $service,
        private readonly Connection $connection,
        private readonly MedalSettings $settings,
        private readonly MedalComputeJob $job,
        private readonly SeasonComputeLauncher $launcher,
        private readonly MedalAudit $audit,
        private readonly GroupMedalService $groups,
        private readonly MedalSeasonSettings $seasonSettings,
    ) {
    }

    #[Route('/catalog', name: 'admin_medals_catalog', methods: ['GET'])]
    #[OA\Get(path: '/admin/medals/catalog', summary: 'Every element of the catalogue, with its awards count over a season')]
    public function catalog(Request $request): JsonResponse
    {
        $season = $this->season($request);
        if ($season === false) {
            return $this->invalid();
        }
        $counts = $season === null ? [] : $this->awardCounts($season);
        $thresholds = $this->catalog->thresholdsOf($season);
        $stars = $this->catalog->starsOf($season);
        $measured = $this->catalog->measuredStarsOf($season);
        $chosen = $this->seasonSettings->chosenStars($season);
        $withheld = $this->catalog->sportSpiritWithheld($season);
        // The setting of the season (§ 13.9), which the awards follow once the season is computed again
        $setting = $season === null ? $this->seasonSettings->fileWithheld() : $this->seasonSettings->withheld($season);

        return $this->json([
            'season' => $season,
            'sport_spirit' => $this->catalog->sportSpirit($thresholds, $withheld),
            'items' => array_map(fn (array $row): array => [
                ...$this->catalog->present($row, $thresholds, $stars, $withheld),
                'sport_spirit_withheld' => in_array($row['code'], $setting, true),
                'stars_measured' => $measured[$row['code']]['stars'] ?? null,
                'stars_manual' => isset($chosen[$row['code']]),
                'explanation_fr_template' => $row['explanation_fr'],
                'explanation_en_template' => $row['explanation_en'],
                'status' => $row['status'],
                'published_app2' => $row['published_app2'],
                'published_app3' => $row['published_app3'],
                'sort_order' => $row['sort_order'],
                'awards' => $row['type'] === 'stat' ? null : ($counts[$row['code']] ?? 0),
                'updated_at' => $row['updated_at'],
                'updated_by' => $row['updated_by'],
            ], $this->catalog->all()),
        ]);
    }

    #[Route('/catalog', name: 'admin_medals_catalog_publish', methods: ['PATCH'])]
    #[OA\Patch(path: '/admin/medals/catalog', summary: 'Publishes or withdraws several elements on app2 or app3 at once (§ 13.15, MED-116), journalled')]
    public function publishAll(Request $request): JsonResponse
    {
        $body = json_decode($request->getContent(), true);
        $codes = is_array($body) ? ($body['codes'] ?? null) : null;
        $flags = is_array($body) ? array_diff_key($body, ['codes' => true]) : [];
        $surface = array_key_first($flags);
        if (!is_array($codes) || !array_is_list($codes) || count($flags) !== 1 || !is_bool($flags[$surface])
            || array_filter($codes, static fn (mixed $c): bool => !is_string($c)) !== []) {
            return $this->invalid();
        }
        try {
            $changed = $this->catalog->publishAll($codes, (string) $surface, $flags[$surface], $this->getUser()?->getUserIdentifier() ?? 'system');
        } catch (\InvalidArgumentException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        return $this->json(['changed' => $changed]);
    }

    #[Route('/catalog/{code}', name: 'admin_medals_catalog_update', methods: ['PATCH'], requirements: ['code' => self::ELEMENT_CODE])]
    #[OA\Patch(path: '/admin/medals/catalog/{code}', summary: 'Edit names, explanations, surfaces, status or order of an element (journalled)')]
    public function update(string $code, Request $request): JsonResponse
    {
        $changes = json_decode($request->getContent(), true);
        if (!is_array($changes)) {
            return $this->invalid();
        }
        try {
            $row = $this->catalog->update($code, $changes, $this->getUser()?->getUserIdentifier() ?? 'system');
        } catch (\InvalidArgumentException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        return $row === null ? $this->json(['error' => 'not_found'], Response::HTTP_NOT_FOUND) : $this->json($row);
    }

    #[Route('/catalog/{code}/games', name: 'admin_medals_catalog_games', methods: ['GET'], requirements: ['code' => self::ELEMENT_CODE])]
    #[OA\Get(path: '/admin/medals/catalog/{code}/games', summary: 'Games of a season that received a medal or a label, most recent first, with the awards (check, MED-79)')]
    public function catalogGames(string $code, Request $request): JsonResponse
    {
        $season = $this->season($request);
        if ($season === false || $season === null) {
            return $this->invalid();
        }
        $type = $this->catalog->find($code)['type'] ?? null;

        return match ($type) {
            'medal' => $this->json(['code' => $code, 'season' => $season, ...$this->audit->gamesWithMedal($code, $season)]),
            'label' => $this->json(['code' => $code, 'season' => $season, ...$this->audit->gamesWithLabel($code, $season)]),
            default => $this->json(['error' => 'not_found'], Response::HTTP_NOT_FOUND),
        };
    }

    #[Route('/seasons/{season}/unreliable', name: 'admin_medals_season_unreliable', methods: ['GET'], requirements: ['season' => '\d{4}'])]
    #[OA\Get(path: '/admin/medals/seasons/{season}/unreliable', summary: 'Eligible games of a season whose timeline is set aside, optionally for one issue (check, MED-79)')]
    public function unreliableGames(string $season, Request $request): JsonResponse
    {
        $issue = $request->query->get('issue');
        $filter = $issue === null || $issue === '' ? null : TimelineIssue::tryFrom((string) $issue);
        if ($filter === null && $issue !== null && $issue !== '') {
            return $this->invalid();
        }

        return $this->json(['season' => $season, 'issue' => $filter?->value, ...$this->audit->unreliableGames($season, $filter)]);
    }

    #[Route('/seasons/{season}/reliability', name: 'admin_medals_season_reliability', methods: ['GET'], requirements: ['season' => '\d{4}'])]
    #[OA\Get(path: '/admin/medals/seasons/{season}/reliability', summary: 'Reliability of the entry per competition of a computed season, least reliable first (§ 13.12, MED-111)')]
    public function reliability(string $season): JsonResponse
    {
        if (!$this->service->seasonIsComputed($season)) {
            return $this->json(['error' => 'not_found'], Response::HTTP_NOT_FOUND);
        }
        $listed = MedalThresholds::fromArray($this->settings->thresholds())->untimedCompetitions;

        return $this->json([
            'season' => $season,
            'competitions' => $this->audit->reliabilityByCompetition($season, $listed, $this->catalog->thresholdsOf($season)->untimedCompetitions),
        ]);
    }

    #[Route('/seasons', name: 'admin_medals_seasons', methods: ['GET'])]
    #[OA\Get(path: '/admin/medals/seasons', summary: 'Computed seasons: frozen thresholds, rules version, counts')]
    public function seasons(): JsonResponse
    {
        $current = $this->settings->thresholds();
        $issues = $this->audit->issueCounts();

        return $this->json([
            'rules_version' => $this->service->rulesVersion(),
            'thresholds' => $current,
            'job' => $this->job->status(),
            'default_thresholds' => $this->settings->fileThresholds(),
            'overrides' => $this->settings->overrides(),
            'limits' => array_map(static fn (array $range): array => ['min' => $range[0], 'max' => $range[1]], MedalThresholds::limits()),
            'card_codes' => MedalThresholds::CARD_CODES,
            'uncomputed' => $this->connection->fetchFirstColumn('SELECT Code FROM kp_saison WHERE Code NOT IN (SELECT season FROM kp_medal_season) ORDER BY Code DESC'),
            'seasons' => array_map(fn (array $s): array => [
                'season' => $s['season'],
                'thresholds' => $frozen = [...$current, ...json_decode((string) $s['thresholds'], true)],
                'differs' => $frozen !== $current,
                'rules_version' => (int) $s['rules_version'],
                'outdated' => (int) $s['rules_version'] < $this->service->rulesVersion(),
                'computed_at' => $s['computed_at'],
                'games_count' => (int) $s['games_count'],
                'reliable_games_count' => (int) $s['reliable_games_count'],
                'issues' => $issues[$s['season']] ?? [],
                'stars_source' => $s['stars_source'],
                'group_medals' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM kp_group_medal WHERE season = ?', [$s['season']]),
                'sport_spirit_differs' => $this->seasonSettings->withheldDiffers($s['season']),
                'group_selection' => $s['group_codes'] === null ? null : json_decode((string) $s['group_codes'], true),
            ], $this->connection->fetchAllAssociative('SELECT * FROM kp_medal_season ORDER BY season DESC')),
        ]);
    }

    #[Route('/thresholds', name: 'admin_medals_thresholds_update', methods: ['PUT'])]
    #[OA\Put(path: '/admin/medals/thresholds', summary: 'Saves thresholds (partial, validated, journalled); profile 1 only. Computed seasons keep theirs')]
    public function updateThresholds(Request $request): JsonResponse
    {
        $changes = json_decode($request->getContent(), true);
        if (!is_array($changes) || !is_array($changes['changes'] ?? null)) {
            return $this->invalid();
        }
        try {
            $this->settings->saveThresholds($changes['changes'], $this->user());
        } catch (\InvalidArgumentException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        return $this->thresholdsResponse();
    }

    #[Route('/thresholds', name: 'admin_medals_thresholds_reset', methods: ['DELETE'])]
    #[OA\Delete(path: '/admin/medals/thresholds', summary: 'Goes back to the values of match_medals.yaml; profile 1 only')]
    public function resetThresholds(): JsonResponse
    {
        $this->settings->resetThresholds($this->user());

        return $this->thresholdsResponse();
    }

    #[Route('/seasons/{season}/compute', name: 'admin_medals_season_compute', methods: ['POST'], requirements: ['season' => '\d{4}'])]
    #[OA\Post(path: '/admin/medals/seasons/{season}/compute', summary: 'Starts the full computation of a season with the current thresholds, in the background (202); follow `job` of /seasons. Profile 1 only')]
    public function computeSeason(string $season): JsonResponse
    {
        if ($this->connection->fetchOne('SELECT 1 FROM kp_saison WHERE Code = ?', [$season]) === false) {
            return $this->json(['error' => 'not_found'], Response::HTTP_NOT_FOUND);
        }
        if ($this->job->isRunning()) {
            return $this->json(['error' => 'already_running', 'job' => $this->job->status()], Response::HTTP_CONFLICT);
        }
        $user = $this->user();
        $this->job->start($season, $user);
        $this->launcher->launch($season, $user);

        return $this->json(['job' => $this->job->status()], Response::HTTP_ACCEPTED);
    }

    #[Route('/seasons/{season}/groups', name: 'admin_medals_season_groups', methods: ['POST'], requirements: ['season' => '\d{4}'])]
    #[OA\Post(path: '/admin/medals/seasons/{season}/groups', summary: 'Computes the group medals of a season, for its finished groups (replaces them; journalled). Profile 1 only (§ 13.5)')]
    public function computeGroups(string $season): JsonResponse
    {
        if ($this->connection->fetchOne('SELECT 1 FROM kp_saison WHERE Code = ?', [$season]) === false) {
            return $this->json(['error' => 'not_found'], Response::HTTP_NOT_FOUND);
        }

        return $this->json($this->groups->computeSeason($season, $this->user()));
    }

    #[Route('/seasons/{season}/elements/{code}', name: 'admin_medals_season_element', methods: ['PATCH'], requirements: ['season' => '\d{4}', 'code' => self::ELEMENT_CODE])]
    #[OA\Patch(path: '/admin/medals/seasons/{season}/elements/{code}', summary: 'Stars (1 to 5, null = measured) and « Esprit sportif » withholding (null = file) of an element for a season; journalled. Profile 1 only (§ 13.9)')]
    public function updateSeasonElement(string $season, string $code, Request $request): JsonResponse
    {
        $changes = json_decode($request->getContent(), true);
        if (!is_array($changes)) {
            return $this->invalid();
        }
        try {
            $found = $this->catalog->updateSeason($season, $code, $changes, $this->user());
        } catch (\InvalidArgumentException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        return $found ? $this->json(['season' => $season, 'code' => $code]) : $this->json(['error' => 'not_found'], Response::HTTP_NOT_FOUND);
    }

    #[Route('/seasons/{season}/groups', name: 'admin_medals_season_group_list', methods: ['GET'], requirements: ['season' => '\d{4}'])]
    #[OA\Get(path: '/admin/medals/seasons/{season}/groups', summary: 'Groups of a computed season, finished or not, and those selected for the group medals (§ 13.9)')]
    public function seasonGroups(string $season): JsonResponse
    {
        if (!$this->service->seasonIsComputed($season)) {
            return $this->json(['error' => 'not_found'], Response::HTTP_NOT_FOUND);
        }

        return $this->json($this->groups->groups($season));
    }

    #[Route('/seasons/{season}/groups/selection', name: 'admin_medals_season_group_selection', methods: ['PUT'], requirements: ['season' => '\d{4}'])]
    #[OA\Put(path: '/admin/medals/seasons/{season}/groups/selection', summary: 'Groups given group medals: { groups: list | null } (null = every finished group); journalled. Profile 1 only (§ 13.9)')]
    public function saveSeasonGroups(string $season, Request $request): JsonResponse
    {
        $body = json_decode($request->getContent(), true);
        if (!$this->service->seasonIsComputed($season)) {
            return $this->json(['error' => 'not_found'], Response::HTTP_NOT_FOUND);
        }
        if (!is_array($body) || !array_key_exists('groups', $body)) {
            return $this->invalid();
        }
        try {
            $this->groups->saveSelection($season, $body['groups'], $this->user());
        } catch (\InvalidArgumentException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        return $this->json($this->groups->groups($season));
    }

    #[Route('/seasons/{season}', name: 'admin_medals_season_delete', methods: ['DELETE'], requirements: ['season' => '\d{4}'])]
    #[OA\Delete(path: '/admin/medals/seasons/{season}', summary: 'Deletes every calculation of a season; it is not computed again until a full computation; profile 1 only')]
    public function deleteSeason(string $season): JsonResponse
    {
        if (!$this->service->seasonIsComputed($season)) {
            return $this->json(['error' => 'not_found'], Response::HTTP_NOT_FOUND);
        }
        $result = $this->service->deleteSeason($season, $this->user());
        $this->settings->journalSeason($this->user(), sprintf('Saison %s : calculs supprimés (%d matchs)', $season, $result['removed']));

        return $this->json($result);
    }

    private function thresholdsResponse(): JsonResponse
    {
        return $this->json(['thresholds' => $this->settings->thresholds(), 'overrides' => $this->settings->overrides()]);
    }

    private function user(): string
    {
        return $this->getUser()?->getUserIdentifier() ?? 'system';
    }

    #[Route('/stats', name: 'admin_medals_stat_kinds', methods: ['GET'])]
    #[OA\Get(path: '/admin/medals/stats', summary: 'Every active timeline statistic, with its surfaces')]
    public function statKinds(): JsonResponse
    {
        return $this->json(['kinds' => array_map(fn (string $code): array => [
            'code' => $code,
            'surfaces' => array_keys(array_filter(['app2' => $this->catalog->find($code)['published_app2'], 'app3' => $this->catalog->find($code)['published_app3']])),
        ], $this->stats->visibleKinds(MedalSurface::Admin))]);
    }

    #[Route('/stats/{kind}', name: 'admin_medals_stat', methods: ['GET'], requirements: ['kind' => self::ELEMENT_CODE])]
    #[OA\Get(path: '/admin/medals/stats/{kind}', summary: 'One timeline statistic over a season and a set of competitions (all active elements)')]
    public function stat(string $kind, Request $request): JsonResponse
    {
        $season = $this->season($request);
        $competitions = array_values(array_filter(explode(',', (string) $request->query->get('competitions', ''))));
        $limit = filter_var($request->query->get('limit', (string) self::DEFAULT_LIMIT), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_LIMIT]]);
        if ($season === false || $season === null || $competitions === [] || $limit === false
            || array_filter($competitions, static fn (string $c): bool => preg_match(self::CODE_PATTERN, $c) !== 1) !== []) {
            return $this->invalid();
        }
        $result = $this->stats->run($kind, new MedalScope($season, $competitions), MedalSurface::Admin, $limit);

        return $result === null ? $this->json(['error' => 'not_found'], Response::HTTP_NOT_FOUND) : $this->json($result);
    }

    #[Route('/games/{id}', name: 'admin_medals_game', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[OA\Get(path: '/admin/medals/games/{id}', summary: 'Medals and labels of a game (every active element)')]
    public function game(int $id): JsonResponse
    {
        return $this->json($this->reader->forGame($id, MedalSurface::Admin));
    }

    /** @return string|null|false null when absent, false when invalid */
    private function season(Request $request): string|null|false
    {
        $season = $request->query->get('season');
        if ($season === null || $season === '') {
            return null;
        }

        return preg_match(self::SEASON_PATTERN, (string) $season) === 1 ? (string) $season : false;
    }

    /** @return array<string, int> awards of a season by code (medals and labels) */
    private function awardCounts(string $season): array
    {
        $counts = array_map('intval', $this->connection->fetchAllKeyValue(
            'SELECT md.code, COUNT(*) FROM kp_match_medal md INNER JOIN kp_match_insight i ON (i.match_id = md.match_id) WHERE i.season = ? GROUP BY md.code',
            [$season],
        ));
        $counts += array_map('intval', $this->connection->fetchAllKeyValue('SELECT code, COUNT(*) FROM kp_group_medal WHERE season = ? GROUP BY code', [$season]));
        foreach ($this->connection->fetchFirstColumn("SELECT labels FROM kp_match_insight WHERE season = ? AND labels <> '[]'", [$season]) as $labels) {
            foreach (json_decode((string) $labels, true) as $label) {
                $counts[$label] = ($counts[$label] ?? 0) + 1;
            }
        }

        return $counts;
    }

    private function invalid(): JsonResponse
    {
        return $this->json(['error' => 'invalid_parameter'], Response::HTTP_BAD_REQUEST);
    }
}
