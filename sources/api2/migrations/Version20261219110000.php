<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Gameday\GamedayRenumberer;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Option B de DOC/developer/archive/features/GAMEDAY_ID_GENERATOR.md : les journées créées par l'ancienne copie de saison
 * api2 (Id ≥ 1 809 654 885, graine 2013 comprise) reviennent dans la plage locale, avec toutes leurs références.
 * La correspondance ancien → nouvel Id reste dans `kp_journee_renumber` (redirection des anciens liens).
 *
 * Idempotente : la table est créée IF NOT EXISTS, la correspondance n'est remplie qu'une fois et rejouer ne change
 * rien. Non transactionnelle : le DDL valide implicitement ; le renuméroteur gère sa propre transaction.
 */
final class Version20261219110000 extends AbstractMigration
{
    private const FIRST_BLOCK_ID = 1809654885;

    public function isTransactional(): bool
    {
        return false;
    }

    public function getDescription(): string
    {
        return 'Journées : renumérote le bloc haut (Id >= 1809654885) dans la plage locale et garde la correspondance.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS kp_journee_renumber (
                old_id INT(11) NOT NULL,
                new_id INT(11) NOT NULL,
                renumbered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (old_id),
                UNIQUE KEY uniq_journee_renumber_new (new_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function postUp(Schema $schema): void
    {
        (new GamedayRenumberer($this->connection))->renumberFrom(self::FIRST_BLOCK_ID);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Restaurer la base ; kp_journee_renumber garde la correspondance ancien → nouvel Id.');
    }
}
