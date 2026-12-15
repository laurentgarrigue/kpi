<?php

namespace App\MatchMedals\Stats;

/**
 * Minutes des buts · Goal Timing: goals by slice of playing time, each half sliced on its own (§ 13.15); each
 * overtime too, in a knockout competition only (§ 13.16).
 */
final class GoalTimingStat extends AbstractMedalStat
{
    private const HALVES = ['M1', 'M2'];
    private const OVERTIME = 'P';

    public function code(): string
    {
        return 'goal_timing';
    }

    public function columns(): array
    {
        return [['key' => 'goals', 'type' => 'integer']];
    }

    public function compute(MedalStatQuery $q): array
    {
        $slice = $q->thresholds->goalTimingSliceSeconds;
        $half = $q->thresholds->regularPeriodSeconds;
        $extra = $q->thresholds->extraPeriodSeconds;
        $regulation = count(self::HALVES) * $half;
        $periods = array_map(static fn (int $h): array => [self::HALVES[$h], $h * $half, $half], array_keys(self::HALVES));
        $seconds = array_merge(...array_map(static fn (array $g): array => array_column($g['goal_seconds'], 'seconds'), array_values($q->data->games(true))));
        // Overtime only in a knockout competition (§ 13.16): every overtime played, at least the first
        if ($q->data->hasKnockoutCompetition()) {
            $overtimes = max(1, ...array_map(static fn (int $s): int => $s >= $regulation ? intdiv($s - $regulation, $extra) + 1 : 0, $seconds));
            for ($p = 1; $p <= $overtimes; ++$p) {
                $periods[] = [self::OVERTIME.$p, $regulation + ($p - 1) * $extra, $extra];
            }
        }
        $rows = [];
        foreach ($periods as [$period, $start, $length]) {
            for ($from = $start; $from < $start + $length; $from += $slice) {
                $to = min($from + $slice, $start + $length);
                $rows[] = ['period' => $period, 'from' => $from, 'to' => $to, 'goals' => count(array_filter($seconds, static fn (int $s): bool => $s >= $from && $s < $to))];
            }
        }

        return ['rows' => $rows];
    }
}
