<?php

namespace App\MatchMedals\Stats;

/**
 * Collection · Collection (§ 13.7): per team, the different match medals won by the team or its players, out of the
 * medals existing in its competitions — without the withheld ones when all its competitions of the perimeter are
 * « Esprit sportif » competitions.
 */
final class MedalsCollectionStat extends AbstractMedalStat
{
    public function code(): string
    {
        return 'medals_collection';
    }

    public function needsReliableTimeline(): bool
    {
        return false;
    }

    public function columns(): array
    {
        return [['key' => 'collected', 'type' => 'integer'], ['key' => 'available', 'type' => 'integer']];
    }

    public function compute(MedalStatQuery $q): array
    {
        $won = [];
        foreach ($q->data->medals() as $m) {
            if ($m['team_id'] !== null && $m['scope'] !== 'referee' && in_array($m['code'], $q->collectible, true)) {
                $won[$m['team_id']][$m['code']] = ($won[$m['team_id']][$m['code']] ?? 0) + 1;
            }
        }
        $rows = [];
        foreach (self::byTeam($q, false) as $teamId => ['team' => $team, 'games' => $games]) {
            $competitions = array_values(array_unique(array_map(static fn (array $g): string => $g['game']['competition'], $games)));
            $spirit = array_diff($competitions, $q->thresholds->sportSpiritCompetitions) === [];
            $available = $spirit ? array_diff($q->collectible, $q->sportSpiritWithheld) : $q->collectible;
            $rows[] = [
                'team' => $team,
                'collected' => count(array_intersect(array_keys($won[$teamId] ?? []), $available)),
                'available' => count($available),
                // same shape as the other medal statistics: { code: times }, in catalogue order
                'medals' => array_intersect_key(array_replace(array_fill_keys($q->collectible, 0), $won[$teamId] ?? []), $won[$teamId] ?? []),
            ];
        }

        return ['rows' => self::ranked($rows, 'collected', static fn (array $r): string => (string) $r['team']['label'], $q->limit)];
    }
}
