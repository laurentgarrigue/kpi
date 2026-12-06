<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Section « Privé » (999) : le groupe M « Modèle » (modèles, bacs à sable, sauvegardes) quitte la section Divers
 * (100) et n'est plus jamais public, même si ses compétitions sont publiées.
 * Spec : DOC/specs/public/PUBLIC_DISPLAY_RULES.md § 5.1 (AFF-11). Idempotent : ne touche que M encore en section 100.
 */
final class Version20261206200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Groupe M (Modèle) rangé dans la section Privé (999), jamais affichée en public.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE kp_groupe SET section = 999 WHERE Groupe = 'M' AND section = 100");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE kp_groupe SET section = 100 WHERE Groupe = 'M' AND section = 999");
    }
}
