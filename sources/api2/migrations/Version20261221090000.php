<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Surclassements : demande à la CNA, gérée dans KPI (DOC/specs/FEATURE_SURCLASSEMENTS_CNA.md § 3).
 * `Source` PCE (import, lecture seule) ou KPI ; `Statut` DEM / VAL / REF (les lignes existantes sont validées). Idempotent.
 */
final class Version20261221090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Surclassements : source (PCE / KPI), état de la demande, traçabilité (kp_surclassement).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE kp_surclassement
            ADD COLUMN IF NOT EXISTS Source VARCHAR(3) NOT NULL DEFAULT 'PCE' COMMENT 'PCE (import, lecture seule) ou KPI',
            ADD COLUMN IF NOT EXISTS Statut VARCHAR(3) NOT NULL DEFAULT 'VAL' COMMENT 'DEM demandé, VAL validé, REF refusé',
            ADD COLUMN IF NOT EXISTS Date_decision DATE NULL DEFAULT NULL COMMENT 'décision de la CNA (VAL ou REF)',
            ADD COLUMN IF NOT EXISTS Date_modif DATETIME NULL DEFAULT NULL COMMENT 'dernière modification dans KPI',
            ADD COLUMN IF NOT EXISTS Modifie_par VARCHAR(20) NULL DEFAULT NULL COMMENT 'utilisateur KPI de la dernière modification'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE kp_surclassement
            DROP COLUMN IF EXISTS Source, DROP COLUMN IF EXISTS Statut, DROP COLUMN IF EXISTS Date_decision,
            DROP COLUMN IF EXISTS Date_modif, DROP COLUMN IF EXISTS Modifie_par');
    }
}
