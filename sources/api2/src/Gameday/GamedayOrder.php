<?php

namespace App\Gameday;

/**
 * Ordre d'affichage des journées : date de début, puis Id (l'Id ne fait que départager) ; les journées sans date
 * (NULL ou 0000-00-00) passent après les autres, dans l'ordre de leurs Id (GAMEDAY_ORDERING.md).
 * Les tris de traitement (ordre de copie, rattrapage) restent par Id : c'est l'ordre de création qu'ils veulent.
 */
final class GamedayOrder
{
    /** Au-dessous de toute date réelle : couvre la date « zéro » sans écrire de date invalide. */
    private const EARLIEST_REAL_DATE = '1000-01-01';

    /** Clause `ORDER BY` (sans le mot-clé) pour la table `kp_journee` désignée par $alias. */
    public static function byDate(string $alias = 'j'): string
    {
        return sprintf(
            "(%1\$s.Date_debut IS NULL OR %1\$s.Date_debut < '%2\$s'), %1\$s.Date_debut, %1\$s.Id",
            $alias,
            self::EARLIEST_REAL_DATE
        );
    }
}
