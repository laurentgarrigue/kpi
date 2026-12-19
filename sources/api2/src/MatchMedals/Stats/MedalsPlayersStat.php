<?php

namespace App\MatchMedals\Stats;

/** Médailles des joueurs · Player Medals: the most points first, then the most medals, then the most different (§ 13.21). */
final class MedalsPlayersStat extends AbstractMedalStat
{
    public function code(): string
    {
        return 'medals_players';
    }

    public function columns(): array
    {
        return self::TALLY_COLUMNS;
    }

    public function compute(MedalStatQuery $q): array
    {
        $players = [];
        foreach ($q->data->medals() as $m) {
            if ($m['scope'] !== 'player' || $m['team_id'] === null || !$q->isVisible($m['code'])) {
                continue;
            }
            $key = $m['team_id'].'-'.$m['matric'];
            $players[$key] ??= [...$q->data->player($m['team_id'], (int) $m['matric']), 'team' => $q->data->team($m['team_id']), 'medals' => []];
            $players[$key]['medals'][$m['code']] = ($players[$key]['medals'][$m['code']] ?? 0) + 1;
        }

        return ['rows' => self::rankedTallies($q, array_values($players), self::name(...))];
    }
}
