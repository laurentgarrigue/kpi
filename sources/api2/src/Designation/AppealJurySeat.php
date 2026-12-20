<?php

namespace App\Designation;

/** Une place du jury d'appel (RG 12.2) : qui l'occupe, et s'il préside le jury. */
final class AppealJurySeat
{
    public function __construct(
        public readonly string $code,
        public readonly string $labelFr,
        public readonly string $labelEn,
        public readonly bool $president = false,
        public readonly bool $doubleVote = false,
    ) {
    }

    public function label(string $lang): string
    {
        return $lang === 'fr' ? $this->labelFr : $this->labelEn;
    }
}
