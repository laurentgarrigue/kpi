<?php

namespace App\Service;

use App\Scoring\PossessionCalculator;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Extended game statistics of a match (DOC/specs/FEATURE_EXTENDED_STATS.md): reads what the scoring console
 * recorded — shot-clock commands (scoring_live_shotclock_log), pitch sides, goals — and hands it to the pure
 * calculators. Computed on demand: a few dozen rows per match, nothing stored. Unofficial statistics, never
 * written to the game sheet.
 */
final class ScoringStatsService
{
    /** @param array{maxConflictsPerPeriod?:int} $thresholds extended_stats.yaml (§ 5) */
    public function __construct(
        private readonly Connection $connection,
        #[Autowire('%extended_stats.thresholds%')] private readonly array $thresholds,
    ) {
    }

    /**
     * Possession per team and per period, with its quality and whether it may be published (§ 3).
     *
     * @return array<string, mixed>
     */
    public function possession(int $matchId): array
    {
        $state = $this->connection->fetchAssociative(
            'SELECT sides_start, sides_overrides FROM scoring_live_state WHERE id_match = ?',
            [$matchId]
        ) ?: ['sides_start' => null, 'sides_overrides' => ''];

        $commands = array_map(static fn (array $row): array => [
            'period' => $row['period'],
            'remainingMs' => (int) $row['remainingMs'],
            'command' => $row['command'],
            'side' => $row['side'],
        ], $this->connection->fetchAllAssociative(
            'SELECT periode period, remaining_ms remainingMs, command, side
             FROM scoring_live_shotclock_log WHERE id_match = ? ORDER BY id',
            [$matchId]
        ));

        // Goals carry the remaining time shown (`temps`), the same convention as the commands.
        $goals = array_map(static fn (array $row): array => [
            'period' => $row['period'],
            'remainingMs' => (int) $row['remainingSeconds'] * 1000,
            'team' => $row['team'],
        ], $this->connection->fetchAllAssociative(
            "SELECT periode period, TIME_TO_SEC(temps) remainingSeconds, team
             FROM scoring_live_event WHERE id_match = ? AND kind = 'GOAL'",
            [$matchId]
        ));

        $calculator = new PossessionCalculator((int) ($this->thresholds['maxConflictsPerPeriod'] ?? 1));

        return ['matchId' => $matchId] + $calculator->compute(
            $state['sides_start'],
            ScoringLiveService::sidesOverrides($state['sides_overrides']),
            $commands,
            $goals
        );
    }
}
