<?php

namespace App\Game;

use Doctrine\DBAL\Connection;

/**
 * Compacte `kp_match.Id` en 1…N (ordre `Date_match`, puis Id d'origine) avec toutes ses références
 * (MATCH_ID_RENUMBERING.md § 2 et § 3). Seuls les matchs dont la date est ≥ la date de coupe gardent leur ancien Id
 * dans `kp_match_renumber` : ce sont ceux dont une feuille imprimée peut circuler.
 *
 * Ne gère PAS la transaction : l'appelant l'ouvre (la migration en SQL brut, un test avec `beginWrites`) pour que
 * l'ensemble soit tout-ou-rien. `resetAutoIncrement()` est à part : le DDL valide implicitement la transaction.
 */
final class MatchRenumberer
{
    private const MAPPING_TABLE = 'kp_match_renumber';
    private const TEMPORARY_MAP = 'tmp_match_map';
    private const JOURNAL_CHUNK = 2000;
    private const JOURNAL_UPDATE_BATCH = 200;

    /** @var array<string, string> table => colonne portant un Id de match (entier) */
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
        'scoring_direct_display' => 'id_match',
        'scoring_live_clock' => 'id_match',
        'scoring_live_event' => 'id_match',
        'scoring_live_shotclock_log' => 'id_match',
        'scoring_live_stat' => 'id_match',
        'scoring_live_state' => 'id_match',
        'scoring_outbox' => 'id_match',
    ];

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param string $keepMappingFrom date `AAAA-MM-JJ` : les matchs de cette date ou après gardent leur ancien Id
     *
     * @return int nombre de matchs dont l'Id a changé (0 si rien à faire)
     *
     * @throws \RuntimeException si un ancien Id gardé pourrait être pris pour un Id actuel (rien n'est écrit)
     */
    public function renumber(string $keepMappingFrom): int
    {
        if ((int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::MAPPING_TABLE) > 0) {
            return 0;
        }

        $this->buildTemporaryMap($keepMappingFrom);
        try {
            $moving = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::TEMPORARY_MAP . ' WHERE old_id <> new_id');
            if ($moving === 0) {
                return 0;
            }
            $this->assertKeptOldIdsAreNotCurrentIds();

            $this->connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
            try {
                $this->deleteRowsOfNoMatch();
                $this->applyMap();
                $this->rewriteJournal();
            } finally {
                $this->connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
            }
            $this->connection->executeStatement(
                sprintf('INSERT INTO %s (old_id, new_id) SELECT old_id, new_id FROM %s WHERE kept = 1', self::MAPPING_TABLE, self::TEMPORARY_MAP)
            );
        } finally {
            $this->connection->executeStatement('DROP TEMPORARY TABLE ' . self::TEMPORARY_MAP);
        }

        return $moving;
    }

    /** Le prochain match créé reçoit `N + 1`. À appeler après le COMMIT (le DDL valide la transaction en cours). */
    public function resetAutoIncrement(): void
    {
        $next = (int) $this->connection->fetchOne('SELECT COALESCE(MAX(Id), 0) + 1 FROM kp_match');
        $this->connection->executeStatement(sprintf('ALTER TABLE kp_match AUTO_INCREMENT = %d', $next));
    }

    private function buildTemporaryMap(string $keepMappingFrom): void
    {
        $this->connection->executeStatement(sprintf(
            'CREATE TEMPORARY TABLE %s (old_id INT UNSIGNED NOT NULL PRIMARY KEY, new_id INT UNSIGNED NOT NULL, kept TINYINT NOT NULL)',
            self::TEMPORARY_MAP
        ));
        $this->connection->executeStatement(
            sprintf(
                'INSERT INTO %s (old_id, new_id, kept)
                 SELECT Id, ROW_NUMBER() OVER (ORDER BY Date_match, Id), IF(Date_match >= ?, 1, 0) FROM kp_match',
                self::TEMPORARY_MAP
            ),
            [$keepMappingFrom]
        );
    }

    /** Un ancien Id gardé ≤ N serait ambigu : l'Id actuel d'un autre match. Refus avant toute écriture. */
    private function assertKeptOldIdsAreNotCurrentIds(): void
    {
        // Deux requêtes : une table temporaire ne peut pas être rouverte dans une même requête.
        $last = (int) $this->connection->fetchOne(sprintf('SELECT MAX(new_id) FROM %s', self::TEMPORARY_MAP));
        $ambiguous = (int) $this->connection->fetchOne(
            sprintf('SELECT COUNT(*) FROM %s WHERE kept = 1 AND old_id <= ?', self::TEMPORARY_MAP),
            [$last]
        );
        if ($ambiguous > 0) {
            throw new \RuntimeException(sprintf(
                '%d ancien Id de match à garder seraient confondus avec un Id actuel (ancien Id ≤ nombre de matchs) : renumérotation refusée.',
                $ambiguous
            ));
        }
    }

    /** Une ligne dont le match n'existe plus serait, après la renumérotation, rattachée à un autre match. */
    private function deleteRowsOfNoMatch(): void
    {
        foreach ($this->existingReferences() as $table => $column) {
            $this->connection->executeStatement(sprintf(
                'DELETE t FROM %1$s t LEFT JOIN %2$s m ON m.old_id = t.%3$s WHERE t.%3$s IS NOT NULL AND m.old_id IS NULL',
                $table,
                self::TEMPORARY_MAP,
                $column
            ));
        }
    }

    /**
     * Les tables de sauvegarde (`kp_match_detail_old`) n'existent pas partout : on ne traite que celles qui sont là.
     *
     * @return array<string, string>
     */
    private function existingReferences(): array
    {
        $present = $this->connection->fetchFirstColumn(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = ?',
            ['BASE TABLE']
        );
        $present = array_map('strtolower', $present);

        return array_filter(self::REFERENCES, static fn (string $table): bool => in_array($table, $present, true), ARRAY_FILTER_USE_KEY);
    }

    /**
     * Deux passes : d'abord vers `nouvel Id + décalage` (au-dessus de tout Id d'origine, donc sans collision), puis
     * on retire le décalage. Un match qui garde son Id n'est pas touché.
     */
    private function applyMap(): void
    {
        $shift = (int) $this->connection->fetchOne(sprintf('SELECT MAX(old_id) + 1 FROM %s', self::TEMPORARY_MAP));
        $last = (int) $this->connection->fetchOne(sprintf('SELECT MAX(new_id) FROM %s', self::TEMPORARY_MAP));

        $targets = ['kp_match' => 'Id'] + $this->existingReferences();
        foreach ($targets as $table => $column) {
            $this->connection->executeStatement(
                sprintf(
                    'UPDATE %1$s t JOIN %2$s m ON t.%3$s = m.old_id SET t.%3$s = m.new_id + %4$d WHERE m.old_id <> m.new_id',
                    $table,
                    self::TEMPORARY_MAP,
                    $column,
                    $shift
                )
            );
        }
        foreach ($targets as $table => $column) {
            $this->connection->executeStatement(
                sprintf('UPDATE %1$s SET %2$s = %2$s - %3$d WHERE %2$s > %3$d AND %2$s <= %4$d', $table, $column, $shift, $shift + $last)
            );
        }
    }

    /**
     * `kp_journal.Matchs` : liste d'Id séparés par des virgules ; 7954 n'est pas 79540. Lecture par blocs et mises à
     * jour groupées : 230 000 lignes en prod, une requête par ligne épuiserait la mémoire du mode debug.
     */
    private function rewriteJournal(): void
    {
        $map = array_map('intval', $this->connection->fetchAllKeyValue(
            sprintf('SELECT old_id, new_id FROM %s WHERE old_id <> new_id', self::TEMPORARY_MAP)
        ));

        $lastId = 0;
        while (true) {
            $rows = $this->connection->fetchAllKeyValue(
                sprintf("SELECT Id, Matchs FROM kp_journal WHERE Id > ? AND Matchs REGEXP '[0-9]' ORDER BY Id LIMIT %d", self::JOURNAL_CHUNK),
                [$lastId]
            );
            if ($rows === []) {
                return;
            }
            $lastId = (int) array_key_last($rows);

            $changed = [];
            foreach ($rows as $id => $list) {
                $rewritten = preg_replace_callback(
                    '/(?<!\d)\d+(?!\d)/',
                    static fn (array $m): string => (string) ($map[(int) $m[0]] ?? $m[0]),
                    (string) $list
                );
                if ($rewritten !== $list) {
                    $changed[(int) $id] = $rewritten;
                }
            }
            foreach (array_chunk($changed, self::JOURNAL_UPDATE_BATCH, true) as $batch) {
                $this->updateJournalBatch($batch);
            }
        }
    }

    /** @param array<int, string> $batch Id de journal => liste réécrite */
    private function updateJournalBatch(array $batch): void
    {
        $cases = implode(' ', array_fill(0, count($batch), 'WHEN ? THEN ?'));
        $params = [];
        foreach ($batch as $id => $list) {
            array_push($params, $id, $list);
        }
        $sql = sprintf('UPDATE kp_journal SET Matchs = CASE Id %s END WHERE Id IN (%s)', $cases, implode(',', array_fill(0, count($batch), '?')));
        $values = [...$params, ...array_keys($batch)];

        // PDO natif : le journal de requêtes du mode debug garderait chaque lot en mémoire (migration en dev : 128 Mo).
        $native = $this->connection->getNativeConnection();
        if ($native instanceof \PDO) {
            $native->prepare($sql)->execute($values);

            return;
        }
        $this->connection->executeStatement($sql, $values);
    }
}
