<?php

namespace App\Tests\Unit\MatchMedals;

use App\MatchMedals\MedalThresholds;
use App\MatchMedals\Model\AwardScope;
use App\MatchMedals\Model\TimelineIssue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** FEATURE_MATCH_MEDALS.md § 5.1. */
final class EligibilityTest extends TestCase
{
    use MedalAssertions;

    public function testMed01ANotValidatedGameGivesNoMedal(): void
    {
        $medals = self::compute(GameBuilder::game()->goals('AAB', 7)->notValidated()->build());

        self::assertFalse($medals->timeline->isEligible());
        self::assertSame([], $medals->awards);
    }

    public function testMed02AScoreThatDiffersFromTheGoalsKeepsScoreMedalsOnly(): void
    {
        $medals = self::compute(GameBuilder::game()->goals('AAA', 7)->score('4', '0')->build());

        self::assertFalse($medals->timeline->isReliable());
        self::assertSame(['clean_sheet', 'fair_play'], self::teamCodes($medals, 'A'), 'no opener: timeline medal');
        self::assertSame(['hat_trick'], self::playerCodes($medals, 7));
    }

    public function testMed03AGoalWithoutTimeMakesTheTimelineUnreliable(): void
    {
        $medals = self::compute(GameBuilder::game()->goal('A', 'M1', '05:00', 7)->goal('B', 'M2', null, 8)->build());

        self::assertTrue($medals->timeline->isEligible());
        self::assertFalse($medals->timeline->isReliable());
        self::assertNotContains('opener', self::teamCodes($medals, 'A'));
    }

    public function testMed03AnUnknownPeriodMakesTheTimelineUnreliable(): void
    {
        $medals = self::compute(GameBuilder::game()->goal('A', 'X9', '05:00', 7)->build());

        self::assertFalse($medals->timeline->isReliable());
    }

    /** @return iterable<string, array{GameBuilder}> */
    public static function factsAtTheStartOfTheirPeriod(): iterable
    {
        yield 'goal at 10:00 in M1' => [GameBuilder::game()->goal('A', 'M1', '10:00', 7)];
        yield 'card at 10:00 in M2' => [GameBuilder::game()->card('B', 'V', 'M2', '10:00')];
        yield 'goal at 05:00 in P1' => [GameBuilder::game()->goal('A', 'P1', '05:00', 7)];
    }

    #[DataProvider('factsAtTheStartOfTheirPeriod')]
    public function testMed76AFactAtTheStartOfItsPeriodMakesTheTimelineUnreliable(GameBuilder $game): void
    {
        $medals = self::compute($game->goal('A', 'M1', '06:12', 8)->goal('B', 'M1', '06:05', 9)->build());

        self::assertFalse($medals->timeline->isReliable());
        self::assertSame(TimelineIssue::PeriodStart, $medals->timeline->timelineIssue());
        self::assertSame([], array_intersect(['fast_start', 'fast_start_2'], [...self::playerCodes($medals, 7), ...self::teamCodes($medals, 'A')]));
        self::assertNotContains('bounce_back', self::playerCodes($medals, 9));
    }

    public function testMed76AGoalOneSecondAfterTheStartKeepsTheTimelineReliable(): void
    {
        $medals = self::compute(GameBuilder::game()->goal('A', 'M1', '09:59', 7)->build());

        self::assertTrue($medals->timeline->isReliable());
        self::assertNull($medals->timeline->timelineIssue());
    }

    public function testMed77TwoGoalsOfAPeriodAtTheSameTimeMakeTheTimelineUnreliable(): void
    {
        $medals = self::compute(GameBuilder::game()->goal('A', 'M1', '09:59', 7)->goal('B', 'M1', '09:59', 8)->build());

        self::assertFalse($medals->timeline->isReliable());
        self::assertSame(TimelineIssue::SameInstant, $medals->timeline->timelineIssue());
    }

    public function testMed77ACardAndAGoalOrGoalsOfTwoPeriodsAtTheSameTimeKeepTheTimelineReliable(): void
    {
        $medals = self::compute(GameBuilder::game()->card('B', 'V', 'M1', '05:00')->goal('A', 'M1', '05:00', 7)->goal('B', 'M2', '05:00', 8)->build());

        self::assertTrue($medals->timeline->isReliable());
    }

    public function testMed78TheIssueIsTheFirstRuleBroken(): void
    {
        self::assertSame(TimelineIssue::ScoreMismatch, self::compute(GameBuilder::game()->goal('A', 'M1', '10:00', 7)->score('2', '0')->build())->timeline->timelineIssue());
        self::assertSame(TimelineIssue::Untimed, self::compute(GameBuilder::game()->goal('A', 'M1', null, 7)->goal('B', 'M1', '10:00', 8)->build())->timeline->timelineIssue());
        self::assertNull(self::compute(GameBuilder::game()->goal('A', 'M1', '10:00', 7)->notValidated()->build())->timeline->timelineIssue(), 'not eligible');
    }

    /** Four facts of M1 from 09:54: a fast start and a bounce back, if the clock were real (§ 13.12). */
    private static function fourFactsOfM1(string $third, string $last): GameBuilder
    {
        return GameBuilder::game()->goal('A', 'M1', '09:54', 7)->goal('B', 'M1', '09:41', 8)->goal('A', 'M1', $third, 7)->goal('A', 'M1', $last, 7);
    }

    public function testMed109APeriodOfFactsSecondsApartIsACompressedTimeline(): void
    {
        $medals = self::compute(self::fourFactsOfM1('09:20', '09:00')->build());

        self::assertFalse($medals->timeline->isReliable());
        self::assertSame(TimelineIssue::Compressed, $medals->timeline->timelineIssue());
        self::assertSame([], array_intersect(['fast_start', 'fast_start_2'], [...self::playerCodes($medals, 7), ...self::teamCodes($medals, 'A')]));
        self::assertNotContains('bounce_back', self::playerCodes($medals, 8));
        self::assertContains('hat_trick', self::playerCodes($medals, 7), 'score medals stay');
    }

    public function testMed109FactsHalfAMinuteApartOrThreeQuickFactsKeepTheTimelineReliable(): void
    {
        $spread = self::compute(self::fourFactsOfM1('09:00', '08:30')->build());
        self::assertTrue($spread->timeline->isReliable(), '28 s on average');
        self::assertNotSame([], array_intersect(['fast_start', 'fast_start_2'], [...self::playerCodes($spread, 7), ...self::teamCodes($spread, 'A')]), 'a fast start');
        self::assertContains('bounce_back', self::playerCodes($spread, 8));

        $three = GameBuilder::game()->goal('A', 'M1', '09:54', 7)->goal('B', 'M1', '09:50', 8)->goal('A', 'M1', '09:44', 7);
        self::assertTrue(self::compute($three->build())->timeline->isReliable(), 'three facts are not enough to judge');

        $brawl = GameBuilder::game()->card('B', 'V', 'M1', '06:00')->card('B', 'J', 'M1', '06:00')->card('A', 'V', 'M1', '06:00')
            ->card('A', 'J', 'M1', '06:00')->card('B', 'V', 'M1', '06:00')->goal('A', 'M1', '05:30', 7);
        self::assertTrue(self::compute($brawl->build())->timeline->isReliable(), 'cards at the same second are one instant');
    }

    public function testMed109TheGapIsAThreshold(): void
    {
        $medals = self::compute(self::fourFactsOfM1('09:00', '08:30')->build(), ['compressedMaxGapSeconds' => 30]);

        self::assertSame(TimelineIssue::Compressed, $medals->timeline->timelineIssue());
    }

    public function testMed110ACompetitionDeclaredWithoutRealClockSetsEveryTimelineAside(): void
    {
        $untimed = ['untimedCompetitions' => ['REG05']];
        $medals = self::compute(self::fourFactsOfM1('09:00', '08:30')->competition('REG05')->build(), $untimed);
        self::assertSame(TimelineIssue::UntimedCompetition, $medals->timeline->timelineIssue());
        self::assertSame([], array_intersect(['fast_start', 'fast_start_2'], [...self::playerCodes($medals, 7), ...self::teamCodes($medals, 'A')]));
        self::assertContains('hat_trick', self::playerCodes($medals, 7));

        $mismatch = GameBuilder::game()->goal('A', 'M1', '05:00', 7)->score('3', '0')->competition('REG05')->build();
        self::assertSame(TimelineIssue::UntimedCompetition, self::compute($mismatch, $untimed)->timeline->timelineIssue(), 'the decision comes first');

        self::assertTrue(self::compute(self::fourFactsOfM1('09:00', '08:30')->competition('REG03')->build(), $untimed)->timeline->isReliable());
    }

    public function testMed125ACompetitionExcludedFromMedalsGivesNoMedalAtAll(): void
    {
        $excluded = ['excludedCompetitions' => ['AMI']];
        $medals = self::compute(GameBuilder::game()->goals('AAA', 7)->competition('AMI')->build(), $excluded);

        self::assertFalse($medals->timeline->isEligible());
        self::assertSame([], $medals->awards);
        self::assertNotSame([], self::compute(GameBuilder::game()->goals('AAA', 7)->build(), $excluded)->awards, 'N1H is not touched');
    }

    public function testMed04AForfeitScoreGivesNoMedal(): void
    {
        $medals = self::compute(GameBuilder::game()->score('F', '5')->build());

        self::assertFalse($medals->timeline->isEligible());
        self::assertSame([], $medals->awards);
    }

    public function testMed05ShootOutGoalsCountForNothing(): void
    {
        $medals = self::compute(GameBuilder::game()->goal('A', 'M1', '05:00', 7)->goal('B', 'M2', '05:00', 8)
            ->goal('A', 'TB', null, 7)->goal('A', 'TB', null, 7)->goal('A', 'TB', null, 7)->score('1', '1')->build());

        self::assertTrue($medals->timeline->isReliable(), 'untimed shoot-out goals do not make the timeline unreliable');
        self::assertNotContains('hat_trick', self::playerCodes($medals, 7));
    }

    public function testMed06APlacementGameGivesMedalsLikeAnyOther(): void
    {
        $medals = self::compute(GameBuilder::game()->goals('AB', 7)->build());

        self::assertNotSame([], $medals->of(AwardScope::Team));
    }

    public function testMed29ThresholdsComeFromOneConfigurationAndAllAreRequired(): void
    {
        self::assertSame(15, self::thresholds()->bounceBackSeconds);
        $this->expectException(\InvalidArgumentException::class);
        MedalThresholds::fromArray(['bounceBackSeconds' => 45]);
    }

    public function testThresholdsRoundTripThroughTheSeasonCopy(): void
    {
        $thresholds = self::thresholds(['bounceBackSeconds' => 45]);

        self::assertEquals($thresholds, MedalThresholds::fromArray($thresholds->toArray()));
    }
}
