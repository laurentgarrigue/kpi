<?php

namespace App\Tests\Integration;

use App\Service\EventExportImportService;
use Doctrine\DBAL\Connection;

/**
 * Import d'événement sans dégât collatéral (GAMEDAY_IMPORT_AND_CREATION_SAFETY.md). Fixtures : événement 80
 * (compétitions SCA/SCB, saison 2997).
 */
final class EventImportSafetyTest extends ApiTestCase
{
    private const EVENT = 80;
    private const OTHER_SEASON = '2998';

    private Connection $connection;
    private EventExportImportService $events;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->beginWrites();
        $this->events = static::getContainer()->get(EventExportImportService::class);
    }

    /** EIS-4 */
    public function testImportKeepsTheTeamsOfTheSameCompetitionCodeInAnotherSeason(): void
    {
        $this->connection->insert('kp_competition_equipe', ['Code_compet' => 'SCA', 'Code_saison' => self::OTHER_SEASON, 'Libelle' => 'Equipe autre saison']);
        $otherSeasonTeamId = (int) $this->connection->lastInsertId();
        $export = $this->events->exportEvent(self::EVENT);

        $this->events->importEvent(self::EVENT, $export);

        self::assertSame(
            1,
            (int) $this->connection->fetchOne('SELECT COUNT(*) FROM kp_competition_equipe WHERE Id = ?', [$otherSeasonTeamId]),
            'la même compétition SCA de la saison ' . self::OTHER_SEASON . ' ne fait pas partie de l\'import'
        );
    }
}
