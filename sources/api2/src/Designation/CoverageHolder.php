<?php

namespace App\Designation;

/** Alertes d'un titulaire du suivi (D26), sans effet sur la couleur de la case : sans email (ni compte ni mandat), club d'une équipe engagée. */
final class CoverageHolder
{
    public const WARNING_NO_EMAIL = 'no_email';
    public const WARNING_SAME_CLUB = 'same_club';

    public function __construct(
        public readonly bool $hasEmail,
        public readonly bool $sameClubAsEngagedTeam,
    ) {
    }

    /** @return list<string> */
    public function warnings(): array
    {
        return array_values(array_filter([
            $this->hasEmail ? null : self::WARNING_NO_EMAIL,
            $this->sameClubAsEngagedTeam ? self::WARNING_SAME_CLUB : null,
        ]));
    }
}
