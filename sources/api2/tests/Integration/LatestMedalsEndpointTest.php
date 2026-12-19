<?php

namespace App\Tests\Integration;

use App\MatchMedals\MatchMedalService;
use Doctrine\DBAL\Connection;

/**
 * GET /medals/latest: the attributions published on app3, latest first, by weekend (FEATURE_MEDAL_SHARING.md § 9,
 * § 11.2), on the TSTMED fixtures. The games are moved to two weekends and a weekday:
 * 9462 Sun 6 May, 9461 Sat 5 May, 9465 Wed 2 May, 9463 Sat 28 April 2998.
 */
final class LatestMedalsEndpointTest extends ApiTestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = $this->beginWrites();
        static::getContainer()->get(MatchMedalService::class)->computeSeason('2998');
        foreach ([9462 => '2998-05-06', 9461 => '2998-05-05', 9465 => '2998-05-02', 9463 => '2998-04-28'] as $game => $date) {
            $this->db->executeStatement('UPDATE kp_match SET Date_match = ? WHERE Id = ?', [$date, $game]);
        }
    }

    public function testLatest01TheLatestWeekendComesFirstWithItsGamesCompetitionsAndTokens(): void
    {
        $latest = $this->getJson('/medals/latest?season=2998');

        self::assertSame('2998', $latest['season']);
        self::assertSame([9462, 9461, 9465, 9463], array_values(array_unique(array_column(array_column($latest['items'], 'game'), 'id'))));
        $first = $latest['items'][0];
        self::assertSame(['kind' => 'weekend', 'start' => '2998-05-05', 'end' => '2998-05-06'], $first['period']);
        self::assertSame(['MED', '2998', 'Médailles Test', 'Testville'], [$first['competition']['code'], $first['competition']['season'], $first['competition']['label'], $first['competition']['venue']]);
        self::assertArrayHasKey('event_id', $first['competition']);
        self::assertMatchesRegularExpression('/^[0-9A-Za-z]{8}$/', $first['share_token']);
        self::assertArrayHasKey('score_a', $first['game']);
        self::assertArrayHasKey('name_fr', $first['medal']);
        $weekday = array_values(array_filter($latest['items'], static fn (array $i): bool => $i['game']['id'] === 9465))[0];
        self::assertSame(['kind' => 'week', 'start' => '2998-04-30', 'end' => '2998-05-04'], $weekday['period'], 'a weekday game: its week, Monday to Friday');
    }

    public function testLatest01AHolderIsNamedWithItsTeamAndATeamWithItsLogo(): void
    {
        $items = $this->getJson('/medals/latest?season=2998')['items'];

        $player = $this->item($items, 9461, 'powerplay', 'player');
        self::assertSame(['player', 'Ana M.', 'Medal Oscar'], [$player['holder']['scope'], $player['holder']['display_name'], $player['holder']['team']['name']], 'no birth date: a minor');
        $team = $this->item($items, 9461, 'opener', 'team');
        self::assertSame('Medal Papa', $team['holder']['team']['name']);
        self::assertNotSame('', $team['holder']['team']['logo']);
    }

    public function testLatest02OnlyMedalsPublishedOnApp3OfPublishedGames(): void
    {
        $this->db->executeStatement("UPDATE kp_match SET Publication = 'N' WHERE Id = 9462");

        $items = $this->getJson('/medals/latest?season=2998')['items'];

        $codes = array_unique(array_column(array_column($items, 'medal'), 'code'));
        self::assertNotContains('game_winner', $codes, 'published on app2 only');
        self::assertNotContains('tiebreaker', $codes, 'published nowhere');
        self::assertContains('fair_play', $codes, 'published on app3');
        self::assertNotContains(9462, array_column(array_column($items, 'game'), 'id'));
    }

    public function testLatest03TheScopeAndRarityFilters(): void
    {
        $this->db->executeStatement("UPDATE kp_medal_season SET stars = '{\"opener\":{\"stars\":3,\"rate\":4.0}}' WHERE season = '2998'");

        $referees = $this->getJson('/medals/latest?season=2998&scope=referee')['items'];
        self::assertNotEmpty($referees);
        self::assertSame(['referee'], array_values(array_unique(array_column(array_column($referees, 'holder'), 'scope'))));
        $rare = $this->getJson('/medals/latest?season=2998&min_stars=3')['items'];
        self::assertSame(['opener'], array_values(array_unique(array_column(array_column($rare, 'medal'), 'code'))));
        self::assertSame(3, $rare[0]['medal']['stars']);
    }

    public function testWithinADayTheRarestComeFirst(): void
    {
        $this->db->executeStatement("UPDATE kp_medal_season SET stars = '{\"fair_play\":{\"stars\":5,\"rate\":0.1}}' WHERE season = '2998'");

        $items = $this->getJson('/medals/latest?season=2998')['items'];

        self::assertSame('fair_play', $items[0]['medal']['code']);
    }

    public function testOlderMedalsComeByPagesOfWeekends(): void
    {
        $page = $this->getJson('/medals/latest?season=2998&limit=1');
        self::assertSame([9462, 9461], array_values(array_unique(array_column(array_column($page['items'], 'game'), 'id'))));
        self::assertSame('2998-05-05', $page['next']);

        $page = $this->getJson('/medals/latest?season=2998&limit=1&before=2998-05-05');
        self::assertSame([9465], array_values(array_unique(array_column(array_column($page['items'], 'game'), 'id'))));
        self::assertSame('2998-04-30', $page['next']);

        $page = $this->getJson('/medals/latest?season=2998&limit=1&before=2998-04-30');
        self::assertSame([9463], array_values(array_unique(array_column(array_column($page['items'], 'game'), 'id'))));
        self::assertNull($page['next']);
    }

    public function testInvalidParametersAre400(): void
    {
        foreach (['season=29', 'scope=coach', 'min_stars=6', 'before=yesterday', 'limit=0', 'limit=13'] as $query) {
            $this->getJson("/medals/latest?$query", 400);
        }
    }

    public function testShare15NoLicenceNumberInTheList(): void
    {
        $body = (string) json_encode($this->getJson('/medals/latest?season=2998'));

        foreach (['9531', '9532', '9533', '9921', '9922'] as $licence) {
            self::assertStringNotContainsString($licence, $body);
        }
    }

    /** @param list<array<string, mixed>> $items */
    private function item(array $items, int $game, string $code, string $scope): array
    {
        $found = array_values(array_filter(
            $items,
            static fn (array $i): bool => $i['game']['id'] === $game && $i['medal']['code'] === $code && $i['holder']['scope'] === $scope,
        ));
        self::assertNotEmpty($found, "no $scope $code in game $game");

        return $found[0];
    }
}
