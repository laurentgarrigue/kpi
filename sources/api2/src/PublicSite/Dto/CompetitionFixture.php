<?php

namespace App\PublicSite\Dto;

/**
 * Rendez-vous « compétition » de l'accueil : journées hors événement d'une compétition d'un autre type que CP
 * (championnat, stage, formation…), de même nom, dates et lieu (API_PUBLIC_TRANSVERSE.md § 3.7).
 */
final class CompetitionFixture implements \JsonSerializable
{
    public function __construct(
        public readonly string $season,
        public readonly string $code,
        public readonly string $group,
        /** Nom de la journée, à défaut titre affiché de la compétition. */
        public readonly string $libelle,
        /** Section « Divers » : rendez-vous sans match. */
        public readonly bool $misc,
        public readonly ?string $place,
        public readonly ?string $department,
        public readonly ?string $logo,
        public readonly ?string $start,
        public readonly ?string $end,
    ) {
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'kind' => 'competition',
            'season' => $this->season,
            'code' => $this->code,
            'group' => $this->group,
            'libelle' => $this->libelle,
            'misc' => $this->misc,
            'place' => $this->place,
            'department' => $this->department,
            'logo' => $this->logo,
            'start' => $this->start,
            'end' => $this->end,
        ];
    }
}
