<?php

namespace App\Tests\Integration;

use App\MatchMedals\MatchMedalService;
use App\MatchMedals\Share\MedalShareRegistry;
use Doctrine\DBAL\Connection;

/**
 * Tokens of the attributions (FEATURE_MEDAL_SHARING.md § 2, § 11.1) on the TSTMED fixtures (season 2998).
 * Every test writes inside a rolled-back transaction.
 */
final class MedalShareRegistryTest extends ApiTestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = $this->beginWrites();
    }

    public function testComputingASeasonGivesEveryAttributionAToken(): void
    {
        $this->medals()->computeSeason('2998');

        self::assertGreaterThan(0, $this->medalCount());
        self::assertSame($this->medalCount(), (int) $this->db->fetchOne(
            'SELECT COUNT(*) FROM ('.MedalShareRegistry::KEYED_MEDALS_SQL.') k INNER JOIN kp_medal_share s ON (s.natural_key = k.natural_key)
            WHERE k.match_id IN (SELECT match_id FROM kp_match_insight WHERE season = ?)',
            ['2998'],
        ));
    }

    public function testTheNaturalKeyNamesTheGameTheMedalTheScopeTheHolderAndTheRank(): void
    {
        $this->medals()->computeSeason('2998');

        $keys = $this->db->fetchFirstColumn('SELECT natural_key FROM kp_medal_share WHERE match_id = 9461 ORDER BY natural_key');
        self::assertContains('9461-opener-t-B-1', $keys, 'a team: its side');
        self::assertContains('9461-ref_thriller-r-9921-1', $keys, 'a referee: the licence number, never shown');
        self::assertCount(1, preg_grep('/^9461-opener-p-\d+-1$/', $keys), 'a player: the licence number of the scorer');
    }

    public function testShare11ARecalculationKeepsTheTokens(): void
    {
        $this->medals()->computeSeason('2998');
        $before = $this->tokens();

        $this->medals()->computeSeason('2998');

        self::assertSame($before, $this->tokens());
    }

    public function testTwoIdenticalAttributionsOfAGameAreRankedInTheOrderOfTheSheet(): void
    {
        $this->medals()->computeSeason('2998');
        $this->db->executeStatement(
            "INSERT INTO kp_match_medal (match_id, code, scope, team_side, team_id, person_matric)
            SELECT match_id, code, scope, team_side, team_id, person_matric FROM kp_match_medal
            WHERE match_id = 9461 AND code = 'opener' AND scope = 'team'",
        );

        $this->registry()->registerGame(9461);

        self::assertSame(
            ['9461-opener-t-B-1', '9461-opener-t-B-2'],
            $this->db->fetchFirstColumn("SELECT natural_key FROM kp_medal_share WHERE natural_key LIKE '9461-opener-t-%' ORDER BY natural_key"),
        );
    }

    public function testShare12AWithdrawnAttributionKeepsItsTokenAndIsNoLongerAvailable(): void
    {
        $this->medals()->computeSeason('2998');
        $token = (string) $this->db->fetchOne("SELECT token FROM kp_medal_share WHERE natural_key = '9461-opener-t-B-1'");
        self::assertTrue($this->registry()->resolve($token)?->available);

        $this->db->executeStatement("UPDATE kp_match SET Validation = 'N' WHERE Id = 9461");
        $this->medals()->sync();

        $share = $this->registry()->resolve($token);
        self::assertNotNull($share, 'a shared link must always answer');
        self::assertFalse($share->available);
        self::assertSame(9461, $share->gameId);
        self::assertSame('opener', $share->code);
    }

    public function testAResolvedTokenGivesTheAttribution(): void
    {
        $this->medals()->computeSeason('2998');
        $token = (string) $this->db->fetchOne("SELECT token FROM kp_medal_share WHERE natural_key = '9461-opener-t-B-1'");

        $share = $this->registry()->resolve($token);

        self::assertSame([9461, 'opener', 'team', 'B', null], [$share?->gameId, $share?->code, $share?->scope, $share?->side, $share?->matric]);
        self::assertNotNull($share?->medalId);
    }

    public function testUnknownOrMalformedTokensResolveToNothing(): void
    {
        self::assertNull($this->registry()->resolve('zzzzzzzz'));
        self::assertNull($this->registry()->resolve("' OR 1 --"));
    }

    public function testSyncGivesATokenToTheAttributionsComputedBeforeTheRegistry(): void
    {
        $this->medals()->computeSeason('2998');
        $this->db->executeStatement('DELETE FROM kp_medal_share');

        $this->medals()->sync();

        self::assertSame(
            (int) $this->db->fetchOne('SELECT COUNT(*) FROM kp_match_medal'),
            (int) $this->db->fetchOne('SELECT COUNT(*) FROM kp_medal_share'),
        );
    }

    private function medalCount(): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM kp_match_medal WHERE match_id IN (SELECT match_id FROM kp_match_insight WHERE season = ?)', ['2998']);
    }

    /** @return array<string, string> token by natural key */
    private function tokens(): array
    {
        return $this->db->fetchAllKeyValue('SELECT natural_key, token FROM kp_medal_share ORDER BY natural_key');
    }

    private function medals(): MatchMedalService
    {
        return static::getContainer()->get(MatchMedalService::class);
    }

    private function registry(): MedalShareRegistry
    {
        return static::getContainer()->get(MedalShareRegistry::class);
    }
}
