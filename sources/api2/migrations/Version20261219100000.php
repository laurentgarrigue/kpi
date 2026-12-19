<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Jeu de caractères PAR DÉFAUT de la base : utf8mb4 / utf8mb4_unicode_ci (il était resté latin1 / latin1_swedish_ci
 * depuis la création historique de la base). Il ne s'applique qu'aux tables créées sans CHARSET explicite : aucune
 * table existante n'est convertie (elles restent en utf8mb3, voir la conversion éventuelle, chantier à part).
 * Idempotente : rejouer l'ordre sur une base déjà en utf8mb4 ne change rien.
 */
final class Version20261219100000 extends AbstractMigration
{
    private const CHARSET = 'utf8mb4';
    private const COLLATION = 'utf8mb4_unicode_ci';

    public function getDescription(): string
    {
        return 'Base : jeu de caractères par défaut en utf8mb4 / utf8mb4_unicode_ci.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(sprintf(
            'ALTER DATABASE %s CHARACTER SET %s COLLATE %s',
            $this->connection->quoteSingleIdentifier($this->connection->getDatabase()),
            self::CHARSET,
            self::COLLATION,
        ));
    }

    public function down(Schema $schema): void
    {
        $this->addSql(sprintf(
            'ALTER DATABASE %s CHARACTER SET latin1 COLLATE latin1_swedish_ci',
            $this->connection->quoteSingleIdentifier($this->connection->getDatabase()),
        ));
    }
}
