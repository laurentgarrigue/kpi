<?php

namespace App\Designation;

/** Alertes d'un titulaire du suivi (D26), sans effet sur la couleur de la case : sans email (ni compte ni mandat). */
final class CoverageHolder
{
    public const WARNING_NO_EMAIL = 'no_email';

    public function __construct(public readonly bool $hasEmail)
    {
    }

    /** @return list<string> */
    public function warnings(): array
    {
        return $this->hasEmail ? [] : [self::WARNING_NO_EMAIL];
    }
}
