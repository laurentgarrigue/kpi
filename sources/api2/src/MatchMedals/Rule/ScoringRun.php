<?php

namespace App\MatchMedals\Rule;

use App\MatchMedals\MatchTimeline;
use App\MatchMedals\Model\Award;
use App\MatchMedals\Model\DataLevel;
use App\MatchMedals\Model\TimedGoal;

/** Série · Scoring Run: N goals in a row without conceding; one medal per run, of its highest tier (§ 13.2). */
final class ScoringRun implements MedalRule
{
    public const TIERS = ['scoring_run', 'scoring_run_2', 'scoring_run_3'];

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
        $awards = [];
        $run = [];
        foreach ([...$game->goals(), null] as $goal) {
            if ($run !== [] && ($goal === null || $goal->side() !== $run[0]->side())) {
                $awards[] = $this->awardRun($game, $run);
                $run = [];
            }
            if ($goal !== null) {
                $run[] = $goal;
            }
        }

        return array_values(array_filter($awards));
    }

    /** @param non-empty-list<TimedGoal> $run marked on the goal that reached the tier awarded */
    private function awardRun(MatchTimeline $game, array $run): ?Award
    {
        $t = $game->thresholds;
        $required = array_combine(self::TIERS, [$t->scoringRunGoals, $t->scoringRunGoals2, $t->scoringRunGoals3]);
        $tier = Tiers::highest($game, array_map(static fn (int $goals): bool => count($run) >= $goals, $required));

        return $tier === null ? null : Award::team($tier, $run[0]->side(), $run[$required[$tier] - 1]);
    }
}
