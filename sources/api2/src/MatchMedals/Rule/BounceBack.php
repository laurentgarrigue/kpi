<?php

namespace App\MatchMedals\Rule;

use App\MatchMedals\MatchMedalCalculator;
use App\MatchMedals\MatchTimeline;
use App\MatchMedals\Model\Award;
use App\MatchMedals\Model\DataLevel;

/** Réplique · Bounce Back: scores less than N seconds after conceding (the previous goal of the game); tiers § 13.2. */
final class BounceBack implements MedalRule
{
    public const TIERS = ['bounce_back', 'bounce_back_2', 'bounce_back_3'];

    public function code(): string
    {
        return self::TIERS[0];
    }

    public function dataLevel(): DataLevel
    {
        return DataLevel::Timeline;
    }

    public function award(MatchTimeline $game): array
    {
        $t = $game->thresholds;
        $windows = array_combine(self::TIERS, [$t->bounceBackSeconds, $t->bounceBackSeconds2, $t->bounceBackSeconds3]);
        $awards = [];
        $previous = null;
        foreach ($game->goals() as $goal) {
            if ($previous !== null && $previous->side() !== $goal->side()) {
                $delay = $goal->seconds - $previous->seconds;
                $tier = Tiers::highest($game, array_map(static fn (int $window): bool => $delay < $window, $windows));
                if ($tier !== null) {
                    $awards[] = Award::team($tier, $goal->side(), $goal);
                    $awards[] = Award::scorer($tier, $goal);
                }
            }
            $previous = $goal;
        }

        return MatchMedalCalculator::present($awards);
    }
}
