<?php

namespace App\Tests\Unit\Scoring;

use App\Scoring\PossessionCalculator;
use PHPUnit\Framework\TestCase;

/**
 * Possession reconstruite après le match (DOC/specs/FEATURE_EXTENDED_STATS.md § 3) à partir des commandes du
 * chronomètre de tir (60 s gauche / droite, 40 s, arrêt), des côtés du terrain et des buts. Les temps sont des
 * TEMPS RESTANTS du chrono de jeu (convention des faits de match) : les durées se lisent par différence.
 *
 * 100 % pur : aucune base, aucun kernel → suite `unit`.
 */
final class PossessionCalculatorTest extends TestCase
{
    private const MIN = 60_000;

    private static function start60(string $period, int $remainingMs, string $side): array
    {
        return ['period' => $period, 'remainingMs' => $remainingMs, 'command' => 'START60', 'side' => $side];
    }

    private static function start40(string $period, int $remainingMs): array
    {
        return ['period' => $period, 'remainingMs' => $remainingMs, 'command' => 'START40', 'side' => null];
    }

    private static function stop(string $period, int $remainingMs): array
    {
        return ['period' => $period, 'remainingMs' => $remainingMs, 'command' => 'STOP', 'side' => null];
    }

    private static function goal(string $period, int $remainingMs, string $team): array
    {
        return ['period' => $period, 'remainingMs' => $remainingMs, 'team' => $team];
    }

    private function compute(array $commands, array $goals = [], ?string $start = 'A_LEFT', array $overrides = []): array
    {
        return (new PossessionCalculator(maxConflictsPerPeriod: 1))->compute($start, $overrides, $commands, $goals);
    }

    /** POS-01 — une possession va d'un départ 60 s au suivant, la dernière jusqu'à la fin de la période. */
    public function testAPossessionRunsFromOne60sStartToTheNextAndTheLastOneToTheEndOfThePeriod(): void
    {
        $result = $this->compute([self::start60('M1', 10 * self::MIN, 'L'), self::start60('M1', 9 * self::MIN + 20_000, 'R')]);

        self::assertSame(40_000, $result['teams']['A']['ms']);
        self::assertSame(1, $result['teams']['A']['count']);
        self::assertSame(9 * self::MIN + 20_000, $result['teams']['B']['ms']);
        self::assertSame(1, $result['teams']['B']['count']);
    }

    /** POS-02 — un 40 s prolonge la possession en cours (rebond offensif). */
    public function testA40sStartExtendsTheCurrentPossession(): void
    {
        $result = $this->compute([
            self::start60('M1', 10 * self::MIN, 'L'),
            self::start40('M1', 9 * self::MIN + 40_000),
            self::start60('M1', 9 * self::MIN, 'R'),
        ]);

        self::assertSame(self::MIN, $result['teams']['A']['ms']);
        self::assertSame(1, $result['teams']['A']['count']);
    }

    /** POS-03 — un arrêt du chronomètre de tir termine la possession ; le temps jusqu'au départ suivant n'est à personne. */
    public function testAStopEndsThePossessionAndTheTimeUntilTheNextStartBelongsToNobody(): void
    {
        $result = $this->compute([
            self::start60('M1', 10 * self::MIN, 'L'),
            self::stop('M1', 9 * self::MIN + 30_000),
            self::start60('M1', 9 * self::MIN, 'R'),
        ]);

        self::assertSame(30_000, $result['teams']['A']['ms']);
        self::assertSame(9 * self::MIN, $result['teams']['B']['ms']);
    }

    /** POS-04 — un 40 s sans possession en cours ne crée rien. */
    public function testA40sWithoutCurrentPossessionCreatesNothing(): void
    {
        $result = $this->compute([
            self::start60('M1', 10 * self::MIN, 'L'),
            self::stop('M1', 9 * self::MIN),
            self::start40('M1', 8 * self::MIN),
        ]);

        self::assertSame(self::MIN, $result['teams']['A']['ms']);
        self::assertSame(0, $result['teams']['B']['ms']);
    }

    /** POS-05 — le côté se traduit en équipe avec les côtés de la période (inversés en M2). */
    public function testTheSideIsReadWithTheSidesOfThePeriod(): void
    {
        $result = $this->compute([self::start60('M2', 10 * self::MIN, 'L')]);

        self::assertSame(10 * self::MIN, $result['teams']['B']['ms']);
        self::assertSame(0, $result['teams']['A']['ms']);
    }

    /** POS-06 — un but de l'équipe en possession n'est pas un conflit. */
    public function testAGoalByTheTeamInPossessionIsNoConflict(): void
    {
        $result = $this->compute([self::start60('M1', 8 * self::MIN, 'L')], [self::goal('M1', 7 * self::MIN + 45_000, 'A')]);

        self::assertSame(1, $result['periods'][0]['goalsChecked']);
        self::assertSame(0, $result['periods'][0]['conflicts']);
        self::assertTrue($result['published']);
    }

    /** POS-07 — plus de la moitié des buts en conflit : la période est recalculée côtés inversés. */
    public function testAPeriodMostlyInConflictIsRecomputedWithTheSidesSwapped(): void
    {
        $result = $this->compute(
            [self::start60('M1', 10 * self::MIN, 'L'), self::start60('M1', 6 * self::MIN, 'L'), self::start60('M1', 3 * self::MIN, 'L')],
            [self::goal('M1', 9 * self::MIN, 'B'), self::goal('M1', 5 * self::MIN, 'B'), self::goal('M1', 2 * self::MIN, 'B')]
        );

        self::assertTrue($result['periods'][0]['flipped']);
        self::assertSame(0, $result['periods'][0]['conflicts']);
        self::assertSame(10 * self::MIN, $result['teams']['B']['ms']);
        self::assertSame(3, $result['teams']['B']['count']);
    }

    /** POS-08 — une minorité de conflits : pas d'inversion, publiée sous le seuil. */
    public function testAMinorityOfConflictsKeepsTheSidesAndIsPublishedUnderTheThreshold(): void
    {
        $result = $this->compute(
            [self::start60('M1', 10 * self::MIN, 'L'), self::start60('M1', 6 * self::MIN, 'R'), self::start60('M1', 3 * self::MIN, 'L')],
            [self::goal('M1', 9 * self::MIN, 'A'), self::goal('M1', 5 * self::MIN, 'B'), self::goal('M1', 2 * self::MIN, 'B')]
        );

        self::assertFalse($result['periods'][0]['flipped']);
        self::assertSame(1, $result['periods'][0]['conflicts']);
        self::assertTrue($result['published']);
    }

    /** POS-09 — la moitié exactement en conflit : pas d'inversion, et au-dessus du seuil : masquée. */
    public function testHalfOfTheGoalsInConflictKeepsTheSidesButMasksThePossession(): void
    {
        $result = $this->compute(
            [self::start60('M1', 10 * self::MIN, 'L'), self::start60('M1', 5 * self::MIN, 'R')],
            [
                self::goal('M1', 9 * self::MIN, 'A'), self::goal('M1', 8 * self::MIN, 'B'),
                self::goal('M1', 4 * self::MIN, 'B'), self::goal('M1', 3 * self::MIN, 'A'),
            ]
        );

        self::assertFalse($result['periods'][0]['flipped']);
        self::assertSame(2, $result['periods'][0]['conflicts']);
        self::assertFalse($result['published']);
        self::assertSame(['too_many_conflicts'], $result['reasons']);
    }

    /** POS-10 — côtés jamais vérifiés au coup d'envoi : masquée. */
    public function testUncheckedSidesMaskThePossession(): void
    {
        $result = $this->compute([self::start60('M1', 10 * self::MIN, 'L')], [], null);

        self::assertFalse($result['published']);
        self::assertSame(['sides_unchecked'], $result['reasons']);
    }

    /** POS-11 — aucun départ 60 s avec un côté (source matériel) : masquée. */
    public function testNoPossessionMasksTheResult(): void
    {
        $result = $this->compute([
            ['period' => 'M1', 'remainingMs' => 10 * self::MIN, 'command' => 'START60', 'side' => null],
            self::start40('M1', 9 * self::MIN),
        ]);

        self::assertFalse($result['published']);
        self::assertSame(['no_possession'], $result['reasons']);
        self::assertNull($result['teams']['A']['share']);
    }

    /** P5 — parts et durée moyenne. */
    public function testSharesAndAverageDuration(): void
    {
        $result = $this->compute([
            self::start60('M1', 10 * self::MIN, 'L'),
            self::start60('M1', 9 * self::MIN, 'R'),
            self::start60('M1', 8 * self::MIN, 'L'),
            self::stop('M1', 7 * self::MIN),
        ]);

        self::assertSame(2 * self::MIN, $result['teams']['A']['ms']);
        self::assertSame(self::MIN, $result['teams']['A']['averageMs']);
        self::assertEqualsWithDelta(2 / 3, $result['teams']['A']['share'], 0.0001);
        self::assertEqualsWithDelta(1 / 3, $result['teams']['B']['share'], 0.0001);
    }

    /** Les périodes restent dans l'ordre du match, chacune avec ses côtés. */
    public function testPeriodsKeepTheMatchOrder(): void
    {
        $result = $this->compute([self::start60('M1', 10 * self::MIN, 'L'), self::start60('M2', 10 * self::MIN, 'L')]);

        self::assertSame(['M1', 'M2'], array_column($result['periods'], 'period'));
        self::assertSame(10 * self::MIN, $result['periods'][0]['A']['ms']);
        self::assertSame(10 * self::MIN, $result['periods'][1]['B']['ms']);
    }
}
