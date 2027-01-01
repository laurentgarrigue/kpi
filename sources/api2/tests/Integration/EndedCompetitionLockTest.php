<?php

namespace App\Tests\Integration;

use App\Service\CompetitionLockService;
use Doctrine\DBAL\Connection;

/** The presence sheets of an ended competition stay locked; match line-ups only follow its status (PAGE_EQUIPES.md). */
final class EndedCompetitionLockTest extends ApiTestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->beginWrites();
    }

    private function competition(string $statut, string $verrou): void
    {
        $this->connection->executeStatement(
            "UPDATE kp_competition SET Statut = ?, Verrou = ? WHERE Code = 'SCA' AND Code_saison = '2997'",
            [$statut, $verrou]
        );
    }

    private function lock(): string
    {
        return (string) $this->connection->fetchOne("SELECT Verrou FROM kp_competition WHERE Code = 'SCA' AND Code_saison = '2997'");
    }

    public function testEndingACompetitionFromItsFormLocksThePresenceSheets(): void
    {
        $this->competition('ON', 'N');

        $this->requestAs('TADMIN', 'PUT', '/admin/competitions/SCA?season=2997', ['libelle' => 'Scrutineering Hommes', 'codeRef' => 'AUTRES', 'statut' => 'END']);

        self::assertSame('O', $this->lock());
    }

    public function testAnEndedCompetitionCannotBeUnlockedButCanBeLocked(): void
    {
        foreach (['/admin/competitions/SCA/lock?season=2997', '/admin/competition-teams/toggle-lock'] as $uri) {
            $body = ['season' => '2997', 'competition' => 'SCA'];
            $this->competition('END', 'O');
            $this->requestAs('TADMIN', 'PATCH', $uri, $body, 403);
            self::assertSame('O', $this->lock(), $uri);

            $this->competition('END', 'N');
            $this->requestAs('TADMIN', 'PATCH', $uri, $body);
            self::assertSame('O', $this->lock(), $uri);
        }
    }

    public function testTheLockCronLeavesAnEndedCompetitionLocked(): void
    {
        $this->connection->executeStatement("UPDATE kp_saison SET Etat = 'I'");
        $this->connection->executeStatement("UPDATE kp_saison SET Etat = 'A' WHERE Code = '2997'");
        $this->connection->executeStatement("UPDATE kp_competition SET Code = 'NSCA' WHERE Code = 'SCA' AND Code_saison = '2997'");
        $this->connection->executeStatement("UPDATE kp_journee SET Code_competition = 'NSCA', Date_debut = CURDATE() - INTERVAL 1 DAY, Date_fin = CURDATE() - INTERVAL 1 DAY WHERE Id = 9271");
        $this->connection->executeStatement("UPDATE kp_competition SET Statut = 'END', Verrou = 'O' WHERE Code = 'NSCA' AND Code_saison = '2997'");

        static::getContainer()->get(CompetitionLockService::class)->updateCompetitionLocks();

        self::assertSame('O', $this->connection->fetchOne("SELECT Verrou FROM kp_competition WHERE Code = 'NSCA' AND Code_saison = '2997'"));
    }

    public function testStartersAreInitialisedOnALockedCompetition(): void
    {
        $this->competition('ON', 'O');

        $this->requestAs('TADMIN', 'POST', '/admin/games/bulk/init-starters', ['season' => '2997', 'scope' => 'competition', 'value' => 'SCA']);
        $this->requestAs('TADMIN', 'POST', '/admin/competition-teams/init-starters', ['season' => '2997', 'competition' => 'SCA']);
    }
}
