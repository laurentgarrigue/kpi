<?php

namespace App\MatchMedals\Rule;

use App\MatchMedals\MatchTimeline;
use App\MatchMedals\Model\Award;
use App\MatchMedals\Model\AwardScope;
use App\MatchMedals\Model\DataLevel;

/**
 * Buteur: Triplé · Hat-trick, Quadruplé · Four-goal Haul, Quintuplé · Five-goal Haul — N goals or more by one player
 * in the game, highest tier only (§ 13.2). Score level: counts the goals, no time needed.
 */
final class HatTrick implements MedalRule
{
    public const TIERS = ['hat_trick', 'quadruple', 'quintuple'];

    public function code(): string
    {
        return self::TIERS[0];
    }

    public function dataLevel(): DataLevel
    {
        return DataLevel::Score;
    }

    public function award(MatchTimeline $game): array
    {
        $goals = [];
        foreach ($game->goalEvents() as $event) {
            if ($event->player !== null && !$event->player->isCoach) {
                $goals[$event->player->matric] ??= ['side' => $event->side, 'count' => 0];
                ++$goals[$event->player->matric]['count'];
            }
        }
        $t = $game->thresholds;
        $required = array_combine(self::TIERS, [$t->hatTrickGoals, $t->quadrupleGoals, $t->quintupleGoals]);
        $awards = [];
        foreach ($goals as $matric => ['side' => $side, 'count' => $count]) {
            $tier = Tiers::highest($game, array_map(static fn (int $n): bool => $count >= $n, $required));
            if ($tier !== null) {
                $awards[] = new Award($tier, AwardScope::Player, $side, $matric);
            }
        }

        return $awards;
    }
}
