<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Catégorie de surclassement d'une demande, choisie dans une liste administrée (DOC/specs/PAGE_SURCLASSEMENTS.md § 6).
 * Informative : le contrôle des compositions ne la lit pas. Idempotent.
 */
final class Version20261223090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Surclassements : liste des catégories de surclassement (kp_surclassement_categorie) et choix par demande.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS kp_surclassement_categorie (
                Id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                Libelle VARCHAR(30) NOT NULL,
                Saison_debut CHAR(4) NOT NULL COMMENT 'première saison où la catégorie est proposée',
                Active TINYINT(1) NOT NULL DEFAULT 1,
                PRIMARY KEY (Id),
                UNIQUE KEY uniq_surclassement_categorie (Libelle)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
        $this->addSql("INSERT IGNORE INTO kp_surclassement_categorie (Libelle, Saison_debut) VALUES
            ('U14 → U18', '2027'), ('U15 → U18', '2027'), ('U15 → SeniorD', '2027'), ('U16 → Senior', '2027')");
        $this->addSql('ALTER TABLE kp_surclassement
            ADD COLUMN IF NOT EXISTS Categorie_id INT UNSIGNED NULL DEFAULT NULL COMMENT \'catégorie de surclassement demandée\'');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE kp_surclassement DROP COLUMN IF EXISTS Categorie_id');
        $this->addSql('DROP TABLE IF EXISTS kp_surclassement_categorie');
    }
}
