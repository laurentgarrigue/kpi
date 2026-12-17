<?php

namespace App\Tests\Integration;

use App\MatchMedals\MatchMedalService;
use Doctrine\DBAL\Connection;

/**
 * GET /medals/shares/{token}: the data of the sharing page of an attribution (FEATURE_MEDAL_SHARING.md § 7, § 11.2),
 * on the TSTMED fixtures (game 9461, Medal Oscar 4-3 Medal Papa). Medals are computed in a rolled-back transaction.
 */
final class MedalShareEndpointTest extends ApiTestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = $this->beginWrites();
        static::getContainer()->get(MatchMedalService::class)->computeSeason('2998');
    }

    public function testATeamAttributionGivesTheMedalTheTeamAndTheGame(): void
    {
        $share = $this->getJson('/medals/shares/'.$this->token('9461-opener-t-B-1'));

        self::assertTrue($share['available']);
        self::assertSame(['opener', 'elan'], [$share['medal']['code'], $share['medal']['family']]);
        self::assertNotSame('', $share['medal']['name_fr']);
        self::assertNotSame('', $share['medal']['explanation_en']);
        self::assertNotSame('', $share['medal']['icon_svg']);
        self::assertSame('team', $share['badge']);
        self::assertSame('team', $share['holder']['scope']);
        self::assertSame('Medal Papa', $share['holder']['team']['name']);
        self::assertNotSame('', $share['holder']['team']['logo'], 'TeamLogos: the club or the nation when the team has none');
        $game = $share['game'];
        self::assertSame([9461, '2998-05-01', 4, 3], [$game['id'], $game['date'], $game['score_a'], $game['score_b']]);
        self::assertSame(['Medal Oscar', 'Medal Papa'], [$game['team_a']['name'], $game['team_b']['name']]);
        self::assertSame('Poule A', $game['phase']);
        $competition = $share['competition'];
        self::assertSame(['MED', '2998', 'Médailles Test', 'Testville'], [$competition['code'], $competition['season'], $competition['label'], $competition['venue']]);
        self::assertArrayHasKey('event_id', $competition);
        self::assertArrayHasKey('rate', $share['medal'], 'the sharing page gives the rarity rate');
    }

    public function testShare04APlayerIsShownWithHisNumberAndTheNameOfHisTeam(): void
    {
        $this->db->executeStatement("UPDATE kp_licence SET Naissance = '2970-03-01', Sexe = 'M' WHERE Matric = 9531");
        self::assertSame(1, $this->getJson('/medals/shares/'.$this->token('9461-powerplay-p-9531-1'))['holder']['number'], 'no sheet line: the number of the team list');
        $this->db->executeStatement("INSERT INTO kp_match_joueur (Id_match, Matric, Numero, Equipe) VALUES (9461, 9531, 7, 'A')");

        $share = $this->getJson('/medals/shares/'.$this->token('9461-powerplay-p-9531-1'));

        self::assertSame('player', $share['badge']);
        self::assertSame('Ana Medal', $share['holder']['display_name']);
        self::assertSame(7, $share['holder']['number'], 'the number of the game sheet');
        self::assertSame('Medal Oscar', $share['holder']['team']['name']);
        self::assertArrayNotHasKey('logo', $share['holder']['team'], 'logo on team cards only');
    }

    public function testShare05AFemalePlayerGetsThePillOfAPlayerWoman(): void
    {
        $this->db->executeStatement("UPDATE kp_licence SET Sexe = 'F' WHERE Matric = 9531");

        self::assertSame('player_female', $this->getJson('/medals/shares/'.$this->token('9461-powerplay-p-9531-1'))['badge']);
    }

    public function testShare05ARefereeAttributionGetsTheRefereePill(): void
    {
        $this->db->executeStatement("UPDATE kp_licence SET Naissance = '2960-01-01' WHERE Matric = 9921");

        $share = $this->getJson('/medals/shares/'.$this->token('9461-ref_thriller-r-9921-1'));

        self::assertSame('referee', $share['badge']);
        self::assertSame(['referee', 'One Referee', null], [$share['holder']['scope'], $share['holder']['display_name'], $share['holder']['team']]);
    }

    public function testShare13And14AMinorOrAPlayerWithoutBirthDateIsShownWithAnInitial(): void
    {
        $this->db->executeStatement("UPDATE kp_licence SET Naissance = '2984-02-01' WHERE Matric = 9531");

        self::assertSame('Ana M.', $this->getJson('/medals/shares/'.$this->token('9461-powerplay-p-9531-1'))['holder']['display_name'], '14 in 2998');
        self::assertSame('Cleo M.', $this->getJson('/medals/shares/'.$this->token('9461-opener-p-9533-1'))['holder']['display_name'], 'no birth date');
    }

    public function testShare15NoLicenceNumberBirthDateOrSexInTheResponse(): void
    {
        $this->db->executeStatement("UPDATE kp_licence SET Naissance = '2970-03-01', Sexe = 'F' WHERE Matric = 9531");

        $body = json_encode($this->getJson('/medals/shares/'.$this->token('9461-powerplay-p-9531-1')));

        self::assertStringNotContainsString('9531', (string) $body);
        self::assertStringNotContainsString('2970', (string) $body);
        self::assertStringNotContainsString('"F"', (string) $body);
        self::assertStringNotContainsString('natural_key', (string) $body);
    }

    public function testShare12AnUnpublishedMedalIsNoLongerAvailable(): void
    {
        $token = $this->token('9461-tiebreaker-p-9532-1');

        self::assertSame(['token' => $token, 'available' => false], $this->getJson('/medals/shares/'.$token), 'published on no surface');
    }

    public function testShare12AWithdrawnAttributionIsNoLongerAvailable(): void
    {
        $token = $this->token('9461-opener-t-B-1');
        $this->db->executeStatement("UPDATE kp_match SET Validation = 'N' WHERE Id = 9461");
        static::getContainer()->get(MatchMedalService::class)->sync();

        self::assertSame(['token' => $token, 'available' => false], $this->getJson('/medals/shares/'.$token));
    }

    public function testShare12AnUnpublishedGameHidesItsMedals(): void
    {
        $token = $this->token('9461-opener-t-B-1');
        $this->db->executeStatement("UPDATE kp_match SET Publication = 'N' WHERE Id = 9461");

        self::assertFalse($this->getJson('/medals/shares/'.$token)['available']);
    }

    public function testShare12AnUnknownTokenIs404(): void
    {
        $this->getJson('/medals/shares/zzzzzzzz', 404);
        $this->getJson('/medals/shares/short', 404);
    }

    private function token(string $naturalKey): string
    {
        $token = $this->db->fetchOne('SELECT token FROM kp_medal_share WHERE natural_key = ?', [$naturalKey]);
        self::assertIsString($token, "no token for $naturalKey");

        return $token;
    }
}
