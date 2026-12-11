<?php

namespace App\MatchMedals\Rule;

use App\MatchMedals\MatchMedalCalculator;
use App\MatchMedals\MatchTimeline;
use App\MatchMedals\Model\Award;
use App\MatchMedals\Model\DataLevel;
use App\MatchMedals\Model\TimedGoal;

/** Entrée express · Fast Start: scores in the first seconds of a half; tiers § 13.2. */
final class FastStart implements MedalRule
{
    public const TIERS = ['fast_start', 'fast_start_2'];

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
        $windows = array_combine(self::TIERS, [$game->thresholds->fastStartSeconds, $game->thresholds->fastStartSeconds2]);
        $awards = [];
        foreach ($game->goals() as $goal) {
            if (!$game->isRegulationPeriod($goal->event->period)) {
                continue;
            }
            $tier = Tiers::highest($game, array_map(static fn (int $window): bool => $goal->secondsInPeriod() < $window, $windows));
            $awards[] = $tier === null ? null : Award::scorer($tier, $goal);
        }

        return MatchMedalCalculator::present($awards);
    }
}
