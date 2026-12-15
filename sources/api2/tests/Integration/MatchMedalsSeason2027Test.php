<?php

namespace App\Tests\Integration;

use App\MatchMedals\GroupMedalService;
use App\MatchMedals\MatchMedalService;
use App\MatchMedals\MedalSettings;
use Doctrine\DBAL\Connection;

/**
 * Season 2027 of the match medals (FEATURE_MATCH_MEDALS.md § 13): « Esprit sportif », group medals, rarity stars,
 * collection — on the TSTMED fixtures (group TSTMED, 2998: Medal Oscar 161 against Medal Papa 162, game 9464 not
 * validated), in a rolled-back transaction.
 */
final class MatchMedalsSeason2027Test extends ApiTestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = $this->beginWrites();
        $this->db->executeStatement("UPDATE kp_medal_catalog SET published_app2 = 1, published_app3 = 1 WHERE code IN ('big_win', 'group_fair_play', 'group_unbeaten', 'group_wall', 'medals_collection')");
    }

    public function testMed89TheCatalogGivesTheSportSpiritCompetitionsStarsAndWithheldMedals(): void
    {
        $this->medals()->computeSeason('2998');
        $catalog = $this->getJson('/medals/catalog?season=2998');

        self::assertSame(['N15', 'N15A', 'N18', 'N18A', 'N21', 'CF15', 'UNSS', 'N2D'], $catalog['sport_spirit']['competitions']);
        self::assertContains('big_win', $catalog['sport_spirit']['withheld']);
        self::assertStringStartsWith('Compétition Esprit sportif : pas de médaille Grande série, Série record, Quadruplé', $catalog['sport_spirit']['explanation_fr']);
        self::assertStringContainsString('ni Large victoire', $catalog['sport_spirit']['explanation_fr']);
        $items = array_column($catalog['items'], null, 'code');
        self::assertTrue($items['big_win']['sport_spirit_withheld']);
        self::assertFalse($items['clean_sheet']['sport_spirit_withheld'], 'Cage inviolée stays (Q16)');
        self::assertArrayHasKey('stars', $items['clean_sheet']);
        self::assertArrayHasKey('rate', $items['clean_sheet']);
    }

    public function testMed90APerimeterIsSportSpiritWhenAllItsCompetitionsAreInTheList(): void
    {
        $this->sportSpirit(['MED']);

        self::assertTrue($this->getJson('/game-sheet/9461')['medals']['sport_spirit']);
        self::assertTrue($this->getJson('/competition/2998/MED/stats/medals_players')['summary']['sport_spirit']);
        self::assertTrue($this->getJson('/competition/2998/MED/team/9361/medals')['sport_spirit']);

        $this->sportSpirit(['N15']);
        self::assertFalse($this->getJson('/game-sheet/9461')['medals']['sport_spirit']);
        self::assertFalse($this->getJson('/competition/2998/MED/stats/medals_players')['summary']['sport_spirit']);
    }

    public function testMed92And93GroupMedalsAreGivenForFinishedGroupsOnly(): void
    {
        $this->medals()->computeSeason('2998');
        $groups = static::getContainer()->get(GroupMedalService::class);

        $groups->computeSeason('2998');
        self::assertSame(0, (int) $this->db->fetchOne("SELECT COUNT(*) FROM kp_group_medal WHERE group_code = 'TSTMED'"), 'game 9464 is not validated');

        $this->db->executeStatement("UPDATE kp_match SET Validation = 'O' WHERE Id = 9464");
        $this->medals()->refreshGame(9464);
        $groups->computeSeason('2998');
        $groups->computeSeason('2998');

        // Oscar: 5 wins, no card, 3 clean sheets (9463, 9464, 9465); Papa: a yellow card and 5 defeats
        self::assertSame(
            [['161', 'group_fair_play', '5'], ['161', 'group_unbeaten', '5'], ['161', 'group_wall', '5']],
            array_map(static fn (array $r): array => array_map('strval', array_values($r)), $this->db->fetchAllAssociative("SELECT team_number, code, games_count FROM kp_group_medal WHERE group_code = 'TSTMED' ORDER BY team_number, code")),
            'computed twice: replaced, no duplicate',
        );
    }

    public function testMed92GroupMedalsNeedEnoughGames(): void
    {
        $this->db->executeStatement("UPDATE kp_match SET Validation = 'O' WHERE Id = 9464");
        $this->medals()->computeSeason('2998');
        static::getContainer()->get(MedalSettings::class)->saveThresholds(['groupMinGames' => 6], 'test');
        $this->medals()->computeSeason('2998');

        static::getContainer()->get(GroupMedalService::class)->computeSeason('2998');

        self::assertSame(0, (int) $this->db->fetchOne("SELECT COUNT(*) FROM kp_group_medal WHERE group_code = 'TSTMED'"));
    }

    public function testMed94TheAdminComputesGroupMedalsAndTheTeamPagesShowThem(): void
    {
        $this->db->executeStatement("UPDATE kp_match SET Validation = 'O' WHERE Id = 9464");
        $this->medals()->computeSeason('2998');

        $this->requestAs('TADMIN', 'POST', '/admin/medals/seasons/2998/groups', expectedStatus: 403);
        $result = $this->requestAs('TSUPER', 'POST', '/admin/medals/seasons/2998/groups');

        self::assertGreaterThanOrEqual(1, $result['groups']);
        self::assertSame(3, $result['medals']);
        self::assertStringContainsString('médailles de groupe', (string) $this->db->fetchOne("SELECT Journal FROM kp_journal WHERE Actions = 'Seuils médailles' ORDER BY Id DESC LIMIT 1"));
        $app2 = array_column($this->getJson('/group/2998/TSTMED/team/9361/medals')['team'], 'count', 'code');
        self::assertSame(1, $app2['group_fair_play'] ?? null);
        $app3 = array_column($this->getJson('/team/161/medals?season=2998')['medals'], null, 'code');
        self::assertSame([1, []], [$app3['group_wall']['count'], $app3['group_wall']['games']]);
        self::assertSame(3, $this->requestAs('TSUPER', 'GET', '/admin/medals/seasons')['seasons'][0]['group_medals'] ?? null);

        $this->requestAs('TSUPER', 'DELETE', '/admin/medals/seasons/2998');
        self::assertSame(0, (int) $this->db->fetchOne("SELECT COUNT(*) FROM kp_group_medal WHERE season = '2998'"));
    }

    public function testMed95StarsAreMeasuredOnThePreviousSeasonsAndSyncDoesNotChangeThem(): void
    {
        $this->db->executeStatement("UPDATE kp_competition SET Code_niveau = 'NAT' WHERE Code = 'MED' AND Code_saison = '2998'");
        $before = (int) $this->db->fetchOne("SELECT COUNT(*) FROM kp_match_insight WHERE season = '2998'");

        $this->medals()->computeSeason('2999');

        $season = $this->db->fetchAssociative("SELECT stars, stars_source FROM kp_medal_season WHERE season = '2999'");
        self::assertSame('2998', $season['stars_source'], 'the 2996 national games are not published: not eligible');
        $stars = json_decode((string) $season['stars'], true);
        self::assertSame(['stars' => 5, 'rate' => 0], $stars['comeback'] ?? null, 'never awarded: legendary');
        self::assertContains($stars['opener']['stars'] ?? null, [1, 2], 'about half of the team-games open the score');
        self::assertArrayNotHasKey('goal_fest', $stars, 'decided at reading: no stars');
        self::assertArrayNotHasKey('medals_teams', $stars, 'a statistic has no stars');
        self::assertSame($before, (int) $this->db->fetchOne("SELECT COUNT(*) FROM kp_match_insight WHERE season = '2998'"), 'nothing written for the seasons measured');

        $this->db->executeStatement("UPDATE kp_medal_season SET stars = '{\"opener\":{\"stars\":3,\"rate\":5}}' WHERE season = '2999'");
        $this->medals()->sync();
        self::assertSame('{"opener":{"stars":3,"rate":5}}', $this->db->fetchOne("SELECT stars FROM kp_medal_season WHERE season = '2999'"));

        $items = array_column($this->getJson('/medals/catalog?season=2999')['items'], null, 'code');
        self::assertSame([3, 5], [$items['opener']['stars'], $items['opener']['rate']]);
        self::assertNull($items['clean_sheet']['stars']);
    }

    public function testMed99TheCollectionCountsDifferentMedalsOutOfTheExistingOnes(): void
    {
        $this->medals()->computeSeason('2998');

        $rows = $this->requestAs('TSUPER', 'GET', '/admin/medals/stats/medals_collection?season=2998&competitions=MED')['rows'];
        $oscar = array_values(array_filter($rows, static fn (array $r): bool => $r['team']['label'] === 'Medal Oscar'))[0];
        $codes = $this->db->fetchFirstColumn("SELECT DISTINCT md.code FROM kp_match_medal md INNER JOIN kp_medal_catalog c ON (c.code = md.code) WHERE md.team_id = 9361 AND md.scope <> 'referee' AND c.status = 'active' AND c.type = 'medal'");

        self::assertSame(count($codes), $oscar['collected']);
        self::assertEqualsCanonicalizing($codes, array_keys($oscar['medals']), 'each collected medal, with the times it was won');
        self::assertGreaterThanOrEqual(1, min($oscar['medals']));
        self::assertSame((int) $this->db->fetchOne("SELECT COUNT(*) FROM kp_medal_catalog WHERE type = 'medal' AND status = 'active' AND scopes REGEXP '[TP]'"), $oscar['available']);

        $this->sportSpirit(['MED']);
        $spirit = $this->requestAs('TSUPER', 'GET', '/admin/medals/stats/medals_collection?season=2998&competitions=MED')['rows'];
        self::assertSame($oscar['available'] - 6, $spirit[0]['available'], 'the six withheld medals do not exist there');
    }

    /** @param list<string> $competitions */
    private function sportSpirit(array $competitions): void
    {
        static::getContainer()->get(MedalSettings::class)->saveThresholds(['sportSpiritCompetitions' => $competitions], 'test');
        $this->medals()->computeSeason('2998');
    }

    private function medals(): MatchMedalService
    {
        return static::getContainer()->get(MatchMedalService::class);
    }
}
