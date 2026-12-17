<?php

namespace App\Controller;

use App\Http\UnicodeJsonResponse;
use App\MatchMedals\Card\MedalCardFormat;
use App\MatchMedals\Card\MedalCards;
use App\MatchMedals\Card\MedalCardText;
use App\MatchMedals\Catalog\MedalCatalog;
use App\MatchMedals\Catalog\MedalSurface;
use App\MatchMedals\MatchMedalReader;
use App\MatchMedals\Share\LatestMedalsReader;
use App\MatchMedals\Share\MedalShareReader;
use App\PublicResults\Scope\CompetitionScope;
use App\PublicResults\Scope\EventScopeFactory;
use App\PublicResults\Scope\GroupScope;
use App\PublicResults\Scope\ResultsScope;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Public, read-only endpoints of the match medals (FEATURE_MATCH_MEDALS.md § 6.4). No licence number. Each operation
 * carries its own OpenAPI tag: a class-level tag would clash with the app2 ones (swagger-php "Multiple definitions").
 */
final class PublicMedalsController extends AbstractController
{
    private const DOC_TAG = '7. Site public';
    private const MAX_AGE = 300;
    private const SEASON_PATTERN = '/^\d{4}$/';
    private const DATE_PATTERN = '/^\d{4}-\d{2}-\d{2}$/';
    private const MAX_STARS = 5;
    private const MAX_PERIODS = 12;
    /** An image never changes under its URL for a day: a recalculation changes the cached file, not the URL (§ 11.3) */
    private const IMAGE_MAX_AGE = 86400;
    private const DEFAULT_LANG = 'fr';
    private const DEFAULT_ORIGIN = 'app3';

    public function __construct(
        private readonly MedalCatalog $catalog,
        private readonly MatchMedalReader $medals,
        private readonly MedalShareReader $shares,
        private readonly LatestMedalsReader $latest,
        private readonly MedalCards $cards,
    ) {
    }

    #[Route('/medals/catalog', name: 'public_medals_catalog', methods: ['GET'])]
    #[OA\Get(
        path: '/medals/catalog',
        summary: 'Published medals, labels and statistics, with their explanation rendered with the thresholds of a season',
        tags: [self::DOC_TAG],
        parameters: [
            new OA\Parameter(name: 'surface', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['public', 'app2', 'app3'], default: 'public')),
            new OA\Parameter(name: 'season', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: '2026')),
        ],
    )]
    public function catalog(Request $request): JsonResponse
    {
        $surface = MedalSurface::fromPublicParameter($request->query->get('surface'), MedalSurface::Public);
        $seasons = $this->catalog->computedSeasons();
        $season = $request->query->get('season', $seasons[0] ?? null);
        if ($surface === null || ($season !== null && preg_match(self::SEASON_PATTERN, (string) $season) !== 1)) {
            return new UnicodeJsonResponse(['error' => 'invalid_parameter'], 400);
        }
        $thresholds = $this->catalog->thresholdsOf($season);
        $stars = $this->catalog->starsOf($season);
        $withheld = $this->catalog->sportSpiritWithheld($season);

        return $this->cached([
            'season' => $season,
            'seasons' => $seasons,
            'sport_spirit' => $this->catalog->sportSpirit($thresholds, $withheld),
            'items' => array_map(fn (array $row): array => [
                ...$this->catalog->present($row, $thresholds, $stars, $withheld),
                'surfaces' => array_keys(array_filter(['app2' => $row['published_app2'], 'app3' => $row['published_app3']])),
            ], $this->catalog->visible($surface)),
        ]);
    }

    #[Route('/team/{number}/medals', name: 'public_team_medals', methods: ['GET'], requirements: ['number' => '\d{1,6}'])]
    #[OA\Get(
        path: '/team/{number}/medals',
        summary: 'Medals of a team over a season, published on app3, with the games concerned',
        tags: [self::DOC_TAG],
        parameters: [new OA\Parameter(name: 'season', in: 'query', required: true, schema: new OA\Schema(type: 'string', example: '2026'))],
    )]
    public function teamMedals(int $number, Request $request): JsonResponse
    {
        $season = (string) $request->query->get('season', '');
        if (preg_match(self::SEASON_PATTERN, $season) !== 1) {
            return new UnicodeJsonResponse(['error' => 'invalid_parameter'], 400);
        }

        return $this->cached(['season' => $season, 'medals' => $this->medals->teamSeason($number, $season, MedalSurface::App3)]);
    }

    #[Route('/event/{eventId}/team/{teamId}/medals', name: 'public_event_team_medals', methods: ['GET'], requirements: ['eventId' => '\d{1,6}', 'teamId' => '\d{1,9}'])]
    #[OA\Get(
        path: '/event/{eventId}/team/{teamId}/medals',
        summary: 'Medals of a team and of its players over an event (an id from 3000 is a gameday), published on app2',
        tags: ['2. App2 - Public'],
    )]
    public function eventTeamMedals(int $eventId, int $teamId): JsonResponse
    {
        return $this->scopedTeamMedals(EventScopeFactory::fromEventId($eventId), $teamId);
    }

    #[Route('/group/{season}/{groupCode}/team/{teamId}/medals', name: 'public_group_team_medals', methods: ['GET'], requirements: ['season' => '\d{4}', 'groupCode' => '[A-Za-z0-9_-]{1,20}', 'teamId' => '\d{1,9}'])]
    #[OA\Get(
        path: '/group/{season}/{groupCode}/team/{teamId}/medals',
        summary: 'Medals of a team and of its players over a group and a season, published on app2',
        tags: ['2. App2 - Public'],
    )]
    public function groupTeamMedals(string $season, string $groupCode, int $teamId): JsonResponse
    {
        return $this->scopedTeamMedals(new GroupScope($season, $groupCode), $teamId);
    }

    #[Route('/competition/{season}/{code}/team/{teamId}/medals', name: 'public_competition_team_medals', methods: ['GET'], requirements: ['season' => '\d{4}', 'code' => '[A-Za-z0-9_-]{1,20}', 'teamId' => '\d{1,9}'])]
    #[OA\Get(
        path: '/competition/{season}/{code}/team/{teamId}/medals',
        summary: 'Medals of a team and of its players over one competition, published on app2',
        tags: ['2. App2 - Public'],
    )]
    public function competitionTeamMedals(string $season, string $code, int $teamId): JsonResponse
    {
        return $this->scopedTeamMedals(new CompetitionScope($season, $code), $teamId);
    }

    #[Route('/medals/shares/{token}', name: 'public_medal_share', methods: ['GET'], requirements: ['token' => '[0-9A-Za-z]{1,16}'])]
    #[OA\Get(
        path: '/medals/shares/{token}',
        summary: 'One shared attribution (FEATURE_MEDAL_SHARING.md § 7): the medal, its holder and the game; available=false once withdrawn or unpublished',
        tags: [self::DOC_TAG],
    )]
    public function share(string $token): JsonResponse
    {
        $share = $this->shares->forToken($token);

        return $share === null ? new UnicodeJsonResponse(['error' => 'not_found'], 404) : $this->cached($share);
    }

    #[Route('/medals/latest', name: 'public_medals_latest', methods: ['GET'])]
    #[OA\Get(
        path: '/medals/latest',
        summary: 'Attributions published on app3 over a season, latest first, by pages of weekends (FEATURE_MEDAL_SHARING.md § 9)',
        tags: [self::DOC_TAG],
        parameters: [
            new OA\Parameter(name: 'season', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: '2027')),
            new OA\Parameter(name: 'scope', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['player', 'team', 'referee'])),
            new OA\Parameter(name: 'min_stars', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 0, maximum: 5, default: 0)),
            new OA\Parameter(name: 'before', in: 'query', required: false, description: 'Cursor: the `next` of the previous page', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'limit', in: 'query', required: false, description: 'Number of weekends', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 12, default: 4)),
        ],
    )]
    public function latestMedals(Request $request): JsonResponse
    {
        $query = $request->query;
        $seasons = $this->latest->seasons();
        $season = (string) $query->get('season', $seasons[0] ?? '');
        $scope = $query->get('scope') ?: null;
        $minStars = filter_var($query->get('min_stars', '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => self::MAX_STARS]]);
        $before = $query->get('before') ?: null;
        $limit = filter_var($query->get('limit', (string) LatestMedalsReader::DEFAULT_PERIODS), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_PERIODS]]);
        if (($season !== '' && preg_match(self::SEASON_PATTERN, $season) !== 1) || ($scope !== null && !in_array($scope, LatestMedalsReader::SCOPES, true))
            || $minStars === false || $limit === false || ($before !== null && !self::isDate((string) $before))) {
            return new UnicodeJsonResponse(['error' => 'invalid_parameter'], 400);
        }
        $page = $season === '' ? ['items' => [], 'next' => null] : $this->latest->latest($season, $scope, $minStars, $before, $limit);

        return $this->cached(['season' => $season === '' ? null : $season, 'seasons' => $seasons, ...$page]);
    }

    #[Route('/medals/cards/{token}/{format}.jpg', name: 'public_medal_card', methods: ['GET'], requirements: ['token' => '[0-9A-Za-z]{1,16}', 'format' => '[a-z]{1,10}'])]
    #[OA\Get(
        path: '/medals/cards/{token}/{format}.jpg',
        summary: 'Image card of a shared attribution (FEATURE_MEDAL_SHARING.md § 4); a 302 to the fallback image of the medal when it cannot be rendered in time',
        tags: [self::DOC_TAG],
        parameters: [
            new OA\Parameter(name: 'format', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['square', 'story', 'og'])),
            new OA\Parameter(name: 'lang', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: MedalCardText::LANGUAGES, default: self::DEFAULT_LANG)),
            new OA\Parameter(name: 'from', in: 'query', required: false, description: 'Origin of the share, carried by the QR code', schema: new OA\Schema(type: 'string', enum: MedalCardText::ORIGINS, default: self::DEFAULT_ORIGIN)),
        ],
    )]
    public function card(string $token, string $format, Request $request): Response
    {
        $cardFormat = MedalCardFormat::tryFrom($format);
        if ($cardFormat === null) {
            return new UnicodeJsonResponse(['error' => 'not_found'], 404);
        }
        $lang = (string) $request->query->get('lang', self::DEFAULT_LANG);
        $origin = (string) $request->query->get('from', self::DEFAULT_ORIGIN);
        if (!in_array($lang, MedalCardText::LANGUAGES, true) || !in_array($origin, MedalCardText::ORIGINS, true)) {
            return new UnicodeJsonResponse(['error' => 'invalid_parameter'], 400);
        }
        $result = $this->cards->card($token, $cardFormat, $lang, $origin, $request->getClientIp());
        if ($result->jpeg !== null) {
            return $this->image($result->jpeg);
        }
        if ($result->fallbackCode === null) {
            return new UnicodeJsonResponse(['error' => 'not_found'], 404);
        }

        // relative: the /api2 prefix is stripped by Traefik, an absolute path would miss it
        return new RedirectResponse(sprintf('../../fallback/%s/%s.jpg?lang=%s', $result->fallbackCode, $cardFormat->value, $lang), 302);
    }

    #[Route('/medals/fallback/{code}/{format}.jpg', name: 'public_medal_fallback', methods: ['GET'], requirements: ['code' => '[a-z0-9_]{1,40}', 'format' => '[a-z]{1,10}'])]
    #[OA\Get(
        path: '/medals/fallback/{code}/{format}.jpg',
        summary: 'Generic image of a published medal, without holder (FEATURE_MEDAL_SHARING.md § 11.4)',
        tags: [self::DOC_TAG],
        parameters: [
            new OA\Parameter(name: 'format', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['square', 'story', 'og'])),
            new OA\Parameter(name: 'lang', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: MedalCardText::LANGUAGES, default: self::DEFAULT_LANG)),
        ],
    )]
    public function fallback(string $code, string $format, Request $request): Response
    {
        $cardFormat = MedalCardFormat::tryFrom($format);
        $lang = (string) $request->query->get('lang', self::DEFAULT_LANG);
        if (!in_array($lang, MedalCardText::LANGUAGES, true)) {
            return new UnicodeJsonResponse(['error' => 'invalid_parameter'], 400);
        }
        $jpeg = $cardFormat === null ? null : $this->cards->fallback($code, $cardFormat, $lang);

        return $jpeg === null ? new UnicodeJsonResponse(['error' => 'not_found'], 404) : $this->image($jpeg);
    }

    private function image(string $jpeg): Response
    {
        $response = new Response($jpeg, 200, ['Content-Type' => 'image/jpeg']);
        $response->setPublic();
        $response->setMaxAge(self::IMAGE_MAX_AGE);

        return $response;
    }

    private static function isDate(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return preg_match(self::DATE_PATTERN, $value) === 1 && $date !== false && $date->format('Y-m-d') === $value;
    }

    private function scopedTeamMedals(ResultsScope $scope, int $teamId): JsonResponse
    {
        $medals = $this->medals->teamInScope($scope, $teamId, MedalSurface::App2);

        return $medals === null ? new UnicodeJsonResponse(['error' => 'not_found'], 404) : $this->cached($medals);
    }

    private function cached(array $data): JsonResponse
    {
        $response = new UnicodeJsonResponse($data);
        $response->setPublic();
        $response->setMaxAge(self::MAX_AGE);

        return $response;
    }
}
