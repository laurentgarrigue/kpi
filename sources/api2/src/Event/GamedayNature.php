<?php

namespace App\Event;

/** Nature d'une journée (FEATURE_EVENT_NATURE.md N5, NAT-13) et ce qu'il faut pour choisir le jury (N7). */
final class GamedayNature
{
    public function __construct(
        public readonly string $season,
        public readonly ?EventNature $nature,
        public readonly bool $national,
    ) {
    }

    public function isFrenchChampionship(): bool
    {
        return $this->nature !== null && EventNatureRules::forSeason($this->season)->isFrenchChampionship($this->nature);
    }

    public function isFinal(): bool
    {
        return $this->nature !== null && EventNatureRules::forSeason($this->season)->isFinal($this->nature);
    }
}
