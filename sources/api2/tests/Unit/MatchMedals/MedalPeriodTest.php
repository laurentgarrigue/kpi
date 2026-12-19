<?php

namespace App\Tests\Unit\MatchMedals;

use App\MatchMedals\Share\MedalPeriod;
use PHPUnit\Framework\TestCase;

/** FEATURE_MEDAL_SHARING.md § 9.1: medals are grouped by weekend; a weekday game forms its own « week of … » group. */
final class MedalPeriodTest extends TestCase
{
    public function testASaturdayAndTheFollowingSundayMakeOneWeekend(): void
    {
        $weekend = ['kind' => 'weekend', 'start' => '2027-03-13', 'end' => '2027-03-14'];

        self::assertSame($weekend, MedalPeriod::of('2027-03-13')->toArray());
        self::assertSame($weekend, MedalPeriod::of('2027-03-14')->toArray());
    }

    public function testAWeekdayGameBelongsToItsWeekMondayToFriday(): void
    {
        $week = ['kind' => 'week', 'start' => '2027-03-08', 'end' => '2027-03-12'];

        self::assertSame($week, MedalPeriod::of('2027-03-08')->toArray());
        self::assertSame($week, MedalPeriod::of('2027-03-12')->toArray());
    }
}
