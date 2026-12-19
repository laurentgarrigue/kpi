<?php

namespace App\MatchMedals\Rule;

use App\MatchMedals\MatchTimeline;
use App\MatchMedals\Model\Award;
use App\MatchMedals\Model\DataLevel;
use App\MatchMedals\Model\TimedGoal;

/**
 * Triplé consécutif · Natural Hat-trick, Quadruplé consécutif · Natural Four-goal Haul: N goals in a row of the game by
 * the same player, no other goal between them; one medal per run, of its highest tier (§ 13.2).
 */
final class NaturalHatTrick implements MedalRule
{
    public const TIERS = ['natural_hat_trick', 'natural_quadruple'];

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
            $scorer = $goal === null ? null : self::scorer($goal);
            if ($run !== [] && $scorer !== self::scorer($run[0])) {
                $awards[] = $this->awardRun($game, $run);
                $run = [];
            }
            if ($scorer !== null) {
                $run[] = $goal;
            }
        }

        return array_values(array_filter($awards));
    }

    /** Licence number of the scoring player; null for a coach or an unknown scorer, which breaks a run. */
    private static function scorer(TimedGoal $goal): ?int
    {
        $player = $goal->event->player;

        return $player !== null && !$player->isCoach ? $player->matric : null;
    }

    /** @param non-empty-list<TimedGoal> $run marked on the goal that reached the tier awarded */
    private function awardRun(MatchTimeline $game, array $run): ?Award
    {
        $required = array_combine(self::TIERS, [$game->thresholds->hatTrickGoals, $game->thresholds->quadrupleGoals]);
        $tier = Tiers::highest($game, array_map(static fn (int $n): bool => count($run) >= $n, $required));

        return $tier === null ? null : Award::scorer($tier, $run[$required[$tier] - 1]);
    }
}
