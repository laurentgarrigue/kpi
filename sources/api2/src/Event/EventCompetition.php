<?php

namespace App\Event;

/**
 * Compétition d'une journée de l'événement, telle que la proposition de nature la voit (FEATURE_EVENT_NATURE.md § 4).
 */
final class EventCompetition
{
    /**
     * @param bool        $international compétition de la section International (`kp_groupe.section = 1`)
     * @param bool        $national      compétition nationale de l'échelle du classement des clubs
     * @param string|null $finalCategory code de la catégorie dont elle est la compétition finale, sinon null
     * @param string|null $division      code de la catégorie (ou de la compétition) qu'elle représente
     */
    public function __construct(
        public readonly string $code,
        public readonly bool $international,
        public readonly bool $national,
        public readonly ?string $finalCategory = null,
        public readonly ?string $division = null,
    ) {
    }
}
