<?php

namespace App\MatchMedals\Rule;

use App\MatchMedals\MatchTimeline;
use App\MatchMedals\Model\Award;
use App\MatchMedals\Model\DataLevel;
use App\MatchMedals\Model\Exclusion;

/** Résistance · Penalty Kill: goes through N exclusions or more without conceding during them; tiers § 13.2. */
final class PenaltyKill implements MedalRule
{
    public const TIERS = ['penalty_kill', 'penalty_kill_2'];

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
        $required = array_combine(self::TIERS, [$game->thresholds->penaltyKillExclusions, $game->thresholds->penaltyKillExclusions2]);
        $awards = [];
        foreach (MatchTimeline::SIDES as $side) {
            $exclusions = $game->exclusions($side);
            if (array_filter($exclusions, static fn (Exclusion $x): bool => !$x->isKilled) !== []) {
                continue;
            }
            $tier = Tiers::highest($game, array_map(static fn (int $n): bool => count($exclusions) >= $n, $required));
            if ($tier !== null) {
                $awards[] = Award::team($tier, $side);
            }
        }

        return $awards;
    }
}
