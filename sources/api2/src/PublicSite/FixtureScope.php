<?php

namespace App\PublicSite;

/**
 * Public des rendez-vous de l'accueil (API_PUBLIC_TRANSVERSE.md § 3.7) : le site (app3) retient les événements
 * publiés et les compétitions « Divers », app2 les événements qu'il sait ouvrir (`app = 'O'`) ; tous deux
 * les groupes des sections publiques.
 */
enum FixtureScope: string
{
    case Site = 'site';
    case App = 'app';

    /** Colonne de kp_evenement qui retient un événement (valeur 'O'). */
    public function eventFlagColumn(): string
    {
        return match ($this) {
            self::Site => 'Publication',
            self::App => 'app',
        };
    }

    /** Les compétitions « Divers » (stages, formations, plénières) sont des rendez-vous du site seulement. */
    public function listsMiscCompetitions(): bool
    {
        return $this === self::Site;
    }
}
