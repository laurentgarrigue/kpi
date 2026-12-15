<?php

namespace App\Tests\Unit\Discipline;

use App\Discipline\CardColor;
use App\Discipline\FairPlayRules;
use App\Discipline\FairPlayRulesDescriber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Fair-play scale of the statistics (FEATURE_CARTON_NOIR.md § 6.2). */
final class FairPlayRulesTest extends TestCase
{
    /** @return iterable<string, array{string, int, array<string, int>}> */
    public static function seasons(): iterable
    {
        $historical = ['V' => 1, 'J' => 2, 'R' => 4, 'D' => 4];
        $from2027 = ['V' => 1, 'J' => 2, 'R' => 4, 'D' => 8];

        yield 'an old season keeps the historical scale' => ['2010', 1, $historical];
        yield '2026 keeps the historical scale' => ['2026', 1, $historical];
        yield '2027: the black card is worth 8 points' => ['2027', 2, $from2027];
        yield 'a later season keeps the 2027 scale' => ['2030', 2, $from2027];
    }

    /** @param array<string, int> $points */
    #[DataProvider('seasons')]
    public function testEachSeasonUsesTheScaleInForce(string $season, int $version, array $points): void
    {
        $rules = FairPlayRules::forSeason($season);

        self::assertSame($version, $rules->version);
        self::assertSame(
            $points,
            array_combine(
                array_map(static fn (CardColor $card): string => $card->value, CardColor::cases()),
                array_map(static fn (CardColor $card): int => $rules->pointsOf($card), CardColor::cases()),
            ),
        );
    }

    public function testTheSqlExpressionGivesThePointsOfEachCardAndNothingForAGoal(): void
    {
        self::assertSame(
            "CASE b.Id_evt_match WHEN 'V' THEN 1 WHEN 'J' THEN 2 WHEN 'R' THEN 4 WHEN 'D' THEN 4 ELSE 0 END",
            FairPlayRules::forSeason('2026')->sqlPoints('b.Id_evt_match'),
        );
    }

    public function testTheSqlExpressionWeighsTheBlackCard8PointsFrom2027(): void
    {
        self::assertSame(
            "CASE b.Id_evt_match WHEN 'V' THEN 1 WHEN 'J' THEN 2 WHEN 'R' THEN 4 WHEN 'D' THEN 8 ELSE 0 END",
            FairPlayRules::forSeason('2027')->sqlPoints('b.Id_evt_match'),
        );
    }

    /** @return iterable<string, array{string, string, array<string, int>}> */
    public static function describedSeasons(): iterable
    {
        yield '2026' => ['2026', 'v1 (toutes les saisons)', ['vert' => 1, 'jaune' => 2, 'rouge' => 4, 'noir' => 4]];
        yield '2027' => ['2027', 'v2 (depuis la saison 2027)', ['vert' => 1, 'jaune' => 2, 'rouge' => 4, 'noir' => 8]];
    }

    /** @param array<string, int> $points */
    #[DataProvider('describedSeasons')]
    public function testTheScaleIsDescribedForTheRulesCatalogPdf(string $season, string $version, array $points): void
    {
        $description = (new FairPlayRulesDescriber())->describe($season);

        self::assertSame($version, $description->version);
        $rows = $description->sections[1]['rows'];
        self::assertSame($points, array_column($rows, 'points', 'card'));
    }
}
