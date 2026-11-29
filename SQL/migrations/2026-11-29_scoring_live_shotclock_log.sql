-- Migration: scoring_live_shotclock_log — historique des commandes du chronomètre de tir
-- Date: 2026-11-29
-- Docs: DOC/specs/FEATURE_EXTENDED_STATS.md § 2, § 7 (possession reconstruite après le match)
--
-- Une ligne par commande de la console : départ 60 s (avec le côté gauche / droite de l'équipe qui a le
-- ballon, vu de la table), départ 40 s, arrêt. Pas les suspensions automatiques ni les corrections fines.
--   remaining_ms : TEMPS RESTANT du chrono de jeu à la commande (même convention que les faits de match)
--   side         : L / R pour un départ 60 s, NULL sinon (et pour une source sans côté)
-- Ajout seul, jamais modifié : c'est l'historique. Idempotente (IF NOT EXISTS). Additive : aucun impact legacy.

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Vérification
SHOW TABLES LIKE 'scoring_live_shotclock_log';
