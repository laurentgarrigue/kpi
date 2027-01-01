<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Feuilles de présence des compétitions déjà terminées (DOC/specs/PAGE_EQUIPES.md, EQU-VER-01) : le passage à
 * « Terminé » les verrouille désormais, mais des compétitions terminées sont restées déverrouillées. Idempotent.
 */
final class Version20270101090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Verrouille les feuilles de présence des compétitions terminées.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE kp_competition SET Verrou = 'O' WHERE Statut = 'END' AND COALESCE(Verrou, '') <> 'O'");
    }

    public function down(Schema $schema): void
    {
        // Pas de retour arrière : les compétitions qui étaient déverrouillées ne sont plus identifiables.
    }
}
