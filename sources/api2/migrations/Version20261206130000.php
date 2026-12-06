<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Nature confirmée d'un événement (DOC/specs/FEATURE_EVENT_NATURE.md N1) : code du catalogue App\Event\EventNature,
 * NULL = non confirmée (KPI en propose une). Idempotent.
 */
final class Version20261206130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Événements : nature confirmée (kp_evenement.nature).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE kp_evenement ADD COLUMN IF NOT EXISTS nature VARCHAR(30) NULL DEFAULT NULL COMMENT 'code du catalogue EventNature, NULL = non confirmée'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE kp_evenement DROP COLUMN IF EXISTS nature');
    }
}
