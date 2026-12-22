<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Code PCE d'un Club, conservé à côté du code KPI (DOC/specs/FEATURE_CLUB_FEDERAL_CODE.md). Idempotent. */
final class Version20261222100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Clubs : code fédéral du PCE (kp_club.Code_federal).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE kp_club ADD COLUMN IF NOT EXISTS Code_federal VARCHAR(6) NULL DEFAULT NULL COMMENT 'code du club dans le PCE, NULL = inconnu'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE kp_club DROP COLUMN IF EXISTS Code_federal');
    }
}
