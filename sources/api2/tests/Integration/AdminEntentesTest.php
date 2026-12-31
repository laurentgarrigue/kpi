<?php

namespace App\Tests\Integration;

use App\Service\TeamOperationsService;
use Doctrine\DBAL\Connection;

/**
 * Ententes between clubs and the « player of another club » rule (DOC/specs/PAGE_ENTENTES.md § 7).
 * National teams of the season are created here on the fixture clubs: C001 (team 101), C002, C003 and the selection CR98X.
 */
final class AdminEntentesTest extends ApiTestCase
{
    private const SEASON = '2999';
    private const PREVIOUS_SEASON = '2998';
    private const TEAM = 101;
    private const ENTRY = 9971;
    private const SOURCE_ENTRY = 9972;
    private const HOME_PLAYER = 9971;
    private const OTHER_CLUB_PLAYER = 9972;
    private const THIRD_CLUB_PLAYER = 9973;
    private const URI = '/admin/ententes';

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->beginWrites();
        $this->licensee(self::HOME_PLAYER, 'C001');
        $this->licensee(self::OTHER_CLUB_PLAYER, 'C002');
        $this->licensee(self::THIRD_CLUB_PLAYER, 'C003');
        $this->entry(self::ENTRY, 'N1H', self::SEASON);
    }

    public function testEnt01OnlyProfilesOneAndTwoManageEntentes(): void
    {
        $body = ['season' => self::SEASON, 'teamNumber' => self::TEAM, 'club' => 'C002'];

        $this->requestAs('TDIV', 'GET', self::URI . '?season=' . self::SEASON, expectedStatus: 403);
        $this->requestAs('TDIV', 'POST', self::URI, $body, 403);
        $this->requestAs('TDIV', 'DELETE', self::URI . '/2999/101/C002', expectedStatus: 403);
        $this->requestAs('TDIV', 'POST', self::URI . '/renew', ['season' => self::SEASON, 'teams' => [self::TEAM]], 403);

        $this->requestAs('TADMIN', 'POST', self::URI, $body, 201);
        $this->requestAs('TSUPER', 'DELETE', self::URI . '/2999/101/C002', expectedStatus: 204);
        self::assertSame([], $this->overview()['ententes']);
        self::assertSame(
            ['Ajout entente', 'Suppression entente'],
            $this->connection->fetchFirstColumn("SELECT Actions FROM kp_journal WHERE Actions LIKE '%entente' ORDER BY Id"),
        );
    }

    public function testEnt02AnEntenteCanHoldMoreThanTwoClubsAndListsThemByName(): void
    {
        $this->declareEntente('C003');
        $this->declareEntente('C002');

        $ententes = $this->overview()['ententes'];

        self::assertCount(1, $ententes);
        self::assertSame(self::TEAM, $ententes[0]['teamNumber']);
        self::assertSame(['C001', 'C002', 'C003'], self::column($ententes[0]['clubs'], 'code'));
        self::assertSame(['Club Alpha Lacville', 'Club Bravo', 'Club Charlie Saint-Malo'], self::column($ententes[0]['clubs'], 'label'));
    }

    public function testEnt03AnInvalidEntenteIsRefused(): void
    {
        $this->connection->insert('kp_equipe', ['Numero' => 9970, 'Libelle' => 'Selection', 'Code_club' => $this->selectionClub()]);
        $valid = ['season' => self::SEASON, 'teamNumber' => self::TEAM, 'club' => 'C002'];

        foreach ([['teamNumber' => 987654], ['club' => 'NOPE'], ['club' => 'C001'], ['teamNumber' => 9970], ['season' => '29']] as $invalid) {
            $this->requestAs('TADMIN', 'POST', self::URI, $invalid + $valid, 422);
        }
        $this->requestAs('TADMIN', 'GET', self::URI, expectedStatus: 422);
        $this->requestAs('TADMIN', 'DELETE', self::URI . '/2999/101/C002', expectedStatus: 404);
    }

    public function testEnt04AndEnt05APlayerOfAnUncoveredClubIsToCheck(): void
    {
        $this->player(self::ENTRY, self::HOME_PLAYER, 'C');
        $this->player(self::ENTRY, self::OTHER_CLUB_PLAYER, '-');
        $this->player(self::ENTRY, self::THIRD_CLUB_PLAYER, '-');

        $toCheck = $this->overview()['toCheck'];
        self::assertCount(1, $toCheck);
        self::assertSame(self::TEAM, $toCheck[0]['teamNumber']);
        self::assertSame([['id' => self::ENTRY, 'competition' => 'N1H']], $toCheck[0]['entries']);
        self::assertSame(['C002', 'C003'], self::column($toCheck[0]['clubs'], 'code'));
        self::assertSame([['matric' => self::OTHER_CLUB_PLAYER, 'name' => 'ENTENTE P9972']], $toCheck[0]['clubs'][0]['players']);

        $this->declareEntente('C002');
        self::assertSame(['C003'], self::column($this->overview()['toCheck'][0]['clubs'], 'code'));

        $this->declareEntente('C003');
        self::assertSame([], $this->overview()['toCheck']);
    }

    public function testEnt06OnlyPlayersOfNationalClubTeamsAreToCheck(): void
    {
        $this->player(self::ENTRY, self::OTHER_CLUB_PLAYER, 'E');
        $this->player(self::ENTRY, self::THIRD_CLUB_PLAYER, 'X');
        $this->entry(9973, 'REGX', self::SEASON);
        $this->player(9973, self::OTHER_CLUB_PLAYER, '-');
        $this->entry(9974, 'N18', self::SEASON, $this->selectionClub(), 9970);
        $this->player(9974, self::OTHER_CLUB_PLAYER, '-');

        self::assertSame([], $this->overview()['toCheck']);
    }

    public function testEnt07ThePreviousEntentesAreOfferedAndOnlyTheChosenOnesAreRenewed(): void
    {
        foreach ([[101, 'C002'], [101, 'C003'], [103, 'C001']] as [$team, $club]) {
            $this->requestAs('TADMIN', 'POST', self::URI, ['season' => self::PREVIOUS_SEASON, 'teamNumber' => $team, 'club' => $club], 201);
        }
        self::assertSame([], $this->overview()['ententes']);
        self::assertSame([101, 103], self::column($this->overview()['renewable'], 'teamNumber'));

        self::assertSame(['added' => 2], $this->requestAs('TADMIN', 'POST', self::URI . '/renew', ['season' => self::SEASON, 'teams' => [101]]));

        $overview = $this->overview();
        self::assertSame([101], self::column($overview['ententes'], 'teamNumber'));
        self::assertSame(['C001', 'C002', 'C003'], self::column($overview['ententes'][0]['clubs'], 'code'));
        self::assertSame([103], self::column($overview['renewable'], 'teamNumber'));
    }

    public function testEnt08APlayerOfAnotherClubIsRefusedUntilTheEntenteIsDeclared(): void
    {
        $this->add(self::HOME_PLAYER, '-', 201);
        self::assertSame(['Autre_club'], $this->add(self::OTHER_CLUB_PLAYER, '-', 400)['errors']);

        $this->declareEntente('C002');

        $this->add(self::OTHER_CLUB_PLAYER, '-', 201);
        self::assertSame(['Autre_club'], $this->add(self::THIRD_CLUB_PLAYER, 'C', 400)['errors']);
    }

    public function testEnt09ACoachOfAnotherClubIsAcceptedButCannotBecomeAPlayer(): void
    {
        $this->add(self::OTHER_CLUB_PLAYER, 'E', 201);
        $uri = sprintf('/admin/teams/%d/players/%d', self::ENTRY, self::OTHER_CLUB_PLAYER);

        self::assertSame(['Autre_club'], $this->requestAs('TADMIN', 'PATCH', $uri, ['capitaine' => '-'], 400)['errors']);
        $this->requestAs('TADMIN', 'PATCH', $uri, ['capitaine' => 'A']);
        self::assertSame(['Autre_club'], $this->requestAs('TADMIN', 'GET', '/admin/teams/' . self::ENTRY . '/players')['players'][0]['eligibilityErrors']);
        $this->requestAs('TADMIN', 'PATCH', $uri, ['capitaine' => '-', 'force' => true]);
    }

    public function testEnt10TheClubIsNotCheckedBefore2027NorInRegionalNorForASelection(): void
    {
        $this->entry(9975, 'NPO', '2026');
        $this->entry(9976, 'REGX', self::SEASON);
        $this->entry(9977, 'N18', self::SEASON, $this->selectionClub(), 9970);

        foreach ([9975, 9976, 9977] as $entry) {
            self::assertNotContains('Autre_club', $this->add(self::OTHER_CLUB_PLAYER, '-', 201, $entry)['warnings'], (string) $entry);
        }
    }

    public function testEnt11ACopiedPlayerOfAnotherClubBecomesInactive(): void
    {
        $this->entry(self::SOURCE_ENTRY, 'REGX', self::SEASON);
        $this->player(self::SOURCE_ENTRY, self::HOME_PLAYER, '-');
        $this->player(self::SOURCE_ENTRY, self::OTHER_CLUB_PLAYER, '-');

        $result = $this->requestAs('TADMIN', 'POST', '/admin/teams/' . self::ENTRY . '/players/copy', ['sourceCompetition' => 'REGX']);

        self::assertSame(1, $result['ineligible']['count']);
        self::assertSame(
            [self::HOME_PLAYER => '-', self::OTHER_CLUB_PLAYER => 'X'],
            $this->connection->fetchAllKeyValue('SELECT Matric, Capitaine FROM kp_competition_equipe_joueur WHERE Id_equipe = ? ORDER BY Matric', [self::ENTRY]),
        );
    }

    public function testEnt12AChangeMakesAComputedClubRankingStale(): void
    {
        $this->connection->insert('kp_club_ranking_season', ['season' => self::SEASON, 'status' => 'computed', 'stale' => 0, 'computed_at' => '2999-12-01 10:00:00']);

        $this->declareEntente('C002');

        self::assertSame(1, (int) $this->connection->fetchOne('SELECT stale FROM kp_club_ranking_season WHERE season = ?', [self::SEASON]));
    }

    public function testEnt13MergingTwoTeamsKeepsTheirEntentes(): void
    {
        $this->declareEntente('C002');

        $this->requestAs('TSUPER', 'POST', '/admin/operations/teams/merge', ['sourceId' => self::TEAM, 'targetId' => 105]);

        self::assertSame([105], self::column($this->overview()['ententes'], 'teamNumber'));
    }

    public function testEnt13DeletingANeverEngagedTeamDeletesItsEntentes(): void
    {
        $this->connection->insert('kp_equipe', ['Numero' => 9970, 'Libelle' => 'Jamais engagee', 'Code_club' => 'C001']);
        $this->requestAs('TADMIN', 'POST', self::URI, ['season' => self::SEASON, 'teamNumber' => 9970, 'club' => 'C002'], 201);

        static::getContainer()->get(TeamOperationsService::class)->deleteUnengaged([9970]);

        self::assertSame([], $this->overview()['ententes']);
    }

    /** @return array<mixed> */
    private function overview(): array
    {
        return $this->requestAs('TADMIN', 'GET', self::URI . '?season=' . self::SEASON);
    }

    private function declareEntente(string $club): void
    {
        $this->requestAs('TADMIN', 'POST', self::URI, ['season' => self::SEASON, 'teamNumber' => self::TEAM, 'club' => $club], 201);
    }

    /** @return array<mixed> */
    private function add(int $matric, string $status, int $expectedStatus, int $entry = self::ENTRY): array
    {
        return $this->requestAs('TADMIN', 'POST', "/admin/teams/$entry/players/add", ['mode' => 'existing', 'matric' => $matric, 'capitaine' => $status], $expectedStatus);
    }

    /** A licensee compliant with every other criterion. */
    private function licensee(int $matric, string $club): void
    {
        $this->connection->insert('kp_licence', [
            'Matric' => $matric, 'Origine' => self::SEASON, 'Nom' => 'ENTENTE', 'Prenom' => 'P' . $matric, 'Sexe' => 'M', 'Naissance' => '2970-01-01',
            'Numero_club' => $club, 'Etat' => 'Actif', 'Type_licence' => 'Carte 1 an Compétition', 'Etat_certificat_CK' => 'OUI', 'Pagaie_ECA' => 'PAGV',
        ]);
    }

    private function entry(int $id, string $competition, string $season, string $club = 'C001', int $team = self::TEAM): void
    {
        if ($this->connection->fetchOne('SELECT 1 FROM kp_competition WHERE Code = ? AND Code_saison = ?', [$competition, $season]) === false) {
            $this->connection->executeStatement(
                "INSERT INTO kp_competition (Code, Code_saison, Code_niveau, Libelle, Web, BandeauLink, LogoLink, SponsorLink, Titre_actif, Bandeau_actif, Logo_actif, Code_ref, GroupOrder, Code_typeclt, Code_tour, Nb_equipes, Statut, Qualifies, Elimines, Verrou, Publication)
                 VALUES (?, ?, ?, ?, '', '', '', '', 'O', 'N', 'N', 'TSTSCR', 1, 'CHPT', 1, 2, 'ATT', 0, 0, 'N', 'N')",
                [$competition, $season, str_starts_with($competition, 'REG') ? 'REG' : 'NAT', $competition],
            );
        }
        $this->connection->insert('kp_competition_equipe', ['Id' => $id, 'Code_compet' => $competition, 'Code_saison' => $season, 'Libelle' => 'Equipe Alpha', 'Code_club' => $club, 'Numero' => $team, 'Poule' => '', 'Tirage' => 0]);
    }

    private function player(int $entry, int $matric, string $status): void
    {
        $this->connection->insert('kp_competition_equipe_joueur', ['Id_equipe' => $entry, 'Matric' => $matric, 'Nom' => 'ENTENTE', 'Prenom' => 'P' . $matric, 'Sexe' => 'M', 'Numero' => 1, 'Capitaine' => $status]);
    }

    /** Pseudo-club of a regional selection. */
    private function selectionClub(): string
    {
        $this->connection->executeStatement("INSERT IGNORE INTO kp_club (Code, Libelle, Code_comite_dep) VALUES ('CR04', 'Selection', 'CDT33')");

        return 'CR04';
    }
}
