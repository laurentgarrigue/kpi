<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Médailles, saison 2027 (FEATURE_MATCH_MEDALS.md § 13) : paliers (§ 13.2), Jeu collectif (§ 13.3), médailles de
 * groupe (§ 13.5, table kp_group_medal, type de catalogue `group`), étoiles de rareté par saison (§ 13.6,
 * kp_medal_season.stars) et collection (§ 13.7).
 *
 * Idempotente : IF NOT EXISTS, INSERT IGNORE (un élément déjà présent n'est jamais modifié), et les explications ne
 * sont réécrites que si elles n'ont pas été modifiées dans l'admin. Les nouveaux éléments naissent non publiés : à
 * publier depuis app4 › Médailles › Catalogue après avoir recalculé la saison (rules_version 4).
 */
final class Version20261212100000 extends AbstractMigration
{
    /** code => [type, scopes, family, data level, name fr, name en, explanation fr, explanation en, icon, order] */
    private const ELEMENTS = [
        'scoring_run_2' => ['medal', 'T', 'elan', 'T', 'Grande série', 'Big Run', 'Marque au moins {scoringRunGoals2} buts consécutifs sans en encaisser.', 'Scores at least {scoringRunGoals2} goals in a row without conceding.', 'scoring_run', 31],
        'scoring_run_3' => ['medal', 'T', 'elan', 'T', 'Série record', 'Epic Run', 'Marque au moins {scoringRunGoals3} buts consécutifs sans en encaisser.', 'Scores at least {scoringRunGoals3} goals in a row without conceding.', 'scoring_run', 32],
        'fast_start_2' => ['medal', 'P', 'elan', 'T', 'Entrée fulgurante', 'Lightning Start', 'Marque dans les {fastStartSeconds2} premières secondes d’une mi-temps.', 'Scores in the first {fastStartSeconds2} seconds of a half.', 'fast_start', 41],
        'bounce_back_2' => ['medal', 'TP', 'reaction', 'T', 'Réplique éclair', 'Quick Response', 'Marque moins de {bounceBackSeconds2} secondes après avoir encaissé un but.', 'Scores less than {bounceBackSeconds2} seconds after conceding a goal.', 'bounce_back', 51],
        'bounce_back_3' => ['medal', 'TP', 'reaction', 'T', 'Réplique immédiate', 'Instant Response', 'Marque moins de {bounceBackSeconds3} secondes après avoir encaissé un but.', 'Scores less than {bounceBackSeconds3} seconds after conceding a goal.', 'bounce_back', 52],
        'penalty_kill_2' => ['medal', 'T', 'superiorite', 'T', 'Grande résistance', 'Heroic Penalty Kill', 'Traverse au moins {penaltyKillExclusions2} exclusions sans encaisser de but pendant celles-ci.', 'Goes through at least {penaltyKillExclusions2} exclusions without conceding during them.', 'penalty_kill', 161],
        'quintuple' => ['medal', 'P', 'finition', 'S', 'Quintuplé', 'Five-goal Haul', 'Marque au moins {quintupleGoals} buts dans le match.', 'Scores at least {quintupleGoals} goals in the game.', 'quadruple', 176],
        'team_play' => ['medal', 'T', 'esprit', 'S', 'Jeu collectif', 'Team Play', 'Au moins {teamPlayScorers} joueurs différents marquent dans le match.', 'At least {teamPlayScorers} different players score in the game.', 'team_play', 215],
        'group_fair_play' => ['group', 'T', 'esprit', 'S', 'Fair-play du groupe', 'Group Fair Play', 'Aucun carton sur tous ses matchs du groupe (au moins {groupMinGames} matchs).', 'No card in any of its games of the group (at least {groupMinGames} games).', 'fair_play', 250],
        'group_wall' => ['group', 'T', 'defense', 'S', 'Muraille', 'The Wall', 'Au moins {groupWallCleanSheets} cages inviolées sur ses matchs du groupe (au moins {groupMinGames} matchs).', 'At least {groupWallCleanSheets} clean sheets in its games of the group (at least {groupMinGames} games).', 'clean_sheet', 260],
        'group_unbeaten' => ['group', 'T', 'reaction', 'S', 'Invaincu', 'Unbeaten', 'Aucune défaite sur ses matchs du groupe (au moins {groupMinGames} matchs).', 'No defeat in its games of the group (at least {groupMinGames} games).', 'group_unbeaten', 270],
        'medals_collection' => ['stat', '', 'analyse', 'S', 'Collection', 'Collection', 'Nombre de médailles différentes obtenues par chaque équipe, sur celles qui existent dans ses compétitions.', 'Number of different medals won by each team, out of those existing in its competitions.', 'medals_teams', 515],
    ];

    /** Explanations of the scorer tiers (§ 13.2): rewritten only while they are still the original ones. */
    private const EXPLANATIONS = [
        'hat_trick' => [
            ['Marque au moins {hatTrickGoals} buts dans le match.', 'Scores at least {hatTrickGoals} goals in the game.'],
            ['Marque {hatTrickGoals} buts dans le match (au-delà : Quadruplé, Quintuplé).', 'Scores {hatTrickGoals} goals in the game (more: Four-goal Haul, Five-goal Haul).'],
        ],
        'quadruple' => [
            ['Marque au moins {quadrupleGoals} buts dans le match.', 'Scores at least {quadrupleGoals} goals in the game.'],
            ['Marque {quadrupleGoals} buts dans le match (au-delà : Quintuplé).', 'Scores {quadrupleGoals} goals in the game (more: Five-goal Haul).'],
        ],
    ];

    public function getDescription(): string
    {
        return 'Médailles 2027 : paliers, Jeu collectif, médailles de groupe, étoiles de rareté, collection.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE kp_medal_catalog MODIFY `type` enum('medal','label','stat','group') NOT NULL");
        $this->addSql('ALTER TABLE kp_medal_season ADD COLUMN IF NOT EXISTS stars longtext DEFAULT NULL COMMENT \'Étoiles de rareté figées au calcul complet (JSON { code: { stars, rate } }, § 13.6)\'');
        $this->addSql('ALTER TABLE kp_medal_season ADD COLUMN IF NOT EXISTS stars_source varchar(20) DEFAULT NULL COMMENT \'Saisons mesurées pour les étoiles (ex. 2024–2026)\'');
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS kp_group_medal (
              id int(11) NOT NULL AUTO_INCREMENT,
              season char(4) NOT NULL,
              group_code varchar(10) NOT NULL COMMENT 'kp_competition.Code_ref',
              team_number int(11) NOT NULL COMMENT 'kp_competition_equipe.Numero',
              code varchar(40) NOT NULL,
              games_count int(11) NOT NULL,
              computed_at datetime NOT NULL,
              PRIMARY KEY (id),
              UNIQUE KEY uk_group_medal (season, group_code, team_number, code),
              KEY idx_group_medal_team (team_number, season)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Médailles de groupe (FEATURE_MATCH_MEDALS.md § 13.5)'
            SQL);
        foreach (self::ELEMENTS as $code => [$type, $scopes, $family, $level, $nameFr, $nameEn, $explanationFr, $explanationEn, $icon, $order]) {
            $this->addSql(
                'INSERT IGNORE INTO kp_medal_catalog (code, type, scopes, family, data_level, name_fr, name_en, explanation_fr, explanation_en, published_app2, published_app3, icon, sort_order)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, ?, ?)',
                [$code, $type, $scopes, $family, $level, $nameFr, $nameEn, $explanationFr, $explanationEn, $icon, $order],
            );
        }
        foreach (self::EXPLANATIONS as $code => [[$oldFr, $oldEn], [$newFr, $newEn]]) {
            $this->addSql('UPDATE kp_medal_catalog SET explanation_fr = ? WHERE code = ? AND explanation_fr = ?', [$newFr, $code, $oldFr]);
            $this->addSql('UPDATE kp_medal_catalog SET explanation_en = ? WHERE code = ? AND explanation_en = ?', [$newEn, $code, $oldEn]);
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS kp_group_medal');
        $this->addSql('DELETE FROM kp_medal_catalog WHERE code IN (?)', [array_keys(self::ELEMENTS)], [\Doctrine\DBAL\ArrayParameterType::STRING]);
        $this->addSql("ALTER TABLE kp_medal_catalog MODIFY `type` enum('medal','label','stat') NOT NULL");
        $this->addSql('ALTER TABLE kp_medal_season DROP COLUMN IF EXISTS stars, DROP COLUMN IF EXISTS stars_source');
    }
}
