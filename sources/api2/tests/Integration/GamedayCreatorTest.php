<?php

namespace App\Tests\Integration;

use App\Gameday\GamedayCreator;
use App\Gameday\GamedayIdGenerator;
use Doctrine\DBAL\Connection;

/** EIS-6 et EIS-7 (GAMEDAY_IMPORT_AND_CREATION_SAFETY.md) : création d'une journée sans collision d'Id. */
final class GamedayCreatorTest extends ApiTestCase
{
    private Connection $db;
    private GamedayCreator $creator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = $this->beginWrites();
        $this->creator = new GamedayCreator(new GamedayIdGenerator($this->db));
    }

    /** @return array<string, mixed> */
    private function gameday(int $id): array
    {
        return ['Id' => $id, 'Code_competition' => 'TSTCH', 'Code_saison' => '2999', 'Date_debut' => '2999-06-10', 'Nom' => 'Creee'];
    }

    /** EIS-6 */
    public function testCreateInsertsWithTheNextIdAndReturnsIt(): void
    {
        $expected = (new GamedayIdGenerator($this->db))->next();

        $id = $this->creator->insertWithNextId(fn (int $newId) => $this->db->insert('kp_journee', $this->gameday($newId)));

        self::assertSame($expected, $id);
        self::assertSame('Creee', $this->db->fetchOne('SELECT Nom FROM kp_journee WHERE Id = ?', [$id]));
    }

    /** EIS-7 : l'Id est pris entre son calcul et l'insertion (un second accès l'a créé) : on réessaie avec le suivant. */
    public function testItRetriesWithTheNextIdWhenTheIdWasTakenMeanwhile(): void
    {
        $first = (new GamedayIdGenerator($this->db))->next();
        $attempts = [];

        $id = $this->creator->insertWithNextId(function (int $newId) use (&$attempts): void {
            $attempts[] = $newId;
            if (count($attempts) === 1) {
                $this->db->insert('kp_journee', ['Id' => $newId, 'Code_competition' => 'TSTCH', 'Code_saison' => '2999', 'Nom' => 'Concurrente']);
            }
            $this->db->insert('kp_journee', $this->gameday($newId));
        });

        self::assertSame([$first, $first + 1], $attempts);
        self::assertSame($first + 1, $id);
        self::assertSame('Concurrente', $this->db->fetchOne('SELECT Nom FROM kp_journee WHERE Id = ?', [$first]));
    }

    /** EIS-7 : trois collisions de suite, on abandonne avec une erreur explicite. */
    public function testItGivesUpAfterThreeCollisions(): void
    {
        $attempts = 0;

        try {
            $this->creator->insertWithNextId(function (int $newId) use (&$attempts): void {
                ++$attempts;
                $this->db->insert('kp_journee', ['Id' => $newId, 'Code_competition' => 'TSTCH', 'Code_saison' => '2999', 'Nom' => 'Concurrente']);
                $this->db->insert('kp_journee', $this->gameday($newId));
            });
            self::fail('exception attendue');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('3', $e->getMessage());
        }

        self::assertSame(3, $attempts);
    }

    /** Une autre erreur que l'Id déjà pris n'est jamais avalée. */
    public function testOtherFailuresAreNotRetried(): void
    {
        $attempts = 0;

        $this->expectException(\LogicException::class);
        try {
            $this->creator->insertWithNextId(function () use (&$attempts): void {
                ++$attempts;
                throw new \LogicException('autre erreur');
            });
        } finally {
            self::assertSame(1, $attempts);
        }
    }
}
