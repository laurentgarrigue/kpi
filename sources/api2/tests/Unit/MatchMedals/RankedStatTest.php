<?php

namespace App\Tests\Unit\MatchMedals;

use App\MatchMedals\Stats\AbstractMedalStat;
use App\MatchMedals\Stats\MedalStatQuery;
use PHPUnit\Framework\TestCase;

/** Ranking of the medal statistics: FEATURE_MATCH_MEDALS.md § 13.14 (MED-113). */
final class RankedStatTest extends TestCase
{
    public function testMed113TiesOnTheTotalAreBrokenByTheDifferentMedalsAndOnlyEqualPlayersShareARank(): void
    {
        $rows = [
            ['name' => 'Ana', 'total' => 5, 'distinct' => 2],
            ['name' => 'Bob', 'total' => 5, 'distinct' => 4],
            ['name' => 'Cid', 'total' => 7, 'distinct' => 1],
            ['name' => 'Dan', 'total' => 5, 'distinct' => 2],
        ];

        $ranked = RankedProbe::rank($rows, ['distinct']);

        self::assertSame(['Cid', 'Bob', 'Ana', 'Dan'], array_column($ranked, 'name'));
        self::assertSame([1, 2, 3, 3], array_column($ranked, 'rank'));
        self::assertSame([1, 2, 2, 2], array_column(RankedProbe::rank($rows, []), 'rank'), 'without tie-break, the total alone');
    }

    public function testMed117TheBestCanBeTheLowestValueAndAMissingValueStaysLast(): void
    {
        $rows = [['name' => 'Ana', 'total' => 2.0], ['name' => 'Bob', 'total' => null], ['name' => 'Cid', 'total' => 0.5]];

        self::assertSame(['Cid', 'Ana', 'Bob'], array_column(RankedProbe::rank($rows, [], true), 'name'));
        self::assertSame(['Ana', 'Cid', 'Bob'], array_column(RankedProbe::rank($rows, []), 'name'));
    }
}

/** Opens the protected ranking of the statistics to the test. */
final class RankedProbe extends AbstractMedalStat
{
    /** @param list<string> $tieBreakKeys */
    public static function rank(array $rows, array $tieBreakKeys, bool $ascending = false): array
    {
        return self::ranked($rows, 'total', static fn (array $r): string => $r['name'], 10, $tieBreakKeys, $ascending);
    }

    public function code(): string
    {
        return 'probe';
    }

    public function compute(MedalStatQuery $q): array
    {
        return [];
    }
}
