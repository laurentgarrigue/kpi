<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Statistiques étendues de la console Scoring : côtés du terrain, tirs/arrêts, historique du chrono de tir.
 *
 * Remplace les scripts SQL/migrations/2026-11-2{8,9}_scoring_live_*.sql (supprimés). Specs :
 * DOC/specs/PAGE_SCORING.md §0.18 et §0.19, DOC/specs/FEATURE_EXTENDED_STATS.md §2 et §7.
 *
 * scoring_live_state vient d'un script historique (SQL/migrations/2026-07-27_scoring_live_tables.sql), appliqué
 * à la main et peut-être absent de la base. On la crée donc ici avec sa forme finale si elle manque (le script
 * historique la laissera alors intacte), puis on ajoute les colonnes si elle existait déjà. Tout est idempotent.
 */
final class Version20261206120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Scoring : côtés du terrain (scoring_live_state.sides_*), tirs/arrêts (scoring_live_stat), '
            . 'historique du chrono de tir (scoring_live_shotclock_log).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `scoring_live_state` (
              `id_match` int(10) UNSIGNED NOT NULL,
              `score_a` int(11) NOT NULL DEFAULT 0,
              `score_b` int(11) NOT NULL DEFAULT 0,
              `periode` varchar(4) NOT NULL DEFAULT 'M1',
              `statut` enum('ATT','ON','END') NOT NULL DEFAULT 'ATT',
              `heure_fin` time DEFAULT NULL,
              `sides_start` enum('A_LEFT','A_RIGHT') DEFAULT NULL,
              `sides_overrides` varchar(255) NOT NULL DEFAULT '',
              `active_source` enum('MANUAL','HARDWARE','SCORE_ONLY','IMPORT') NOT NULL DEFAULT 'MANUAL',
              `promoted_at` datetime(3) DEFAULT NULL,
              `tick` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
              `updated_at` datetime(3) NOT NULL DEFAULT current_timestamp(3) ON UPDATE current_timestamp(3),
              PRIMARY KEY (`id_match`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            SQL);

        // Côtés courants non stockés : calculés depuis le côté de départ, la période et les inversions manuelles
        // (ScoringRules::sidesFor). sides_start NULL tant que la table ne l'a pas vérifié au coup d'envoi.
        $this->addSql(<<<'SQL'
            ALTER TABLE `scoring_live_state`
              ADD COLUMN IF NOT EXISTS `sides_start` enum('A_LEFT','A_RIGHT') DEFAULT NULL AFTER `heure_fin`,
              ADD COLUMN IF NOT EXISTS `sides_overrides` varchar(255) NOT NULL DEFAULT '' AFTER `sides_start`
            SQL);

        // Table dédiée, hors scoring_live_event : les tirs et arrêts ne doivent alimenter ni kp_match_detail,
        // ni v_match_detail (médailles, suspensions, désignations), ni la feuille de match.
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `scoring_live_stat` (
              `uid` varchar(32) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
              `id_match` int(10) UNSIGNED NOT NULL,
              `kind` enum('SHOT','SAVE') NOT NULL,
              `periode` varchar(4) DEFAULT NULL,
              `temps` time DEFAULT NULL,
              `team` char(1) NOT NULL DEFAULT '',
              `id_player` varchar(25) DEFAULT NULL,
              `numero` varchar(4) DEFAULT NULL,
              `created_at` datetime(3) NOT NULL DEFAULT current_timestamp(3),
              PRIMARY KEY (`uid`),
              KEY `idx_scoring_stat_match` (`id_match`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            SQL);

        // Historique en ajout seul des commandes du chrono de tir (possession reconstruite après le match).
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `scoring_live_shotclock_log` (
              `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
              `id_match` int(10) UNSIGNED NOT NULL,
              `periode` varchar(4) NOT NULL,
              `remaining_ms` int(10) UNSIGNED NOT NULL,
              `command` enum('START60','START40','STOP') NOT NULL,
              `side` enum('L','R') DEFAULT NULL,
              `created_at` datetime(3) NOT NULL DEFAULT current_timestamp(3),
              PRIMARY KEY (`id`),
              KEY `idx_scoring_shotclock_log_match` (`id_match`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS `scoring_live_shotclock_log`');
        $this->addSql('DROP TABLE IF EXISTS `scoring_live_stat`');
        // scoring_live_state reste : elle porte l'état des matchs et préexiste le plus souvent à cette migration.
        $this->addSql('ALTER TABLE `scoring_live_state` DROP COLUMN IF EXISTS `sides_overrides`, '
            . 'DROP COLUMN IF EXISTS `sides_start`');
    }
}
