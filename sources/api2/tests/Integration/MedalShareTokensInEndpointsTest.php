<?php

namespace App\Tests\Integration;

use App\MatchMedals\MatchMedalService;
use Doctrine\DBAL\Connection;

/**
 * The existing medal endpoints give the token of each attribution, so that a click on a medal can share it
 * (FEATURE_MEDAL_SHARING.md § 5.1, § 11.2), on the TSTMED fixtures (game 9461, Medal Oscar 4-3 Medal Papa).
 */
final class MedalShareTokensInEndpointsTest extends ApiTestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = $this->beginWrites();
        static::getContainer()->get(MatchMedalService::class)->computeSeason('2998');
    }

    public function testTheGameSheetGivesTheTokenOfEachMedal(): void
    {
        $medals = $this->getJson('/game-sheet/9461')['medals'];

        $opener = array_values(array_filter($medals['player'], static fn (array $p): bool => $p['code'] === 'opener'))[0];
        self::assertSame($this->token('9461-opener-p-9533-1'), $opener['share_token']);
        $powerplay = array_values(array_filter($medals['team'], static fn (array $t): bool => $t['code'] === 'powerplay'))[0];
        self::assertSame([$this->token('9461-powerplay-t-A-1')], $powerplay['share_tokens'], 'one token per attribution of a counter');
        $referee = array_values(array_filter($medals['referee'], static fn (array $r): bool => $r['code'] === 'ref_thriller'))[0];
        self::assertSame(
            [$this->token('9461-ref_thriller-r-9921-1'), $this->token('9461-ref_thriller-r-9922-1')],
            $referee['share_tokens'],
            'one per referee, principal first',
        );
    }

    public function testTheTeamSeasonGivesTheTokensOfTheGamesOfACounter(): void
    {
        $number = (int) $this->db->fetchOne("SELECT Numero FROM kp_competition_equipe WHERE Libelle = 'Medal Papa' AND Code_saison = '2998'");

        $medals = $this->getJson("/team/$number/medals?season=2998")['medals'];

        $opener = array_values(array_filter($medals, static fn (array $m): bool => $m['code'] === 'opener'))[0];
        $game = array_values(array_filter($opener['games'], static fn (array $g): bool => $g['id'] === 9461))[0];
        self::assertSame([$this->token('9461-opener-t-B-1')], $game['share_tokens']);
    }

    public function testTheApp2TeamPageGivesTheGamesAndTokensOfEachCounter(): void
    {
        $teamId = (int) $this->db->fetchOne("SELECT Id FROM kp_competition_equipe WHERE Libelle = 'Medal Oscar' AND Code_saison = '2998' AND Code_compet = 'MED'");

        $medals = $this->getJson("/competition/2998/MED/team/$teamId/medals");

        $powerplay = array_values(array_filter($medals['team'], static fn (array $m): bool => $m['code'] === 'powerplay'))[0];
        self::assertContains(9461, array_column($powerplay['games'], 'id'));
        $game = array_values(array_filter($powerplay['games'], static fn (array $g): bool => $g['id'] === 9461))[0];
        self::assertSame([$this->token('9461-powerplay-t-A-1')], $game['share_tokens']);
        self::assertSame(['Medal Oscar', 'Medal Papa', 4, 3], [$game['team_a']['label'], $game['team_b']['label'], $game['score_a'], $game['score_b']]);
        $ana = array_values(array_filter($medals['players'], static fn (array $p): bool => $p['first_name'] === 'Ana'))[0];
        $playerPowerplay = array_values(array_filter($ana['medals'], static fn (array $m): bool => $m['code'] === 'powerplay'))[0];
        self::assertSame([$this->token('9461-powerplay-p-9531-1')], $playerPowerplay['games'][0]['share_tokens']);
    }

    private function token(string $naturalKey): string
    {
        $token = $this->db->fetchOne('SELECT token FROM kp_medal_share WHERE natural_key = ?', [$naturalKey]);
        self::assertIsString($token, "no token for $naturalKey");

        return $token;
    }
}
