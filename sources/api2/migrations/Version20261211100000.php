<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Désignations (FEATURE_DESIGNATIONS.md D8, MAN-14) : le juge arbitre reçoit un mandat de profil 5, comme le
 * représentant CNA, et les rôles d'un même profil partagent un seul mandat par saison, rangé sous le premier rôle du
 * catalogue (DELEGUE_CNA). Les mandats générés des juges arbitres passent au profil 5 et sont rangés sous DELEGUE_CNA
 * quand le compte n'en a pas déjà un pour la saison ; sinon les deux mandats sont fusionnés au prochain recalcul
 * (`app:designations:refresh-mandates --season=AAAA`).
 *
 * Idempotente : une fois passée, plus aucune ligne ne correspond. Les mandats saisis à la main (sans
 * `designation_role`) ne sont pas touchés (MAN-08).
 */
final class Version20261211100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Désignations : mandats générés des juges arbitres au profil 5, partagés avec le représentant CNA.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE kp_user_mandat SET niveau = 5 WHERE designation_role = 'JUGE_ARBITRE' AND niveau = 6");
        // table dérivée : MariaDB refuse une sous-requête sur la table mise à jour
        $this->addSql(<<<'SQL'
            UPDATE kp_user_mandat m
            SET m.designation_role = 'DELEGUE_CNA'
            WHERE m.designation_role = 'JUGE_ARBITRE'
              AND NOT EXISTS (
                SELECT 1 FROM (SELECT user_code, designation_saison FROM kp_user_mandat WHERE designation_role = 'DELEGUE_CNA') d
                WHERE d.user_code = m.user_code AND d.designation_saison = m.designation_saison
              )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE kp_user_mandat SET niveau = 6 WHERE designation_role = 'JUGE_ARBITRE' AND niveau = 5");
    }
}
