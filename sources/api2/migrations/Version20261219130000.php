<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Game\MatchRenumberer;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * MATCH_ID_RENUMBERING.md : `kp_match.Id` repasse en 1…N (ordre date puis Id) avec toutes ses références. Les matchs de
 * 2026 et après gardent leur ancien Id dans `kp_match_renumber` (feuilles imprimées : QR code et Id en dessous).
 *
 * Idempotente : la table est créée IF NOT EXISTS, rejouer ne change rien (correspondance non vide, ou Id déjà compacts).
 * Non transactionnelle : le DDL valide implicitement ; la renumérotation ouvre sa propre transaction SQL.
 */
final class Version20261219130000 extends AbstractMigration
{
    private const KEEP_OLD_ID_FROM = '2026-01-01';

    public function isTransactional(): bool
    {
        return false;
    }

    public function getDescription(): string
    {
        return 'Matchs : renumérote kp_match.Id de 1 à N avec ses références, garde la correspondance des matchs de 2026+.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS kp_match_renumber (
                old_id INT UNSIGNED NOT NULL,
                new_id INT UNSIGNED NOT NULL,
                renumbered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (old_id),
                UNIQUE KEY uniq_match_renumber_new (new_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function postUp(Schema $schema): void
    {
        $renumberer = new MatchRenumberer($this->connection);

        // Transaction SQL brute (comme la renumérotation des journées) : le DDL précédent a validé la transaction DBAL.
        $this->connection->executeStatement('START TRANSACTION');
        try {
            $renumberer->renumber(self::KEEP_OLD_ID_FROM);
            $this->connection->executeStatement('COMMIT');
        } catch (\Throwable $e) {
            $this->connection->executeStatement('ROLLBACK');
            throw $e;
        }
        $renumberer->resetAutoIncrement();
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Restaurer la base ; kp_match_renumber garde la correspondance ancien → nouvel Id des matchs de 2026+.');
    }
}
