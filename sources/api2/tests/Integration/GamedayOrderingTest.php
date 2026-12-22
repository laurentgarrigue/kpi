<?php

namespace App\Tests\Integration;

use App\ClubRanking\Data\Gameday;
use App\ClubRanking\Model\Scale;
use App\ClubRanking\SeasonDataLoader;
use Doctrine\DBAL\Connection;

/**
 * Ordre d'affichage des journées : date de début, puis Id ; sans date, après les autres (GAMEDAY_ORDERING.md).
 * Les journées sont créées dans la transaction du test, avec des Id dans l'ordre inverse des dates.
 */
final class GamedayOrderingTest extends ApiTestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = $this->beginWrites();
    }

    private function insertGameday(int $id, ?string $date): void
    {
        $this->db->insert('kp_journee', ['Id' => $id, 'Code_competition' => 'RCH', 'Code_saison' => '2999', 'Date_debut' => $date, 'Nom' => 'Ordre', 'Publication' => 'O']);
    }

    /** ORD-2 et ORD-5 : le classement des clubs lit les journées d'une saison par date, puis Id ; sans date en dernier. */
    public function testClubRankingLoadsGamedaysByDateThenIdWithUndatedLast(): void
    {
        $this->insertGameday(98001, '2999-09-01');
        $this->insertGameday(98002, '2999-03-01');
        $this->insertGameday(98003, null);
        $this->insertGameday(98004, '2999-03-01');
        $loader = self::getContainer()->get(SeasonDataLoader::class);
        self::assertInstanceOf(SeasonDataLoader::class, $loader);

        $data = $loader->load(new Scale('2999', [], []));

        $ids = array_values(array_filter(
            array_map(static fn (Gameday $gameday): int => $gameday->id, $data->gamedays),
            static fn (int $id): bool => $id >= 98001 && $id <= 98004
        ));
        self::assertSame([98002, 98004, 98001, 98003], $ids);
    }

    /** ORD-3 et ORD-5 : le journal d'une action d'incrustation se rattache à la première journée de l'événement PAR DATE. */
    public function testDisplayActionIsJournalledAgainstTheEarliestGamedayOfTheEvent(): void
    {
        // Événement 77 : 9202, 9204, 9211, 9212, 9213. 9213 devient la plus ancienne, 9202 (plus petit Id) n'a pas de date.
        $this->db->executeStatement("UPDATE kp_journee SET Date_debut = '2000-01-01' WHERE Id = 9213");
        $this->db->executeStatement('UPDATE kp_journee SET Date_debut = NULL WHERE Id = 9202');

        $this->requestAs('TADMIN', 'POST', '/admin/scoring/displays/77/tokens', ['label' => 'Régie'], 201);

        self::assertSame(9213, (int) $this->db->fetchOne('SELECT Journees FROM kp_journal ORDER BY Id DESC LIMIT 1'));
    }
}
