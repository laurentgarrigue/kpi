<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Classement national des clubs : barème 2027 pré-rempli (PAGE_CLASSEMENT_NATIONAL_CLUBS.md § 4.5), d'après le projet
 * d'annexe 7 2027 et les décisions du 14/12/2026 (§ 1.2).
 *
 * Idempotente (INSERT IGNORE sur les clés uniques saison / rubrique / catégorie) : ne modifie jamais un barème 2027
 * déjà créé ou ajusté dans l'admin (profil 1). Codes de compétition relevés sur la saison 2026 (N2, N21D, N21H,
 * N1D, CFD…) ; ceux des nouvelles catégories (U13 : N13 ou CF13, CF mixte : CFH ou CFM) sont à vérifier dans
 * l'onglet Barème une fois les compétitions 2027 créées.
 */
final class Version20261214100000 extends AbstractMigration
{
    private const SEASON = '2027';

    /** Championnat de France (7.4.1, 7.4.3 …), Coupe de France (7.4.3 …), saison régulière (7.4.2 …). */
    private const CHAMPIONSHIP = '["U13","U15","U18","PO_D","PO_H"]';
    private const CUP = '["CF15","CFD","CFM"]';
    private const REGULAR = '["N1H","N1D","N2","N2D","N3"]';

    public function getDescription(): string
    {
        return 'Classement national des clubs : barème 2027 pré-rempli (annexe 7 2027).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT IGNORE INTO kp_club_ranking_season (season, status) VALUES ('" . self::SEASON . "', 'draft')");

        foreach ($this->categories() as [$code, $label, $entryCodes, $finalCode, $regularCode]) {
            $this->addSql(
                'INSERT IGNORE INTO kp_club_ranking_category (season, code, label, entry_codes, final_code, regular_code) VALUES (?, ?, ?, ?, ?, ?)',
                [self::SEASON, $code, $label, $entryCodes, $finalCode, $regularCode],
            );
        }

        foreach ($this->rules() as [$article, $position, $label, $shortLabel, $points, $type, $params, $note]) {
            $this->addSql(
                'INSERT IGNORE INTO kp_club_ranking_rule (season, article, position, label, short_label, points, calc_type, params, note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [self::SEASON, $article, $position, $label, $shortLabel, $points, $type, $params, $note],
            );
        }
    }

    public function down(Schema $schema): void
    {
        // Le barème 2027 a pu être ajusté et calculé dans l'admin : on ne le supprime pas.
    }

    /** @return list<array{string, string, string, ?string, ?string}> code, libellé, codes d'engagement, classement final, saison régulière */
    private function categories(): array
    {
        return [
            ['N1H', 'N1H', 'N1H,NPOH', null, 'N1H'],
            ['N1D', 'N1D', 'N1D,NPOF', null, 'N1D'],
            ['PO_H', 'Play Off H', 'NPOH', 'NPOH', null],
            ['PO_D', 'Play Off D', 'NPOF', 'NPOF', null],
            // N2 exact : le préfixe N2* engloberait N2D, N21D et N21H.
            ['N2', 'N2 (mixte)', 'N2,N2M*', null, 'N2'],
            ['N2D', 'N2D', 'N2D*', null, 'N2D'],
            ['N3', 'N3', 'N3*', null, 'N3'],
            ['U13', 'U13', 'N13*,CF13*', 'N13', null],
            ['U15', 'U15', 'N15*', 'N15', null],
            ['U18', 'U18', 'N18*', 'N18', null],
            ['U21D', 'U21 D', 'N21D*', null, null],
            ['U21H', 'U21 H', 'N21H*', null, null],
            ['CF15', 'Coupe de France U15', 'CF15*', 'CF15', null],
            ['CFD', 'Coupe de France D', 'CFD*', 'CFD', null],
            ['CFM', 'Coupe de France Mixte', 'CFM*,CFH*', 'CFH', null],
        ];
    }

    /** @return list<array{string, int, string, string, int, string, string, string}> */
    private function rules(): array
    {
        $licence = 'Une fois par licencié de la saison, club de la licence de la saison.';
        $officiating = 'Une fois par licencié ; arbitre principal ou secondaire d\'au moins un match validé d\'une compétition N… / CF… ; sans match, aucun point.';
        $teamClub = '"beneficiary":"team_club"';

        return [
            ['7.1', 1, 'Équipe du club ou bi-club en N1D, N2D, U13, U15, U18, CFD, CFU15 (par équipe de club engagée)', 'Équipe N1D, N2D, U13-U18, CFD, CFU15', 20, 'TEAM_OF_CLUB', '{"categories":["N1D","N2D","U13","U15","U18","CFD","CF15"],"ententes":true,"require_played":true}', 'Une fois par équipe et par division, toutes phases confondues ; chaque club d\'une équipe bi-club ; forfait général : ajustement sur décision CNA.'],
            ['7.1', 2, 'Un ou plusieurs licenciés joueurs dans une équipe départementale ou régionale engagée en N1D, N2D, U13, U15, U18, CFD, CFU15, U21D, U21H', 'Joueurs en sélection CD / CR', 15, 'LICENSEE_IN_TEAM', '{"categories":["N1D","N2D","U13","U15","U18","CFD","CF15","U21D","U21H"],"teams":"selections","presence":"played"}', 'Sélections CD / CR seulement ; une fois par sélection et par club ; joueur ayant disputé au moins un match validé, entraîneurs exclus.'],
            ['7.1', 3, 'Équipe du club en N1H, N2, N3, CFM', 'Équipe N1H, N2, N3, CFM', 10, 'TEAM_OF_CLUB', '{"categories":["N1H","N2","N3","CFM"],"ententes":false,"require_played":true}', 'Une fois par équipe et par division, toutes phases confondues ; pas de bi-club dans ces divisions.'],
            ['7.1', 4, 'Un ou plusieurs licenciés en Équipe de France (Athlète, Entraîneur, Staff...)', 'Équipe de France', 5, 'MANUAL_LIST', '{"unit":"club"}', 'Saisie manuelle ; une fois par club ; sélections en compétition officielle de la saison.'],
            ['7.2', 1, 'Club organisateur d\'une compétition internationale officielle (ECA Cup, ECC, Championnats d\'Europe ou du Monde)', 'Orga. internationale', 55, 'EVENT_ORGANISER', '{"nature":"international"}', 'Compétition de niveau INT organisée par le club ; à défaut dans KPI, ajustement.'],
            ['7.2', 2, 'Club organisateur d\'une finale de championnats (plusieurs divisions / catégories)', 'Orga. finale multiple', 45, 'EVENT_ORGANISER', '{"nature":"final_multi"}', 'Par événement, rubrique la plus élevée ; organisation CD / CR : aucun point.'],
            ['7.2', 3, 'Club organisateur d\'une finale de Championnat (une division/catégorie) ou d\'une finale de Coupe de France', 'Orga. finale', 35, 'EVENT_ORGANISER', '{"nature":"final_single"}', 'Par événement, rubrique la plus élevée.'],
            ['7.2', 4, 'Club organisateur d\'une journée multiple de compétitions nationales (plusieurs divisions / catégories)', 'Orga. journée multiple', 20, 'EVENT_ORGANISER', '{"nature":"day_multi"}', 'Par événement, rubrique la plus élevée.'],
            ['7.2', 5, 'Club organisateur d\'une ou plusieurs formations d\'arbitre national', 'Orga. formation arbitre', 15, 'MANUAL_LIST', '{"unit":"club"}', 'Saisie manuelle ; une fois par club.'],
            ['7.2', 6, 'Club organisateur d\'une journée simple de compétition nationale (une seule division / catégorie)', 'Orga. journée simple', 10, 'EVENT_ORGANISER', '{"nature":"day_single"}', 'Par événement.'],
            ['7.3', 1, 'Personne chargée de représenter la CNA ou Juge arbitre sur une ou plusieurs journées de compétition nationale', 'Représentant CNA / juge arbitre', 50, 'JOURNEE_OFFICIAL', '{"fields":["delegate","chief_referee"]}', 'Une fois par licencié, quel que soit le nombre de journées.'],
            ['7.3', 2, 'Responsable de compétition', 'Responsable de compétition', 40, 'COMPETITION_MANAGER', '{}', 'Une fois par licencié, quel que soit le nombre de compétitions.'],
            ['7.3', 3, 'Arbitre international officiant en compétition nationale', 'Arbitre international', 35, 'REFEREE_QUALIFICATION', '{"qualifications":[{"qualification":"Int","level":"*"}],"min_national_games":1}', $officiating . ' Ne compte pas en 7.3.5.'],
            ['7.3', 4, 'Autre membre de la CNA (Hors RC, personne chargée de représenter la CNA, juge arbitre)', 'Membre CNA', 20, 'MANUAL_LIST', '{"unit":"licensee","exclude_rules":["7.3.1","7.3.2"]}', 'Saisie manuelle ; exclut les licenciés déjà comptés en 7.3.1 et 7.3.2.'],
            ['7.3', 5, 'Arbitre national catégorie A officiant en compétition nationale', 'Arbitre nat. A', 15, 'REFEREE_QUALIFICATION', '{"qualifications":[{"qualification":"Nat","level":"A"}],"min_national_games":1}', $officiating],
            ['7.3', 6, 'Arbitre national catégorie B ou C officiant en compétition nationale', 'Arbitre nat. B, C', 10, 'REFEREE_QUALIFICATION', '{"qualifications":[{"qualification":"Nat","level":"B"},{"qualification":"Nat","level":"C"}],"min_national_games":1}', $officiating],
            ['7.3', 7, 'Arbitre national stagiaire ou régional, Officiel de table de marque, Jeune Officiel', 'Arb. stag., rég., OTM, JO', 3, 'REFEREE_QUALIFICATION', '{"qualifications":[{"qualification":"Nat","level":"S"},{"qualification":"Reg","level":"*"},{"qualification":"OTM","level":"*"},{"qualification":"JO","level":"*"}],"min_national_games":0}', $licence . ' Aucune condition d\'activité.'],
            ['7.4', 1, 'Champion de France (U13, U15, U18, Play Off D, Play Off H)', 'Champion de France', 40, 'RANKING', '{"slots":[{"categories":' . self::CHAMPIONSHIP . ',"ranking":"final","place":1}],' . $teamClub . '}', 'Club de l\'équipe, ou chacun des deux clubs d\'une équipe bi-club (totalité des points).'],
            ['7.4', 2, 'Vainqueur de la saison régulière (N1H, N1D, N2, N2D, N3)', '1er saison régulière', 35, 'RANKING', '{"slots":[{"categories":' . self::REGULAR . ',"ranking":"regular","place":1}],' . $teamClub . '}', 'Cumulable avec le classement des play-off.'],
            ['7.4', 3, '2ème de championnat de France/ Vainqueur Coupe de France (CFU15, CFD, CFM)', '2e champ. / 1er CdF', 30, 'RANKING', $this->rankingParams(2, 1), ''],
            ['7.4', 4, '2ème de la saison régulière (N1H, N1D, N2, N2D, N3)', '2e saison régulière', 25, 'RANKING', '{"slots":[{"categories":' . self::REGULAR . ',"ranking":"regular","place":2}],' . $teamClub . '}', ''],
            ['7.4', 5, '3ème de championnat de France/ 2ème Coupe de France', '3e champ. / 2e CdF', 25, 'RANKING', $this->rankingParams(3, 2), ''],
            ['7.4', 6, '3ème de la saison régulière (N1H, N1D, N2, N2D, N3)', '3e saison régulière', 20, 'RANKING', '{"slots":[{"categories":' . self::REGULAR . ',"ranking":"regular","place":3}],' . $teamClub . '}', ''],
            ['7.4', 7, '4ème de championnat de France/ 3ème Coupe de France', '4e champ. / 3e CdF', 15, 'RANKING', $this->rankingParams(4, 3), ''],
            ['7.4', 8, '5ème de championnat de France/ 4ème Coupe de France', '5e champ. / 4e CdF', 12, 'RANKING', $this->rankingParams(5, 4), ''],
            ['7.4', 9, '6ème de championnat de France/ 5ème Coupe de France', '6e champ. / 5e CdF', 10, 'RANKING', $this->rankingParams(6, 5), ''],
            ['7.4', 10, '7ème de championnat de France', '7e champ.', 8, 'RANKING', $this->rankingParams(7), ''],
            ['7.4', 11, '8ème de championnat de France', '8e champ.', 6, 'RANKING', $this->rankingParams(8), ''],
        ];
    }

    /** A place of the championship and, optionally, a place of the cup, paid to the club(s) of the team. */
    private function rankingParams(int $championshipPlace, ?int $cupPlace = null): string
    {
        $slots = ['{"categories":' . self::CHAMPIONSHIP . ',"ranking":"final","place":' . $championshipPlace . '}'];
        if ($cupPlace !== null) {
            $slots[] = '{"categories":' . self::CUP . ',"ranking":"final","place":' . $cupPlace . '}';
        }

        return '{"slots":[' . implode(',', $slots) . '],"beneficiary":"team_club"}';
    }
}
