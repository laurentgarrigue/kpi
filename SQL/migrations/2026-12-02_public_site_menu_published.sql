-- Migration : publication d'une entrée du menu du site (ADM-CMS-15)
-- Date : 2026-12-02
-- `published` = 0 masque l'entrée et tout son sous-menu sur le site public, quelle que soit la cible. Par défaut 1.
-- Idempotente. Application : make db_migrate file=SQL/migrations/2026-12-02_public_site_menu_published.sql

ALTER TABLE `kp_cms_menu_item`
  ADD COLUMN IF NOT EXISTS `published` tinyint(1) NOT NULL DEFAULT 1 COMMENT '0 = entrée et sous-menu masqués' AFTER `target_ref`;
