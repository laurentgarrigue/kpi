<?php

namespace App\Tests\Integration;

/**
 * Possession reconstruite (DOC/specs/FEATURE_EXTENDED_STATS.md § 3) : la console envoie, avec chaque commande
 * du chronomètre de tir, la commande, la période et le temps restant du chrono de jeu ; api2 les garde dans
 * scoring_live_shotclock_log (POS-12) et en déduit la possession par équipe (POS-13).
 *
 * Données : SQL/fixtures/ — match 9404 (en cours).
 */
final class ScoringPossessionTest extends ApiTestCase
{
    private const ADMIN = 'TADMIN';
    private const MATCH = 9404;

    protected function setUp(): void
    {
        parent::setUp();
        $connection = $this->beginWrites();
        foreach (['scoring_live_shotclock_log', 'scoring_live_event', 'scoring_live_clock', 'scoring_live_state'] as $table) {
            $connection->executeStatement("DELETE FROM $table WHERE id_match = ?", [self::MATCH]);
        }
        $connection->executeStatement('DELETE FROM kp_match_detail WHERE Id_match = ?', [self::MATCH]);
        $connection->executeStatement("UPDATE kp_match SET Validation = '' WHERE Id = ?", [self::MATCH]);
    }

    private function shotclock(string $action, ?string $command, int $remainingMs, ?string $possession = null): void
    {
        $params = ['action' => $action, 'kind' => 'SHOTCLOCK', 'startTime' => 0, 'maxTime' => 60];
        if ($command !== null) {
            $params += ['command' => $command, 'period' => 'M1', 'remainingMs' => $remainingMs];
        }
        if ($possession !== null) {
            $params['possession'] = $possession;
        }
        $this->requestAs(self::ADMIN, 'PUT', '/admin/scoring/gameTimer/' . self::MATCH, ['params' => $params]);
    }

    public function testEachConsoleCommandIsKeptButNotTheAutomaticSuspensions(): void
    {
        $this->shotclock('run', 'start60', 600_000, 'L');
        $this->shotclock('stop', null, 590_000);       // automatic suspension: no command
        $this->shotclock('run', 'start40', 580_000);
        $this->shotclock('RAZ', 'stop', 570_000);

        $rows = $this->beginWrites()->fetchAllAssociative(
            'SELECT periode, remaining_ms, command, side FROM scoring_live_shotclock_log WHERE id_match = ? ORDER BY id',
            [self::MATCH]
        );

        self::assertSame(['START60', 'START40', 'STOP'], array_column($rows, 'command'));
        self::assertSame(['L', null, null], array_column($rows, 'side'));
        self::assertSame('600000', (string) $rows[0]['remaining_ms']);
        self::assertSame('M1', $rows[0]['periode']);
    }

    public function testThePossessionIsServedPerTeamWithItsQuality(): void
    {
        $this->requestAs(self::ADMIN, 'PUT', '/admin/scoring/sides/' . self::MATCH, ['start' => 'A_LEFT', 'overrides' => []]);
        $this->shotclock('run', 'start60', 600_000, 'L');
        $this->shotclock('run', 'start60', 540_000, 'R');
        $this->requestAs(self::ADMIN, 'PUT', '/admin/scoring/gameEvent/' . self::MATCH, ['params' => [
            'action' => 'add', 'uid' => 'possgoal1', 'code' => 'B', 'period' => 'M1', 'tpsJeu' => '08:30',
            'team' => 'B', 'player' => '0', 'number' => null, 'reason' => '',
        ]]);

        $possession = $this->requestAs(self::ADMIN, 'GET', '/admin/scoring/possession/' . self::MATCH);

        self::assertSame(60_000, $possession['teams']['A']['ms']);
        self::assertSame(540_000, $possession['teams']['B']['ms']);
        self::assertSame(1, $possession['periods'][0]['goalsChecked']);
        self::assertSame(0, $possession['periods'][0]['conflicts']);
        self::assertTrue($possession['published']);
    }

    public function testUncheckedSidesKeepThePossessionMasked(): void
    {
        $this->shotclock('run', 'start60', 600_000, 'L');

        $possession = $this->requestAs(self::ADMIN, 'GET', '/admin/scoring/possession/' . self::MATCH);

        self::assertFalse($possession['published']);
        self::assertSame(['sides_unchecked'], $possession['reasons']);
    }
}
