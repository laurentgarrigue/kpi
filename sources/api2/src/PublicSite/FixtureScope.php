<?php

namespace App\PublicSite;

/**
 * Public des rendez-vous de l'accueil (API_PUBLIC_TRANSVERSE.md § 3.7) : le site (app3) retient les événements
 * publiés, les groupes des compétitions CP (hors « Divers ») et les journées des autres ; app2 les événements qu'il sait ouvrir
 * (`app = 'O'`) et les groupes de ses sections publiques.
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

    /**
     * Le site présente par groupe les seules compétitions CP (tournois à phases) hors « Divers », et par journée
     * les autres (championnats, « Divers » de tout type) ; app2 présente tout par groupe, sections publiques seulement.
     */
    public function listsGamedaysByCompetition(): bool
    {
        return $this === self::Site;
    }
}
