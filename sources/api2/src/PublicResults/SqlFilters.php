<?php

namespace App\PublicResults;

use App\PublicSite\GroupSections;
use App\PublicSite\PublicDisplayRules;

/** Filtres SQL de publication communs aux requêtes publiques (alias c, j, m). */
final class SqlFilters
{
    /** Compétition `c` publique : publiée et hors section Privé (PUBLIC_DISPLAY_RULES.md AFF-09). */
    public const PUBLIC_COMPETITION = "c.Publication = 'O' AND NOT EXISTS (SELECT 1 FROM kp_groupe pg WHERE pg.Groupe = c.Code_ref AND pg.section = " . GroupSections::PRIVATE . ')';

    public const PUBLISHED_GAMES = self::PUBLIC_COMPETITION . " AND j.Publication = 'O' AND m.Publication = 'O'";

    /**
     * Journées publiées d'une compétition publique ; jamais celles d'une MULTI, classement seul dont une journée ne
     * peut être qu'une erreur de saisie (PUBLIC_DISPLAY_RULES.md AFF-05).
     */
    public const PUBLISHED_GAMEDAYS = self::PUBLIC_COMPETITION . " AND j.Publication = 'O' AND c.Code_typeclt != '" . PublicDisplayRules::MULTI_TYPE . "'";

    /** Journées qui ne sont pas des pauses. Une phase NULL (journée de championnat sans phase) en est une. */
    public const NO_BREAKS = "(j.Phase IS NULL OR j.Phase NOT IN ('Break', 'Pause'))";

    /**
     * Vrai (1) quand toutes les compétitions publiées ayant une journée publiée dans l'événement appartiennent au
     * même groupe : l'événement est alors la vue de ce groupe (PAGE_EVENT_GROUP.md § 2.0).
     *
     * @param string $eventId expression SQL de l'identifiant de l'événement (ex. `e.Id`)
     */
    public static function singleGroupEvent(string $eventId): string
    {
        return "(SELECT COUNT(DISTINCT sgc.Code_ref) FROM kp_evenement_journee sgej
            INNER JOIN kp_journee sgj ON (sgj.Id = sgej.Id_journee)
            INNER JOIN kp_competition sgc ON (sgc.Code = sgj.Code_competition AND sgc.Code_saison = sgj.Code_saison)
            WHERE sgej.Id_evenement = {$eventId} AND " . self::publicCompetition('sgc') . " AND sgj.Publication = 'O') = 1";
    }

    /**
     * Vrai quand la compétition (expressions SQL de son code et de sa saison) n'est pas dans la section Privé : pour
     * les tables qui ne joignent pas kp_competition (journées, équipes engagées, responsables de compétition).
     */
    public static function outsidePrivateSection(string $code, string $season): string
    {
        return "NOT EXISTS (SELECT 1 FROM kp_competition pc INNER JOIN kp_groupe pg ON pg.Groupe = pc.Code_ref
            WHERE pc.Code = {$code} AND pc.Code_saison = {$season} AND pg.section = " . GroupSections::PRIVATE . ')';
    }

    /**
     * Vrai quand la compétition (expressions SQL de son code et de sa saison) est publique : publiée et hors section
     * Privé. Pour les tables qui ne joignent pas kp_competition (journées, équipes engagées, responsables).
     */
    public static function publicCompetitionOf(string $code, string $season): string
    {
        return "EXISTS (SELECT 1 FROM kp_competition pc WHERE pc.Code = {$code} AND pc.Code_saison = {$season} AND pc.Publication = 'O'
            AND NOT EXISTS (SELECT 1 FROM kp_groupe pg WHERE pg.Groupe = pc.Code_ref AND pg.section = " . GroupSections::PRIVATE . '))';
    }

    /** Journée `j` publiée d'une compétition publique (sans jointure sur kp_competition). */
    public static function publicGamedayOf(string $alias): string
    {
        return "{$alias}.Publication = 'O' AND " . self::publicCompetitionOf("{$alias}.Code_competition", "{$alias}.Code_saison");
    }

    /** {@see PUBLIC_COMPETITION} pour une compétition d'un autre alias (sous-requêtes). */
    public static function publicCompetition(string $alias): string
    {
        return str_replace(['c.Publication', 'c.Code_ref'], ["{$alias}.Publication", "{$alias}.Code_ref"], self::PUBLIC_COMPETITION);
    }
}
