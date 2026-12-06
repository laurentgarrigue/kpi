<?php

namespace App\Scoring;

/**
 * Possession rebuilt after the match (DOC/specs/FEATURE_EXTENDED_STATS.md § 3) from the shot-clock commands
 * of the console — 60 s for the left / right team, 40 s, stop —, the pitch sides and the goals.
 *
 * Times are the REMAINING time of the game clock (the convention of the match facts): a duration is a
 * difference, the period length is never needed and a stopped game clock never counts.
 *
 *  P1 a possession starts at a 60 s start (team of the half typed); a 40 s start extends it;
 *  P2 it ends at the next 60 s start, at a shot-clock stop or at the end of the period;
 *  P4 a 40 s without current possession and a 60 s without side count for nobody;
 *  P6 each goal must fall in a possession of the scorer, otherwise it is a conflict;
 *  P7 a period with more than half of its checked goals in conflict is recomputed with the sides swapped;
 *  P8 published when the sides were checked, at least one possession was counted and no period has more
 *     than `maxConflictsPerPeriod` conflicts.
 *
 * Pure: no database, no clock — fully unit-tested (PossessionCalculatorTest).
 */
final class PossessionCalculator
{
    public const START60 = 'START60';
    public const START40 = 'START40';
    public const STOP = 'STOP';

    public const REASON_SIDES_UNCHECKED = 'sides_unchecked';
    public const REASON_NO_POSSESSION = 'no_possession';
    public const REASON_TOO_MANY_CONFLICTS = 'too_many_conflicts';

    private const TEAMS = ['A', 'B'];

    public function __construct(private readonly int $maxConflictsPerPeriod)
    {
    }

    /**
     * @param list<string> $sidesOverrides periods swapped by hand
     * @param list<array{period:string, remainingMs:int, command:string, side:?string}> $commands in recording order
     * @param list<array{period:string, remainingMs:int, team:string}> $goals
     *
     * @return array{
     *   published: bool, reasons: list<string>,
     *   teams: array<string, array{ms:int, count:int, averageMs:?int, share:?float}>,
     *   periods: list<array<string, mixed>>
     * }
     */
    public function compute(?string $sidesStart, array $sidesOverrides, array $commands, array $goals): array
    {
        $periods = [];
        foreach ($this->groupByPeriod($commands) as $period => $periodCommands) {
            $sides = ScoringRules::sidesFor($sidesStart, $period, $sidesOverrides);
            $periodGoals = array_values(array_filter($goals, static fn (array $g): bool => $g['period'] === $period));
            $periods[] = $this->period($period, $sides, $periodCommands, $periodGoals);
        }

        $teams = $this->teamTotals($periods);

        return [
            'published' => ($reasons = $this->unpublishedReasons($sidesStart, $teams, $periods)) === [],
            'reasons' => $reasons,
            'teams' => $teams,
            'periods' => $periods,
        ];
    }

    /** @return array<string, list<array<string, mixed>>> commands per period, in match order, each sorted by game time */
    private function groupByPeriod(array $commands): array
    {
        $byPeriod = [];
        foreach ($commands as $index => $command) {
            $byPeriod[$command['period']][] = $command + ['index' => $index];
        }
        foreach ($byPeriod as &$list) {
            // Game time runs as the remaining time decreases; equal times keep the recording order.
            usort($list, static fn (array $a, array $b): int => [$b['remainingMs'], $a['index']] <=> [$a['remainingMs'], $b['index']]);
        }

        return $byPeriod;
    }

    /** One period: possessions with the sides as recorded, swapped when most goals contradict them (P7). */
    private function period(string $period, string $sides, array $commands, array $goals): array
    {
        $segments = $this->segments($commands, $sides);
        [$checked, $conflicts] = $this->conflicts($segments, $goals);

        $flipped = $checked > 0 && $conflicts * 2 > $checked;
        if ($flipped) {
            $segments = array_map(static fn (array $s): array => ['team' => $s['team'] === 'A' ? 'B' : 'A'] + $s, $segments);
            $conflicts = $checked - $conflicts;
        }

        $row = ['period' => $period, 'flipped' => $flipped, 'goalsChecked' => $checked, 'conflicts' => $conflicts];
        foreach (self::TEAMS as $team) {
            $own = array_filter($segments, static fn (array $s): bool => $s['team'] === $team);
            $row[$team] = [
                'ms' => array_sum(array_map(static fn (array $s): int => $s['from'] - $s['to'], $own)),
                'count' => count($own),
            ];
        }

        return $row;
    }

    /**
     * Possessions of a period (P1–P4): team, remaining time at its start (`from`) and at its end (`to`).
     *
     * @return list<array{team:string, from:int, to:int}>
     */
    private function segments(array $commands, string $sides): array
    {
        $segments = [];
        /** @var array{team:string, from:int}|null $current set by the loop below, closed by $close (by reference) */
        $current = null;
        $close = static function (int $at) use (&$current, &$segments): void {
            if ($current !== null) {
                $segments[] = $current + ['to' => $at];
                $current = null;
            }
        };

        foreach ($commands as $command) {
            $at = $command['remainingMs'];
            if ($command['command'] === self::START60) {
                $close($at);
                if (in_array($command['side'], ['L', 'R'], true)) {
                    $current = ['team' => ScoringRules::teamOnSide($sides, $command['side']), 'from' => $at];
                }
            } elseif ($command['command'] === self::STOP) {
                $close($at);
            }
            // START40 extends the possession in progress, if any: nothing to do (P1, P4).
        }
        $close(0);

        return $segments;
    }

    /** @return array{0:int, 1:int} goals falling in a possession, and those scored by the other team (P6) */
    private function conflicts(array $segments, array $goals): array
    {
        $checked = 0;
        $conflicts = 0;
        foreach ($goals as $goal) {
            $holder = $this->holderAt($segments, $goal['remainingMs']);
            if ($holder === null) {
                continue;
            }
            $checked++;
            if ($holder !== $goal['team']) {
                $conflicts++;
            }
        }

        return [$checked, $conflicts];
    }

    private function holderAt(array $segments, int $remainingMs): ?string
    {
        foreach (array_reverse($segments) as $segment) {
            if ($segment['from'] >= $remainingMs && $remainingMs >= $segment['to']) {
                return $segment['team'];
            }
        }

        return null;
    }

    /** @return array<string, array{ms:int, count:int, averageMs:?int, share:?float}> */
    private function teamTotals(array $periods): array
    {
        $teams = [];
        foreach (self::TEAMS as $team) {
            $ms = array_sum(array_map(static fn (array $p): int => $p[$team]['ms'], $periods));
            $count = array_sum(array_map(static fn (array $p): int => $p[$team]['count'], $periods));
            $teams[$team] = ['ms' => $ms, 'count' => $count, 'averageMs' => $count > 0 ? intdiv($ms, $count) : null, 'share' => null];
        }
        $total = $teams['A']['ms'] + $teams['B']['ms'];
        if ($total > 0) {
            foreach (self::TEAMS as $team) {
                $teams[$team]['share'] = $teams[$team]['ms'] / $total;
            }
        }

        return $teams;
    }

    /** @return list<string> why the possession must stay masked (P8); empty when it can be published */
    private function unpublishedReasons(?string $sidesStart, array $teams, array $periods): array
    {
        if ($sidesStart === null) {
            return [self::REASON_SIDES_UNCHECKED];
        }
        if ($teams['A']['count'] + $teams['B']['count'] === 0) {
            return [self::REASON_NO_POSSESSION];
        }
        foreach ($periods as $period) {
            if ($period['conflicts'] > $this->maxConflictsPerPeriod) {
                return [self::REASON_TOO_MANY_CONFLICTS];
            }
        }

        return [];
    }
}
