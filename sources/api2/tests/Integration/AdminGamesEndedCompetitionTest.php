<?php

namespace App\Tests\Integration;

/** A game cannot be moved into an ended competition, which is read-only (PAGE_MATCHS.md). */
final class AdminGamesEndedCompetitionTest extends ApiTestCase
{
    private const MATCH = 9404;
    private const GAMEDAY = 9202;
    private const ENDED_GAMEDAY = 9273;

    public function testAGameIsNotMovedIntoAnEndedCompetition(): void
    {
        $connection = $this->beginWrites();
        $connection->executeStatement("UPDATE kp_competition SET Statut = 'END' WHERE Code = 'SCC' AND Code_saison = '2997'");
        $connection->executeStatement("UPDATE kp_match SET Validation = '' WHERE Id = ?", [self::MATCH]);

        $this->requestAs('TADMIN', 'PATCH', '/admin/games/' . self::MATCH . '/journee', ['idJournee' => self::ENDED_GAMEDAY], 403);
        $this->requestAs('TADMIN', 'PUT', '/admin/games/' . self::MATCH, ['idJournee' => self::ENDED_GAMEDAY], 403);
        $this->requestAs('TADMIN', 'PATCH', '/admin/games/bulk/journee', ['ids' => [self::MATCH], 'journeeId' => self::ENDED_GAMEDAY], 403);

        self::assertSame(self::GAMEDAY, (int) $connection->fetchOne('SELECT Id_journee FROM kp_match WHERE Id = ?', [self::MATCH]));
    }
}
