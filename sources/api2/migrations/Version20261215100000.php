<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Médailles : réglages par saison (FEATURE_MATCH_MEDALS.md § 13.9) — étoiles remplacées par l'admin et médailles
 * retenues en « Esprit sportif » (table kp_medal_season_element), copie de la liste retenue au calcul complet et
 * sélection des groupes des médailles de groupe (colonnes de kp_medal_season). Idempotente (IF NOT EXISTS).
 */
final class Version20261215100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Médailles : étoiles, « Esprit sportif » et groupes réglés par saison.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS kp_medal_season_element (
              season char(4) NOT NULL,
              code varchar(40) NOT NULL,
              stars tinyint(4) DEFAULT NULL COMMENT 'Étoiles choisies par l’admin (1 à 5) ; NULL = la mesure (§ 13.6)',
              sport_spirit_withheld tinyint(1) DEFAULT NULL COMMENT 'Retenue en « Esprit sportif » ; NULL = la liste du fichier',
              updated_at datetime NOT NULL,
              updated_by varchar(20) NOT NULL,
              PRIMARY KEY (season, code)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
        $this->addSql('ALTER TABLE kp_medal_season ADD COLUMN IF NOT EXISTS sport_spirit_withheld longtext DEFAULT NULL COMMENT \'Médailles retenues en « Esprit sportif » copiées au calcul (JSON) ; NULL = la liste du fichier\'');
        $this->addSql('ALTER TABLE kp_medal_season ADD COLUMN IF NOT EXISTS group_codes longtext DEFAULT NULL COMMENT \'Groupes des médailles de groupe (JSON) ; NULL = tous les groupes terminés\'');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS kp_medal_season_element');
        $this->addSql('ALTER TABLE kp_medal_season DROP COLUMN IF EXISTS sport_spirit_withheld, DROP COLUMN IF EXISTS group_codes');
    }
}
