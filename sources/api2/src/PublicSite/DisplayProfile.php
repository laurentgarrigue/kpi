<?php

namespace App\PublicSite;

/** Profil d'affichage public d'une compétition (PUBLIC_DISPLAY_RULES.md § 3), dans l'ordre de priorité. */
enum DisplayProfile: string
{
    /** Section Privé : jamais public. */
    case Private = 'private';
    /** Section Divers : rendez-vous sans match (stage, formation, plénière), quel que soit le type. */
    case Misc = 'misc';
    /** Type MULTI : classement agrégé, sans match. */
    case Multi = 'multi';
    /** Type CP : tournoi à phases, présenté par groupe. */
    case Phased = 'phased';
    /** Type CHPT : championnat, présenté par journée. */
    case Championship = 'championship';
}
