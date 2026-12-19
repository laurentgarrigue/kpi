<?php

namespace App\Tests\Integration;

use App\Gameday\GamedayRenumberer;
use Doctrine\DBAL\Connection;

/**
 * Option B de GAMEDAY_ID_GENERATOR.md § 5 : les journées d'un bloc haut reviennent dans la plage locale, avec toutes
 * leurs références. Le bloc de test commence à 2 100 000 000 (au-dessus de tout Id réel des fixtures).
 */
final class GamedayRenumberTest extends ApiTestCase
{
    private const BLOCK_START = 2100000000;
    private const OLD_A = 2100000001;
    private const OLD_B = 2100000005;

    private Connection $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = static::getContainer()->get(Connection::class);
        $this->cleanUp();
    }

    protected function tearDown(): void
    {
        $this->cleanUp();
        parent::tearDown();
    }

    private function cleanUp(): void
    {
        $this->db->executeStatement('DELETE FROM kp_journee WHERE Id >= ? OR Id_dupli >= ? OR Code_competition = ?', [self::BLOCK_START, self::BLOCK_START, 'TSTREN']);
        $this->db->executeStatement('DELETE FROM kp_journee_renumber');
        $this->db->executeStatement('DELETE FROM kp_match WHERE Libelle = ?', ['RENUM']);
        $this->db->executeStatement('DELETE FROM kp_evenement_journee WHERE Id_evenement = 998');
        $this->db->executeStatement('DELETE FROM kp_competition_equipe_journee WHERE Id = 997');
        $this->db->executeStatement('DELETE FROM kp_journal WHERE Users = ?', ['RENUM']);
        $this->db->executeStatement("DELETE FROM kp_designation WHERE role = 'RENUM'");
        $this->db->executeStatement("DELETE FROM kp_report WHERE type = 'RENUM'");
        $this->db->executeStatement("DELETE FROM kp_card_suspension WHERE regle = 'RENUM'");
        $this->db->executeStatement("DELETE FROM kp_user_mandat WHERE libelle = 'RENUM'");
        $this->db->executeStatement("UPDATE kp_user SET Filtre_journee = '' WHERE Code = 'TVIEW'");
        $this->db->executeStatement('DELETE FROM kp_tv WHERE Voie = 997');
    }

    private function maxLocalId(): int
    {
        return (int) $this->db->fetchOne('SELECT MAX(Id) FROM kp_journee WHERE Id < 19000001');
    }

    /** Deux journées hautes (Id_dupli d'une journée locale vers la plus haute) et une référence dans chaque table. */
    private function seedBlock(): void
    {
        foreach ([self::OLD_A, self::OLD_B] as $id) {
            $this->db->insert('kp_journee', ['Id' => $id, 'Code_competition' => 'TSTREN', 'Code_saison' => '2999', 'Date_debut' => '2999-05-01']);
        }
        $this->db->insert('kp_journee', ['Id' => 9990, 'Id_dupli' => self::OLD_B, 'Code_competition' => 'TSTREN', 'Code_saison' => '2999', 'Date_debut' => '2999-05-02']);
        $this->db->insert('kp_match', ['Id_journee' => self::OLD_B, 'Libelle' => 'RENUM']);
        $this->db->insert('kp_evenement_journee', ['Id_evenement' => 998, 'Id_journee' => self::OLD_A]);
        $this->db->insert('kp_competition_equipe_journee', ['Id' => 997, 'Id_journee' => self::OLD_B]);
        $this->db->insert('kp_journal', ['Users' => 'RENUM', 'Actions' => 'RENUM', 'Journees' => self::OLD_B]);
        $this->db->insert('kp_designation', ['saison' => '2999', 'role' => 'RENUM', 'perimetre_type' => 'JOURNEE', 'perimetre_id' => (string) self::OLD_B, 'matric' => 1]);
        $this->db->insert('kp_report', ['type' => 'RENUM', 'version_modele' => 1, 'perimetre_type' => 'JOURNEE', 'perimetre_id' => (string) self::OLD_B, 'saison' => '2999', 'saisi_par' => 'TADMIN']);
        $this->db->insert('kp_card_suspension', [
            'saison' => '2999', 'section' => 1, 'matric' => 1, 'carton_id' => 'RENUM', 'match_id' => 1, 'journee_id' => self::OLD_B,
            'code_competition' => 'TSTREN', 'regle' => 'RENUM', 'regles' => '[]', 'version_regles' => 1, 'decompte' => 1, 'matchs' => 1,
            'detectee_le' => '2999-01-01 00:00:00',
        ]);
        // 21000000015 contient OLD_A (2100000001) en préfixe : ce n'est pas la même journée.
        $this->db->insert('kp_user_mandat', ['user_code' => 'TVIEW', 'libelle' => 'RENUM', 'niveau' => 8, 'filtre_journee' => '10206,' . self::OLD_B . ',21000000015']);
        $this->db->executeStatement('UPDATE kp_user SET Filtre_journee = ? WHERE Code = ?', [(string) self::OLD_A, 'TVIEW']);
        $this->db->insert('kp_tv', ['Voie' => 997, 'Url' => 'https://kpi.localhost/live/overlay?journee=' . self::OLD_B . '&x=1']);
    }

    public function testBlockMovesBehindTheLocalRangeKeepingItsOrderAndItsReferences(): void
    {
        $this->seedBlock();
        $maxLocal = $this->maxLocalId();
        [$newA, $newB] = [$maxLocal + 1, $maxLocal + 2];

        $moved = (new GamedayRenumberer($this->db))->renumberFrom(self::BLOCK_START);

        self::assertSame(2, $moved);
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM kp_journee WHERE Id >= ?', [self::BLOCK_START]));
        self::assertSame([$newA, $newB], array_map('intval', $this->db->fetchFirstColumn("SELECT Id FROM kp_journee WHERE Code_competition = 'TSTREN' AND Id > 9990 ORDER BY Id")));
        self::assertSame($newB, (int) $this->db->fetchOne('SELECT Id_dupli FROM kp_journee WHERE Id = 9990'));
        self::assertSame($newB, (int) $this->db->fetchOne("SELECT Id_journee FROM kp_match WHERE Libelle = 'RENUM'"));
        self::assertSame($newA, (int) $this->db->fetchOne('SELECT Id_journee FROM kp_evenement_journee WHERE Id_evenement = 998'));
        self::assertSame($newB, (int) $this->db->fetchOne('SELECT Id_journee FROM kp_competition_equipe_journee WHERE Id = 997'));
        self::assertSame($newB, (int) $this->db->fetchOne("SELECT Journees FROM kp_journal WHERE Users = 'RENUM'"));
        self::assertSame((string) $newB, $this->db->fetchOne("SELECT perimetre_id FROM kp_designation WHERE role = 'RENUM'"));
        self::assertSame((string) $newB, $this->db->fetchOne("SELECT perimetre_id FROM kp_report WHERE type = 'RENUM'"));
        self::assertSame($newB, (int) $this->db->fetchOne("SELECT journee_id FROM kp_card_suspension WHERE regle = 'RENUM'"));
        self::assertSame("10206,$newB,21000000015", $this->db->fetchOne("SELECT filtre_journee FROM kp_user_mandat WHERE libelle = 'RENUM'"));
        self::assertSame((string) $newA, $this->db->fetchOne("SELECT Filtre_journee FROM kp_user WHERE Code = 'TVIEW'"));
        self::assertSame("https://kpi.localhost/live/overlay?journee=$newB&x=1", $this->db->fetchOne('SELECT Url FROM kp_tv WHERE Voie = 997'));
    }

    public function testMappingTableKeepsOldAndNewIds(): void
    {
        $this->seedBlock();
        $maxLocal = $this->maxLocalId();

        (new GamedayRenumberer($this->db))->renumberFrom(self::BLOCK_START);

        self::assertSame(
            [self::OLD_A => $maxLocal + 1, self::OLD_B => $maxLocal + 2],
            array_map('intval', $this->db->fetchAllKeyValue('SELECT old_id, new_id FROM kp_journee_renumber ORDER BY old_id'))
        );
    }

    public function testReplayChangesNothing(): void
    {
        $this->seedBlock();
        $renumberer = new GamedayRenumberer($this->db);
        $renumberer->renumberFrom(self::BLOCK_START);
        $snapshot = $this->db->fetchAllAssociative('SELECT Id, Id_dupli FROM kp_journee ORDER BY Id');

        self::assertSame(0, $renumberer->renumberFrom(self::BLOCK_START));
        self::assertSame($snapshot, $this->db->fetchAllAssociative('SELECT Id, Id_dupli FROM kp_journee ORDER BY Id'));
    }

    public function testNoOrphanIsLeftBehind(): void
    {
        $this->seedBlock();

        (new GamedayRenumberer($this->db))->renumberFrom(self::BLOCK_START);

        foreach (['kp_match' => 'Id_journee', 'kp_evenement_journee' => 'Id_journee', 'kp_competition_equipe_journee' => 'Id_journee'] as $table => $column) {
            self::assertSame(0, (int) $this->db->fetchOne(
                "SELECT COUNT(*) FROM $table t LEFT JOIN kp_journee j ON j.Id = t.$column WHERE j.Id IS NULL AND t.$column >= ?",
                [self::BLOCK_START]
            ), $table);
        }
    }
}
