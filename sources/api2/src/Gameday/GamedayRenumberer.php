<?php

namespace App\Gameday;

use Doctrine\DBAL\Connection;

/**
 * Ramène dans la plage locale les journées dont l'Id est ≥ un seuil (blocs créés par l'ancienne copie de saison api2),
 * dans l'ordre de leurs Id d'origine, avec toutes les références (GAMEDAY_ID_GENERATOR.md § 2.4 et § 5, option B).
 *
 * Idempotent : la correspondance ancien → nouvel Id est figée dans `kp_journee_renumber` au premier passage, rejouer
 * ne touche plus rien. Cette table sert ensuite à rediriger les anciens liens.
 */
final class GamedayRenumberer
{
    private const MAPPING_TABLE = 'kp_journee_renumber';

    /** @var array<string, string> table => colonne portant un Id de journée (entier) */
    private const INTEGER_REFERENCES = [
        'kp_journee' => 'Id_dupli',
        'kp_match' => 'Id_journee',
        'kp_evenement_journee' => 'Id_journee',
        'kp_competition_equipe_journee' => 'Id_journee',
        'kp_card_suspension' => 'journee_id',
        'kp_journal' => 'Journees',
    ];

    /** Tables de rattachement dont une ligne orpheline casserait une clé étrangère. */
    private const FOREIGN_KEY_TABLES = ['kp_match', 'kp_evenement_journee', 'kp_competition_equipe_journee'];

    /** @var list<string> tables à périmètre (`perimetre_type = 'JOURNEE'`, `perimetre_id` texte) */
    private const PERIMETER_TABLES = ['kp_designation', 'kp_report'];

    /** @var list<array{table: string, key: string, column: string}> colonnes de texte contenant des Id de journée */
    private const TEXT_REFERENCES = [
        ['table' => 'kp_user', 'key' => 'Code', 'column' => 'Filtre_journee'],
        ['table' => 'kp_user_mandat', 'key' => 'id', 'column' => 'filtre_journee'],
        ['table' => 'kp_tv', 'key' => 'Voie', 'column' => 'Url'],
    ];

    private readonly GamedayIdGenerator $ids;

    public function __construct(private readonly Connection $connection)
    {
        $this->ids = new GamedayIdGenerator($connection);
    }

    /**
     * @return int nombre de journées renumérotées (0 si rien à faire)
     *
     * @throws \RuntimeException si la plage locale ne peut pas accueillir le bloc, ou si une référence reste orpheline
     */
    public function renumberFrom(int $firstId): int
    {
        // Transaction SQL brute : appelée depuis une migration, le DDL précédent a déjà validé la transaction DBAL,
        // et un SAVEPOINT échouerait. À appeler hors de toute transaction ouverte (START TRANSACTION la validerait).
        $this->connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        $this->connection->executeStatement('START TRANSACTION');
        try {
            $this->fillMapping($firstId);
            $moved = $this->applyMapping($firstId);
            $this->connection->executeStatement('COMMIT');
        } catch (\Throwable $e) {
            $this->connection->executeStatement('ROLLBACK');
            throw $e;
        } finally {
            $this->connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        }

        return $moved;
    }

    private function fillMapping(int $firstId): void
    {
        if ((int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::MAPPING_TABLE) > 0) {
            return;
        }

        $oldIds = array_map('intval', $this->connection->fetchFirstColumn('SELECT Id FROM kp_journee WHERE Id >= ? ORDER BY Id', [$firstId]));
        $maxLocalId = $this->ids->highestLocalId();

        if ($maxLocalId + count($oldIds) >= GamedayIdGenerator::FIRST_FEDERAL_ID) {
            throw new \RuntimeException('Plage locale des identifiants de journée trop pleine pour accueillir le bloc.');
        }

        foreach ($oldIds as $rank => $oldId) {
            $this->connection->insert(self::MAPPING_TABLE, ['old_id' => $oldId, 'new_id' => $maxLocalId + $rank + 1]);
        }
    }

    private function applyMapping(int $firstId): int
    {
        $mapping = array_map('intval', $this->connection->fetchAllKeyValue('SELECT old_id, new_id FROM ' . self::MAPPING_TABLE));

        foreach (self::INTEGER_REFERENCES as $table => $column) {
            $this->connection->executeStatement(
                sprintf('UPDATE %1$s t JOIN %2$s m ON t.%3$s = m.old_id SET t.%3$s = m.new_id', $table, self::MAPPING_TABLE, $column)
            );
        }
        foreach (self::PERIMETER_TABLES as $table) {
            foreach ($mapping as $oldId => $newId) {
                $this->connection->executeStatement(
                    sprintf("UPDATE %s SET perimetre_id = ? WHERE perimetre_type = 'JOURNEE' AND perimetre_id = ?", $table),
                    [(string) $newId, (string) $oldId]
                );
            }
        }
        foreach (self::TEXT_REFERENCES as $reference) {
            $this->rewriteTextReferences($reference['table'], $reference['key'], $reference['column'], $mapping);
        }

        // La clé primaire en dernier : les références ci-dessus sont déjà passées au nouvel Id.
        $moved = $this->connection->executeStatement(
            sprintf('UPDATE kp_journee j JOIN %s m ON j.Id = m.old_id SET j.Id = m.new_id', self::MAPPING_TABLE)
        );

        $this->assertNoOrphan($firstId);

        return (int) $moved;
    }

    /**
     * Remplace les Id entiers d'un texte (liste ou URL) : 21000000015 n'est pas 2100000001.
     *
     * @param array<int, int> $mapping
     */
    private function rewriteTextReferences(string $table, string $key, string $column, array $mapping): void
    {
        $rows = $this->connection->fetchAllAssociative(sprintf("SELECT %s AS k, %s AS v FROM %s WHERE %s <> ''", $key, $column, $table, $column));
        foreach ($rows as $row) {
            $rewritten = preg_replace_callback(
                '/(?<!\d)\d+(?!\d)/',
                static fn (array $m): string => (string) ($mapping[(int) $m[0]] ?? $m[0]),
                (string) $row['v']
            );
            if ($rewritten !== $row['v']) {
                $this->connection->update($table, [$column => $rewritten], [$key => $row['k']]);
            }
        }
    }

    private function assertNoOrphan(int $firstId): void
    {
        foreach (self::FOREIGN_KEY_TABLES as $table) {
            $column = self::INTEGER_REFERENCES[$table];
            $leftover = (int) $this->connection->fetchOne(
                sprintf('SELECT COUNT(*) FROM %1$s t LEFT JOIN kp_journee j ON j.Id = t.%2$s WHERE t.%2$s >= ? AND j.Id IS NULL', $table, $column),
                [$firstId]
            );
            if ($leftover > 0) {
                throw new \RuntimeException(sprintf('%d ligne(s) de %s référencent encore une journée renumérotée sans correspondance.', $leftover, $table));
            }
        }
    }
}
