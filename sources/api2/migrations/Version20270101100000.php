<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Incrustation directe (DOC/specs/FEATURE_DIRECT_OVERLAY.md) : match envoyé par la console Scoring sur un canal, sans
 * événement ni jeton. Idempotent.
 */
final class Version20270101100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Incrustation directe : table scoring_direct_display (canal → match à l\'antenne).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS scoring_direct_display (
                channel VARCHAR(100) NOT NULL COMMENT 'par défaut <lieu>-<terrain>, jamais redécoupé',
                id_match INT NOT NULL COMMENT 'kp_match.Id',
                active TINYINT(1) NOT NULL DEFAULT 1,
                sent_by VARCHAR(50) NOT NULL COMMENT 'kp_user.Code',
                sent_at DATETIME NOT NULL,
                expires_at DATETIME NOT NULL,
                PRIMARY KEY (channel),
                KEY idx_match (id_match)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS scoring_direct_display');
    }
}
