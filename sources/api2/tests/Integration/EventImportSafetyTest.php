<?php

namespace App\Tests\Integration;

use App\Service\EventExportImportService;
use App\Exception\EventImportConflictException;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\File\UploadedFile;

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

    private const FOREIGN_GAMEDAY = 99001;
    private const FREE_GAMEDAY = 99002;

    /** Une journée d'une autre compétition (TSTCH 2999), hors de l'événement 80, dont l'Id est repris par le fichier. */
    private function insertForeignGameday(): void
    {
        $this->connection->insert('kp_journee', [
            'Id' => self::FOREIGN_GAMEDAY, 'Code_competition' => 'TSTCH', 'Code_saison' => '2999', 'Date_debut' => '2999-06-10', 'Nom' => 'Journee de prod',
        ]);
    }

    /**
     * L'export de l'événement 80 où l'Id $id désigne une journée de SCA 2997 : l'instance locale a numéroté une journée
     * du même Id qu'en prod.
     *
     * @return array<string, mixed>
     */
    private function exportClaimingGameday(int $id): array
    {
        $export = $this->events->exportEvent(self::EVENT);
        $gameday = $export['kp_journee'][0];
        $gameday['Id'] = $id;
        $gameday['Code_competition'] = 'SCA';
        $gameday['Code_saison'] = '2997';
        $gameday['Nom'] = 'Journee du fichier';
        $export['kp_journee'][] = $gameday;
        $export['kp_evenement_journee'][] = ['Id_evenement' => self::EVENT, 'Id_journee' => $id];

        return $export;
    }

    private function gamedayName(int $id): string|false
    {
        return $this->connection->fetchOne('SELECT Nom FROM kp_journee WHERE Id = ?', [$id]);
    }

    /** EIS-1 */
    public function testImportRefusesAGamedayIdThatDesignatesAnotherGamedayAndWritesNothing(): void
    {
        $this->insertForeignGameday();
        $export = $this->exportClaimingGameday(self::FOREIGN_GAMEDAY);
        $export['kp_evenement']['Libelle'] = 'Libelle du fichier';
        $eventLabel = $this->connection->fetchOne('SELECT Libelle FROM kp_evenement WHERE Id = ?', [self::EVENT]);

        try {
            $this->events->importEvent(self::EVENT, $export);
            self::fail('conflit attendu');
        } catch (EventImportConflictException $e) {
            self::assertSame(
                [['id' => self::FOREIGN_GAMEDAY, 'database' => ['competition' => 'TSTCH', 'season' => '2999'], 'file' => ['competition' => 'SCA', 'season' => '2997']]],
                $e->getConflicts()
            );
        }

        self::assertSame('Journee de prod', $this->gamedayName(self::FOREIGN_GAMEDAY));
        self::assertSame($eventLabel, $this->connection->fetchOne('SELECT Libelle FROM kp_evenement WHERE Id = ?', [self::EVENT]));
    }

    /** EIS-1, côté HTTP : 409 avec la liste des conflits. */
    public function testImportEndpointAnswers409WithTheConflicts(): void
    {
        $this->insertForeignGameday();
        $path = tempnam(sys_get_temp_dir(), 'evt');
        file_put_contents($path, json_encode($this->exportClaimingGameday(self::FOREIGN_GAMEDAY), JSON_THROW_ON_ERROR));

        $this->client->request('POST', '/admin/operations/events/' . self::EVENT . '/import', [], ['jsonFile' => new UploadedFile($path, 'event.json', null, null, true)], [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenFor('TSUPER'),
        ]);
        unlink($path);

        $response = $this->client->getResponse();
        self::assertSame(409, $response->getStatusCode(), (string) $response->getContent());
        $body = json_decode((string) $response->getContent(), true);
        self::assertSame(self::FOREIGN_GAMEDAY, $body['conflicts'][0]['id']);
        self::assertSame('Journee de prod', $this->gamedayName(self::FOREIGN_GAMEDAY));
    }

    /** EIS-2 : le retour d'un même événement (mêmes identités) met à jour. */
    public function testReimportOfTheSameEventUpdatesItsGamedays(): void
    {
        $export = $this->events->exportEvent(self::EVENT);
        $export['kp_journee'][0]['Nom'] = 'Renommee en local';

        $this->events->importEvent(self::EVENT, $export);

        self::assertSame('Renommee en local', $this->gamedayName((int) $export['kp_journee'][0]['Id']));
    }

    /** EIS-3 : une journée dont l'Id est libre est créée. */
    public function testGamedayWithAFreeIdIsCreated(): void
    {
        self::assertFalse($this->gamedayName(self::FREE_GAMEDAY));

        $this->events->importEvent(self::EVENT, $this->exportClaimingGameday(self::FREE_GAMEDAY));

        self::assertSame('Journee du fichier', $this->gamedayName(self::FREE_GAMEDAY));
    }
}
