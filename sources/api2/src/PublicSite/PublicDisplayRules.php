<?php

namespace App\PublicSite;

/**
 * Catalogue `public-display` : règles d'affichage public des compétitions, en un seul endroit
 * (DOC/specs/public/PUBLIC_DISPLAY_RULES.md, ADR 0004). Le site public et l'application bord de terrain reçoivent
 * le résultat par api2 et ne le recalculent pas. Fonctions pures, testées unitairement.
 */
final class PublicDisplayRules
{
    public const MULTI_TYPE = 'MULTI';
    public const PHASED_TYPE = 'CP';
    public const FINISHED = 'END';

    /** Onglets de la page compétition, dans l'ordre d'affichage. */
    public const TABS = ['info', 'games', 'pitches', 'progress', 'ranking', 'stats'];

    /** Onglets de chaque profil (§ 4.2). */
    public const PROFILE_TABS = [
        'championship' => self::TABS,
        'phased' => self::TABS,
        'multi' => ['info', 'ranking'],
        'misc' => ['info'],
        'private' => [],
    ];

    /** Profils suivis en direct dans l'application bord de terrain (§ 4.2). */
    public const LIVE_PROFILES = [DisplayProfile::Championship, DisplayProfile::Phased];

    /** Profils dont les journées sont des rendez-vous : accueil, calendrier, ICS (§ 4.1). */
    public const RENDEZVOUS_PROFILES = [DisplayProfile::Misc, DisplayProfile::Phased, DisplayProfile::Championship];

    /** Valeur de `kp_evenement.app` d'un événement ouvert dans l'application (§ 4.4). */
    public const APP_EVENT = 'O';

    /** Profil d'une compétition : le premier qui s'applique dans l'ordre du § 3. */
    public static function profile(string $type, ?int $section): DisplayProfile
    {
        return match (true) {
            $section === GroupSections::PRIVATE => DisplayProfile::Private,
            $section === GroupSections::MISC => DisplayProfile::Misc,
            $type === self::MULTI_TYPE => DisplayProfile::Multi,
            $type === self::PHASED_TYPE => DisplayProfile::Phased,
            default => DisplayProfile::Championship,
        };
    }

    /** @return list<string> */
    public static function tabs(DisplayProfile $profile): array
    {
        return self::PROFILE_TABS[$profile->value];
    }

    /** Onglet ouvert par `/competitions/{saison}/{code}` ; null pour un profil sans page. */
    public static function defaultTab(DisplayProfile $profile, string $status): ?string
    {
        return match ($profile) {
            DisplayProfile::Championship, DisplayProfile::Phased => $status === self::FINISHED ? 'ranking' : 'games',
            DisplayProfile::Multi => 'ranking',
            DisplayProfile::Misc => 'info',
            DisplayProfile::Private => null,
        };
    }

    public static function hasLiveView(DisplayProfile $profile): bool
    {
        return in_array($profile, self::LIVE_PROFILES, true);
    }

    public static function hasRendezVous(DisplayProfile $profile): bool
    {
        return in_array($profile, self::RENDEZVOUS_PROFILES, true);
    }

    /** Un groupe est listé et ouvert dans l'application bord de terrain : sections publiques seulement. */
    public static function isInApp(int $section): bool
    {
        return $section < GroupSections::PUBLIC_MAX;
    }

    /** « Suivre en direct » d'un événement : seulement s'il est ouvert dans l'application (Q-AFF-1). */
    public static function eventHasLiveView(?string $app): bool
    {
        return $app === self::APP_EVENT;
    }
}
