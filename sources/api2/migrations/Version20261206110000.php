<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Médiathèque : la colonne mime passe de 50 à 100 caractères, pour les types des documents Office (PAGE_CMS.md
 * ADM-CMS-30), dont le plus long fait 73 caractères
 * (application/vnd.openxmlformats-officedocument.presentationml.presentation).
 *
 * Idempotente : MODIFY rejoué sur une colonne déjà élargie ne change rien.
 */
final class Version20261206110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Médiathèque : kp_cms_media.mime élargie à 100 caractères (documents Office).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE kp_cms_media MODIFY mime varchar(100) NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE kp_cms_media MODIFY mime varchar(50) NOT NULL');
    }
}
