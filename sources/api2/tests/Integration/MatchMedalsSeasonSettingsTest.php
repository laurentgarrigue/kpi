<?php

namespace App\Tests\Integration;

use App\MatchMedals\MatchMedalService;
use App\MatchMedals\MedalSettings;
use Doctrine\DBAL\Connection;

/**
 * Settings of a season (FEATURE_MATCH_MEDALS.md § 13.9): stars replaced by the admin, medals withheld in « Esprit
 * sportif » competitions, groups of the group medals — on the TSTMED fixtures (2998, game 9464 not validated, game
 * 9463 won 3-0), in a rolled-back transaction.
 */
final class MatchMedalsSeasonSettingsTest extends ApiTestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = $this->beginWrites();
    }

    public function testMed100TheAdminReplacesTheMeasuredStarsOfAMedal(): void
    {
        $this->medals()->computeSeason('2998');
        $this->db->executeStatement("UPDATE kp_medal_season SET stars = '{\"hat_trick\":{\"stars\":1,\"rate\":25.3}}' WHERE season = '2998'");
        $this->db->executeStatement("UPDATE kp_medal_catalog SET published_app3 = 1 WHERE code = 'hat_trick'");

        $this->requestAs('TADMIN', 'PATCH', '/admin/medals/seasons/2998/elements/hat_trick', ['stars' => 3], 403);
        $this->requestAs('TSUPER', 'PATCH', '/admin/medals/seasons/2998/elements/hat_trick', ['stars' => 3]);

        $public = array_column($this->getJson('/medals/catalog?season=2998')['items'], null, 'code')['hat_trick'];
        self::assertSame([3, 25.3], [$public['stars'], $public['rate']]);
        $admin = $this->adminItem('hat_trick');
        self::assertSame([3, 1, true], [$admin['stars'], $admin['stars_measured'], $admin['stars_manual']]);
        self::assertStringContainsString('hat_trick', (string) $this->db->fetchOne("SELECT Journal FROM kp_journal WHERE Actions = 'Seuils médailles' ORDER BY Id DESC LIMIT 1"));

        $this->requestAs('TSUPER', 'PATCH', '/admin/medals/seasons/2998/elements/hat_trick', ['stars' => null]);
        self::assertSame([1, false], [$this->adminItem('hat_trick')['stars'], $this->adminItem('hat_trick')['stars_manual']]);

        foreach ([0, 6, '3'] as $invalid) {
            $this->requestAs('TSUPER', 'PATCH', '/admin/medals/seasons/2998/elements/hat_trick', ['stars' => $invalid], 400);
        }
        $this->requestAs('TSUPER', 'PATCH', '/admin/medals/seasons/2998/elements/medals_teams', ['stars' => 3], 400);
        $this->requestAs('TSUPER', 'PATCH', '/admin/medals/seasons/2998/elements/nope', ['stars' => 3], 404);
    }

    public function testMed101AMedalWithheldInSportSpiritIsSetPerSeasonAndAppliedAtTheNextComputation(): void
    {
        static::getContainer()->get(MedalSettings::class)->saveThresholds(['bigWinMargin' => 3, 'sportSpiritCompetitions' => ['MED']], 'test');
        $this->medals()->computeSeason('2998');
        self::assertTrue($this->adminItem('big_win')['sport_spirit_withheld'], 'the list of the file');
        self::assertFalse($this->adminItem('clean_sheet')['sport_spirit_withheld']);
        self::assertSame(0, $this->bigWins());

        $this->requestAs('TADMIN', 'PATCH', '/admin/medals/seasons/2998/elements/big_win', ['sport_spirit_withheld' => false], 403);
        $this->requestAs('TSUPER', 'PATCH', '/admin/medals/seasons/2998/elements/big_win', ['sport_spirit_withheld' => false]);

        self::assertFalse($this->adminItem('big_win')['sport_spirit_withheld'], 'the setting of the season');
        self::assertTrue($this->season2998()['sport_spirit_differs']);
        $public = $this->getJson('/medals/catalog?season=2998');
        self::assertContains('big_win', $public['sport_spirit']['withheld'], 'what the awards say until the season is computed again');
        self::assertSame(0, $this->bigWins());

        $this->medals()->computeSeason('2998');

        self::assertFalse($this->season2998()['sport_spirit_differs']);
        self::assertNotContains('big_win', $this->getJson('/medals/catalog?season=2998')['sport_spirit']['withheld']);
        self::assertSame(1, $this->bigWins(), '9463, 3-0');

        $this->requestAs('TSUPER', 'PATCH', '/admin/medals/seasons/2998/elements/thriller', ['sport_spirit_withheld' => true], 400);
        $this->requestAs('TSUPER', 'PATCH', '/admin/medals/seasons/2998/elements/big_win', ['sport_spirit_withheld' => 'yes'], 400);
        $this->requestAs('TSUPER', 'PATCH', '/admin/medals/seasons/2998/elements/big_win', ['sport_spirit_withheld' => null]);
        self::assertTrue($this->adminItem('big_win')['sport_spirit_withheld'], 'back to the file');
    }

    public function testMed102TheGroupsOfASeasonAreListedWithTheFinishedOnesSelectedByDefault(): void
    {
        $this->requestAs('TSUPER', 'GET', '/admin/medals/seasons/2998/groups', expectedStatus: 404);
        $this->db->executeStatement("UPDATE kp_match SET Validation = 'O' WHERE Id = 9464");
        $this->medals()->computeSeason('2998');

        $list = $this->requestAs('TSUPER', 'GET', '/admin/medals/seasons/2998/groups');

        self::assertNull($list['selection']);
        $groups = array_column($list['groups'], null, 'code');
        self::assertSame(['code' => 'TSTMED', 'label' => 'Groupe Médailles', 'level' => 'NAT', 'finished' => true, 'selected' => true], $groups['TSTMED']);
        self::assertSame([false, false], [$groups['TSTRES']['finished'], $groups['TSTRES']['selected']]);

        $this->requestAs('TADMIN', 'PUT', '/admin/medals/seasons/2998/groups/selection', ['groups' => ['TSTRES']], 403);
        $this->requestAs('TSUPER', 'PUT', '/admin/medals/seasons/2998/groups/selection', ['groups' => ['NOPE']], 400);
        $this->requestAs('TSUPER', 'PUT', '/admin/medals/seasons/2998/groups/selection', ['groups' => 'TSTRES'], 400);
        $saved = $this->requestAs('TSUPER', 'PUT', '/admin/medals/seasons/2998/groups/selection', ['groups' => ['TSTRES']]);

        self::assertSame(['TSTRES'], $saved['selection']);
        $groups = array_column($saved['groups'], 'selected', 'code');
        self::assertSame([false, true], [$groups['TSTMED'], $groups['TSTRES']]);
    }

    public function testMed103OnlyTheSelectedFinishedGroupsReceiveGroupMedals(): void
    {
        $this->db->executeStatement("UPDATE kp_match SET Validation = 'O' WHERE Id = 9464");
        $this->medals()->computeSeason('2998');

        $this->requestAs('TSUPER', 'PUT', '/admin/medals/seasons/2998/groups/selection', ['groups' => ['TSTRES']]);
        self::assertSame(['groups' => 0, 'medals' => 0], $this->requestAs('TSUPER', 'POST', '/admin/medals/seasons/2998/groups'));

        $this->requestAs('TSUPER', 'PUT', '/admin/medals/seasons/2998/groups/selection', ['groups' => ['TSTMED', 'TSTRES']]);
        self::assertSame(['groups' => 1, 'medals' => 3], $this->requestAs('TSUPER', 'POST', '/admin/medals/seasons/2998/groups'));

        $this->requestAs('TSUPER', 'PUT', '/admin/medals/seasons/2998/groups/selection', ['groups' => null]);
        self::assertSame(['groups' => 1, 'medals' => 3], $this->requestAs('TSUPER', 'POST', '/admin/medals/seasons/2998/groups'));
    }

    /** @return array<string, mixed> */
    public function testMed111TheReliabilityOfTheEntryIsGivenPerCompetitionAndMed110ADeclaredCompetitionLosesItsTimeline(): void
    {
        $this->medals()->computeSeason('2998');
        $this->requestAs('TSUPER', 'GET', '/admin/medals/seasons/2997/reliability', expectedStatus: 404);
        $med = $this->requestAs('TSUPER', 'GET', '/admin/medals/seasons/2998/reliability')['competitions'][0];
        self::assertSame(
            ['code' => 'MED', 'label' => 'Médailles Test', 'games' => 4, 'reliable' => 3, 'unreliable_percent' => 25, 'issues' => ['untimed' => 1], 'listed' => false, 'applied' => false],
            $med,
        );

        $this->requestAs('TSUPER', 'PUT', '/admin/medals/thresholds', ['changes' => ['untimedCompetitions' => ['MED']]]);
        $listed = $this->requestAs('TSUPER', 'GET', '/admin/medals/seasons/2998/reliability')['competitions'][0];
        self::assertSame([true, false], [$listed['listed'], $listed['applied']], 'declared, not yet applied');
        self::assertTrue($this->season2998()['differs']);

        $this->medals()->computeSeason('2998');

        $applied = $this->requestAs('TSUPER', 'GET', '/admin/medals/seasons/2998/reliability')['competitions'][0];
        self::assertSame([0, 100, ['untimed_competition' => 4], true], [$applied['reliable'], $applied['unreliable_percent'], $applied['issues'], $applied['applied']]);
        self::assertSame(0, (int) $this->db->fetchOne("SELECT COUNT(*) FROM kp_match_medal WHERE match_id = 9461 AND code IN ('opener', 'powerplay')"), 'no timeline medal');
        self::assertGreaterThan(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM kp_match_medal WHERE match_id = 9463'), 'score medals stay');
    }

    private function adminItem(string $code): array
    {
        return array_column($this->requestAs('TSUPER', 'GET', '/admin/medals/catalog?season=2998')['items'], null, 'code')[$code];
    }

    /** @return array<string, mixed> */
    private function season2998(): array
    {
        return array_column($this->requestAs('TSUPER', 'GET', '/admin/medals/seasons')['seasons'], null, 'season')['2998'];
    }

    private function bigWins(): int
    {
        return (int) $this->db->fetchOne("SELECT COUNT(*) FROM kp_match_medal WHERE code = 'big_win' AND match_id = 9463");
    }

    private function medals(): MatchMedalService
    {
        return static::getContainer()->get(MatchMedalService::class);
    }
}
