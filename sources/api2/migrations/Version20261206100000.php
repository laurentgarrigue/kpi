<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Médiathèque : mots clés des médias (PAGE_CMS.md § 4, ADM-CMS-27), pour les retrouver (ADM-CMS-28).
 *
 * Idempotente : la table n'est créée que si elle n'existe pas encore.
 */
final class Version20261206100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Médiathèque : table kp_cms_media_keyword (mots clés des médias).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS kp_cms_media_keyword (
              media_id int(11) NOT NULL,
              keyword varchar(50) NOT NULL COMMENT 'minuscules, espaces réduits',
              PRIMARY KEY (media_id, keyword),
              KEY idx_media_keyword (keyword)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS kp_cms_media_keyword');
    }
}
