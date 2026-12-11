<?php

namespace App\MatchMedals\Rule;

use App\MatchMedals\MatchTimeline;

/**
 * Tiers of a medal (FEATURE_MATCH_MEDALS.md § 13.2): one code per tier, only the highest tier reached is awarded, and
 * a tier the game does not award (retired, « Esprit sportif ») leaves its place to the highest awardable one.
 */
final class Tiers
{
    /**
     * @param array<string, bool> $reached whether each tier is reached, lowest tier first
     *
     * @return string|null code of the highest awardable tier reached
     */
    public static function highest(MatchTimeline $game, array $reached): ?string
    {
        $best = null;
        foreach ($reached as $code => $isReached) {
            if ($isReached && $game->isAwardable($code)) {
                $best = $code;
            }
        }

        return $best;
    }
}
