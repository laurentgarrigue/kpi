<?php

namespace App\MatchMedals\Rule;

use App\MatchMedals\MatchTimeline;
use App\MatchMedals\Model\Award;
use App\MatchMedals\Model\DataLevel;

/** Jeu collectif · Team Play: N different players score in the game, coaches and unknown scorers aside (§ 13.3). */
final class TeamPlay implements MedalRule
{
    public function code(): string
    {
        return 'team_play';
    }

    public function dataLevel(): DataLevel
    {
        return DataLevel::Score;
    }

    public function award(MatchTimeline $game): array
    {
        $scorers = ['A' => [], 'B' => []];
        foreach ($game->goalEvents() as $event) {
            if ($event->player !== null && !$event->player->isCoach) {
                $scorers[$event->side][$event->player->matric] = true;
            }
        }
        $sides = array_filter(MatchTimeline::SIDES, static fn (string $side): bool => count($scorers[$side]) >= $game->thresholds->teamPlayScorers);

        return array_map(fn (string $side): Award => Award::team($this->code(), $side), array_values($sides));
    }
}
