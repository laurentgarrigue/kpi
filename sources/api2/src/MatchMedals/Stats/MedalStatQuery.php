<?php

namespace App\MatchMedals\Stats;

use App\MatchMedals\MedalThresholds;

/** What a statistic is computed on: the data of a perimeter, the medal codes visible on the surface, the limit. */
final readonly class MedalStatQuery
{
    /**
     * @param list<string> $visibleCodes        medals and labels the surface may show
     * @param list<string> $collectible         visible match medals of a team or of its players (collection, § 13.7)
     * @param list<string> $sportSpiritWithheld medals withheld in a « Esprit sportif » competition (§ 13.4)
     * @param array<string, int> $stars       rarity stars of the season by code (§ 13.6)
     */
    public function __construct(
        public MedalStatsData $data,
        public array $visibleCodes,
        public MedalThresholds $thresholds,
        public int $limit,
        public array $collectible = [],
        public array $sportSpiritWithheld = [],
        public array $stars = [],
    ) {
    }

    /** Points of a medal (§ 13.21): its stars, 1 without a measure. */
    public function points(string $code): int
    {
        return $this->stars[$code] ?? 1;
    }

    public function isVisible(string $code): bool
    {
        return in_array($code, $this->visibleCodes, true);
    }

    /** A referee indicator is only shown from N games officiated (§ 3.5). */
    public function hasEnoughGames(int $games): bool
    {
        return $games >= $this->thresholds->refereeMinGames;
    }
}
