<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Réglages des incrustations (DOC/specs/FEATURE_DIRECT_OVERLAY.md § 5bis) : blocs, format des noms et langue, et réglages
 * des canaux directs (id_event = 0, pitch = canal). Idempotent.
 *
 * scoring_display_settings vient d'un script historique (SQL/migrations/2026-07-29_scoring_display_settings.sql), perdu
 * quand la base est rechargée depuis la production : la table est donc créée si elle manque.
 */
final class Version20270101110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Incrustations : blocs, format des noms, langue et réglages des canaux directs (scoring_display_settings).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `scoring_display_settings` (
              `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
              `id_event` int(10) UNSIGNED NOT NULL,
              `pitch` varchar(100) DEFAULT NULL,
              `halftime_score_delay` int(11) DEFAULT NULL,
              `final_score_delay` int(11) DEFAULT NULL,
              `final_score_duration` int(11) DEFAULT NULL,
              `next_game_delay` int(11) DEFAULT NULL,
              `next_game_duration` int(11) DEFAULT NULL,
              `background` varchar(30) DEFAULT NULL,
              `style_id` varchar(50) DEFAULT NULL,
              `updated_at` datetime(3) NOT NULL DEFAULT current_timestamp(3) ON UPDATE current_timestamp(3),
              PRIMARY KEY (`id`),
              UNIQUE KEY `uq_scoring_display` (`id_event`,`pitch`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            SQL);

        // NULL = hériter, comme les autres colonnes.
        $this->addSql(<<<'SQL'
            ALTER TABLE `scoring_display_settings`
              MODIFY COLUMN `pitch` varchar(100) DEFAULT NULL COMMENT 'terrain, ou canal direct si id_event = 0',
              ADD COLUMN IF NOT EXISTS `blocks` varchar(100) DEFAULT NULL COMMENT 'blocs affichés, séparés par des virgules' AFTER `next_game_duration`,
              ADD COLUMN IF NOT EXISTS `team_format` varchar(10) DEFAULT NULL COMMENT 'club ou inter' AFTER `blocks`,
              ADD COLUMN IF NOT EXISTS `lang` varchar(5) DEFAULT NULL AFTER `team_format`
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DELETE FROM `scoring_display_settings` WHERE `id_event` = 0');
        $this->addSql(<<<'SQL'
            ALTER TABLE `scoring_display_settings`
              DROP COLUMN IF EXISTS `blocks`,
              DROP COLUMN IF EXISTS `team_format`,
              DROP COLUMN IF EXISTS `lang`,
              MODIFY COLUMN `pitch` varchar(30) DEFAULT NULL
            SQL);
    }
}
