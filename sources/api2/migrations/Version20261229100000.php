<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ententes entre clubs sorties du classement national des clubs (DOC/specs/PAGE_ENTENTES.md § 6) : `kp_entente` reprend
 * les lignes de `kp_club_ranking_entente`. L'ancienne table n'est plus lue ; elle reste le temps d'une version, pour
 * un retour arrière du code. Idempotent.
 */
final class Version20261229100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ententes entre clubs : table kp_entente, reprise de kp_club_ranking_entente.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS kp_entente (
                season CHAR(4) NOT NULL,
                team_number INT NOT NULL COMMENT 'kp_equipe.Numero',
                club_code VARCHAR(6) NOT NULL COMMENT 'club associé au club de l''équipe',
                PRIMARY KEY (season, team_number, club_code)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
        $this->addSql('INSERT IGNORE INTO kp_entente (season, team_number, club_code)
            SELECT season, team_number, club_code FROM kp_club_ranking_entente');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS kp_entente');
    }
}
