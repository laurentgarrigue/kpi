<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Partage des médailles (FEATURE_MEDAL_SHARING.md § 11.1) : registre des jetons des attributions. Une ligne par clé
 * naturelle, remplie au calcul des médailles d'un match et jamais supprimée (un lien déjà partagé doit toujours
 * répondre). Les attributions déjà calculées y entrent au prochain passage de app:match-medals:sync.
 * Idempotente (IF NOT EXISTS).
 */
final class Version20261217100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Médailles : registre des jetons de partage (kp_medal_share).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS kp_medal_share (
              token char(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'Jeton base62 dérivé de la clé naturelle (HMAC)',
              natural_key varchar(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT '{match}-{code}-{t|p|r}-{côté ou licence}-{rang}',
              match_id int(10) unsigned NOT NULL,
              code varchar(40) NOT NULL,
              created_at datetime NOT NULL,
              PRIMARY KEY (token),
              UNIQUE KEY uniq_medal_share_key (natural_key),
              KEY idx_medal_share_match (match_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS kp_medal_share');
    }
}
