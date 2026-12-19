<?php

namespace App\Tests\Integration;

use App\Game\MatchRenumberer;
use App\Game\RenumberedMatches;
use Doctrine\DBAL\Connection;

/**
 * MATCH_ID_RENUMBERING.md : tous les matchs reviennent à 1…N (ordre date puis Id), avec leurs références ; seuls les
 * matchs récents gardent leur ancien Id (feuilles imprimées). Chaque test rejoue la renumérotation sur les fixtures
 * dans une transaction annulée à la fin.
 */
final class MatchRenumberTest extends ApiTestCase
{
    /** Coupe qui ne garde aucun ancien Id. */
    private const NO_MAPPING = '2999-12-31';
    private const KEEP_ALL = '2000-01-01';

    /** Tables qui portent un Id de match, hors journal : table => colonne. */
    private const REFERENCES = [
        'kp_match_detail' => 'Id_match',
        'kp_match_joueur' => 'Id_match',
        'kp_chrono' => 'IdMatch',
        'kp_match_detail_old' => 'Id_match',
        'kp_match_card' => 'match_id',
        'kp_match_insight' => 'match_id',
        'kp_match_medal' => 'match_id',
        'kp_match_referee' => 'match_id',
        'kp_medal_share' => 'match_id',
        'kp_card_suspension' => 'match_id',
        'kp_stats' => 'game',
        'scoring_live_clock' => 'id_match',
        'scoring_live_event' => 'id_match',
        'scoring_live_shotclock_log' => 'id_match',
        'scoring_live_stat' => 'id_match',
        'scoring_live_state' => 'id_match',
        'scoring_outbox' => 'id_match',
    ];

    private Connection $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = $this->beginWrites();
    }

    /** @return array<string, string> les tables de REFERENCES présentes dans la base de test */
    private function references(): array
    {
        $present = array_map('strtolower', $this->db->fetchFirstColumn('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'));

        return array_filter(self::REFERENCES, static fn (string $table): bool => in_array($table, $present, true), ARRAY_FILTER_USE_KEY);
    }

    /** @return list<int> anciens Id dans l'ordre attendu des nouveaux (1, 2, 3…) */
    private function expectedOrder(): array
    {
        return array_map('intval', $this->db->fetchFirstColumn('SELECT Id FROM kp_match ORDER BY Date_match, Id'));
    }

    /** @return array<int, int> Id de match => nombre de lignes de $table qui le référencent */
    private function countsByMatch(string $table, string $column): array
    {
        return array_map('intval', $this->db->fetchAllKeyValue(sprintf('SELECT %2$s, COUNT(*) FROM %1$s GROUP BY %2$s', $table, $column)));
    }

    private function renumber(string $keepMappingFrom = self::NO_MAPPING): int
    {
        return (new MatchRenumberer($this->db))->renumber($keepMappingFrom);
    }

    public function testMatchesAreNumberedFromOneWithoutGapInDateThenIdOrder(): void
    {
        $order = $this->expectedOrder();
        self::assertGreaterThan(1, count($order));

        $moved = $this->renumber();

        self::assertSame(count($order), $moved);
        self::assertSame(range(1, count($order)), array_map('intval', $this->db->fetchFirstColumn('SELECT Id FROM kp_match ORDER BY Id')));
        $dates = $this->db->fetchFirstColumn('SELECT Date_match FROM kp_match ORDER BY Id');
        $sorted = $dates;
        sort($sorted);
        self::assertSame($sorted, $dates);
    }

    public function testEveryReferenceFollowsItsMatch(): void
    {
        $order = $this->expectedOrder();
        $newIdOf = array_flip($order);
        $before = [];
        foreach ($this->references() as $table => $column) {
            $before[$table] = $this->countsByMatch($table, $column);
        }

        $this->renumber();

        $seen = 0;
        foreach ($this->references() as $table => $column) {
            $expected = [];
            foreach ($before[$table] as $oldId => $count) {
                if (isset($newIdOf[$oldId])) {
                    $expected[$newIdOf[$oldId] + 1] = $count;
                }
            }
            ksort($expected);
            $after = $this->countsByMatch($table, $column);
            ksort($after);
            self::assertSame($expected, $after, $table);
            $seen += array_sum($expected);
        }
        self::assertGreaterThan(0, $seen, 'les fixtures doivent porter au moins une référence');
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM kp_match_detail d LEFT JOIN kp_match m ON m.Id = d.Id_match WHERE m.Id IS NULL'));
    }

    public function testRowsThatPointedToNoMatchAreRemovedInsteadOfBeingAttachedToAnotherOne(): void
    {
        $this->db->insert('kp_match_referee', ['match_id' => 2000000000, 'referee_matric' => 1, 'role' => 'principal']);

        $this->renumber();

        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM kp_match_referee WHERE match_id = 2000000000'));
    }

    public function testJournalListsAreRewrittenIdById(): void
    {
        $order = $this->expectedOrder();
        $oldId = $order[2];
        $lookalike = $oldId * 10;
        $this->db->insert('kp_journal', ['Users' => 'RENUM', 'Actions' => 'RENUM', 'Matchs' => $oldId . ',' . $lookalike]);

        $this->renumber();

        self::assertSame('3,' . $lookalike, $this->db->fetchOne("SELECT Matchs FROM kp_journal WHERE Users = 'RENUM'"));
    }

    public function testOnlyRecentMatchesKeepTheirOldIdInTheMapping(): void
    {
        $this->db->executeStatement('DELETE FROM kp_match_renumber');
        $recent = array_map('intval', $this->db->fetchFirstColumn('SELECT Id FROM kp_match WHERE Date_match >= ?', [self::KEEP_ALL]));
        self::assertNotEmpty($recent);
        // Les anciens Id doivent rester > N pour ne jamais être pris pour un Id actuel : on pousse les récents au-dessus.
        $shift = 1000000;
        $this->db->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($recent as $id) {
            foreach ($this->references() + ['kp_match' => 'Id'] as $table => $column) {
                $this->db->executeStatement(sprintf('UPDATE %1$s SET %2$s = %2$s + ? WHERE %2$s = ?', $table, $column), [$shift, $id]);
            }
        }
        $this->db->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        $order = $this->expectedOrder();

        $this->renumber(self::KEEP_ALL);

        $mapping = array_map('intval', $this->db->fetchAllKeyValue('SELECT old_id, new_id FROM kp_match_renumber'));
        self::assertCount(count($recent), $mapping);
        foreach ($recent as $id) {
            self::assertSame(array_search($id + $shift, $order, true) + 1, $mapping[$id + $shift]);
        }
    }

    public function testRenumberingRefusesAKeptOldIdThatCouldBeTakenForACurrentOne(): void
    {
        // Un match récent d'Id 1 : son ancien Id serait aussi l'Id actuel d'un autre match.
        $this->db->executeStatement('DELETE FROM kp_match_renumber');
        $this->db->executeStatement("INSERT INTO kp_match (Id, Id_journee, Date_match) SELECT 1, Id_journee, '2026-01-01' FROM kp_match LIMIT 1");
        $before = $this->expectedOrder();

        try {
            $this->renumber(self::KEEP_ALL);
            self::fail('Une exception était attendue');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('ancien Id', $e->getMessage());
        }

        self::assertSame($before, $this->expectedOrder());
    }

    public function testReplayingTheRenumberingChangesNothing(): void
    {
        $this->renumber();
        $after = $this->db->fetchFirstColumn('SELECT Id FROM kp_match ORDER BY Id');

        self::assertSame(0, $this->renumber());
        self::assertSame($after, $this->db->fetchFirstColumn('SELECT Id FROM kp_match ORDER BY Id'));
    }

    public function testRenumberedGameIsResolvedFromItsOldId(): void
    {
        $this->db->executeStatement('DELETE FROM kp_match_renumber');
        $this->db->insert('kp_match_renumber', ['old_id' => 2000000001, 'new_id' => 77]);
        $resolver = new RenumberedMatches($this->db);

        self::assertSame(77, $resolver->currentId(2000000001));
        self::assertNull($resolver->currentId(2000000002));
    }
}
