<?php

namespace App\Tests\Unit\MatchMedals;

use App\MatchMedals\MedalRarity;
use App\MatchMedals\Model\AwardScope;
use App\MatchMedals\RaritySample;
use PHPUnit\Framework\TestCase;

/** FEATURE_MATCH_MEDALS.md § 13.6: rarity stars (MED-95, MED-96). */
final class RarityTest extends TestCase
{
    use MedalAssertions;

    public function testMed95TheScaleGoesByStepsOfThree(): void
    {
        self::assertSame([1, 2, 2, 3, 3, 4, 5, 5], array_map(MedalRarity::stars(...), [81.0, 24.9, 8.0, 4.0, 2.5, 0.8, 0.79, 0.0]));
    }

    public function testMed95ARateIsTheShareOfTheTeamGamesThatReceivedTheMedal(): void
    {
        $sample = new RaritySample();
        // 2 games, 4 team-games: one clean sheet (0-0 gives two), the player and team versions of the opener count once
        $sample->add(self::compute(GameBuilder::game()->score('0', '0')->build()), []);
        $sample->add(self::compute(GameBuilder::game()->goals('AB', 7)->build()), []);

        self::assertSame(50.0, $sample->rate('clean_sheet', AwardScope::Team, false));
        self::assertSame(25.0, $sample->rate('opener', AwardScope::Team, true));
        self::assertSame(0.0, $sample->rate('comeback', AwardScope::Team, true));
    }

    public function testMed96TimelineMedalsCountReliableGamesAndWithheldCodesSkipTheirCompetitions(): void
    {
        $sample = new RaritySample();
        $sample->add(self::compute(GameBuilder::game()->goals('AB', 7)->build()), []);
        $sample->add(self::compute(GameBuilder::game()->goal('A', 'M1', null, 7)->build()), ['big_win']);

        self::assertSame(50.0, $sample->rate('opener', AwardScope::Team, true), 'the untimed game is not a possible opener: 1 of 2 team-games');
        self::assertSame(0.0, $sample->rate('big_win', AwardScope::Team, false));
        self::assertNull((new RaritySample())->rate('big_win', AwardScope::Team, false), 'no possible award: no stars');
    }

    public function testLabelsCountGamesAndRefereeMedalsGameRefereePairs(): void
    {
        $sample = new RaritySample();
        $sample->add(self::compute(GameBuilder::game()->goals('AB')->referee(11)->referee(12, \App\MatchMedals\Model\Referee::SECONDARY)->build()), []);
        $sample->add(self::compute(GameBuilder::game()->goals('AAAAAAAA')->card('A', 'V', 'M2', '05:00')->referee(11)->build()), []);

        self::assertSame(50.0, $sample->rate('chess_match', AwardScope::Game, false));
        self::assertEqualsWithDelta(66.67, $sample->rate('ref_smooth_game', AwardScope::Referee, false), 0.01);
    }
}
