<?php

namespace App\Tests\Unit\MatchMedals;

use PHPUnit\Framework\TestCase;

/** FEATURE_MATCH_MEDALS.md § 13: tiers, Team Play, « Esprit sportif » competitions (MED-82 to MED-88). */
final class Season2027RulesTest extends TestCase
{
    use MedalAssertions;

    private const RUN_TIERS = ['scoring_run', 'scoring_run_2', 'scoring_run_3'];
    private const BOUNCE_TIERS = ['bounce_back', 'bounce_back_2', 'bounce_back_3'];
    private const SCORER_TIERS = ['hat_trick', 'quadruple', 'quintuple', 'natural_hat_trick', 'natural_quadruple'];

    public function testMed82OnlyTheHighestScoringRunTierIsAwarded(): void
    {
        self::assertSame(['scoring_run_3'], self::only(self::teamCodes(self::compute(GameBuilder::game()->goals('AAAAAAAAA')->build()), 'A'), self::RUN_TIERS));
        self::assertSame(['scoring_run'], self::only(self::teamCodes(self::compute(GameBuilder::game()->goals('AAAAAA')->build()), 'A'), self::RUN_TIERS));
        self::assertSame(['scoring_run_2'], self::only(self::teamCodes(self::compute(GameBuilder::game()->goals('AAAAAAAA')->build()), 'A'), self::RUN_TIERS));
        self::assertSame([], self::only(self::teamCodes(self::compute(GameBuilder::game()->goals('AAAA')->build()), 'A'), self::RUN_TIERS));
    }

    public function testMed82TheRunIsMarkedOnTheGoalThatReachesItsTier(): void
    {
        $medals = self::compute(GameBuilder::game()->goals('AAAAAAAAA')->build());
        $award = array_values(array_filter($medals->awards, static fn ($a): bool => $a->code === 'scoring_run_3'))[0];

        self::assertSame('e8', $award->eventId);
    }

    public function testMed83BounceBackTiersByDelay(): void
    {
        foreach (['09:55' => 'bounce_back_3', '09:52' => 'bounce_back_2', '09:47' => 'bounce_back'] as $time => $tier) {
            $medals = self::compute(GameBuilder::game()->goal('B', 'M1', '09:59', 8)->goal('A', 'M1', $time, 7)->build());
            self::assertSame([$tier], self::only(self::teamCodes($medals, 'A'), self::BOUNCE_TIERS), $time);
            self::assertSame([$tier], self::only(self::playerCodes($medals, 7), self::BOUNCE_TIERS), $time);
        }
        $slow = self::compute(GameBuilder::game()->goal('B', 'M1', '09:59', 8)->goal('A', 'M1', '09:44', 7)->build());
        self::assertSame([], self::only(self::teamCodes($slow, 'A'), self::BOUNCE_TIERS), '15 s is not under 15 s');
    }

    public function testMed84FastStartAndPenaltyKillTiers(): void
    {
        self::assertSame(['fast_start_2'], self::only(self::playerCodes(self::compute(GameBuilder::game()->goal('A', 'M2', '09:52', 7)->build()), 7), ['fast_start', 'fast_start_2']));
        self::assertSame(['fast_start'], self::only(self::playerCodes(self::compute(GameBuilder::game()->goal('A', 'M2', '09:48', 7)->build()), 7), ['fast_start', 'fast_start_2']));

        $three = self::compute(GameBuilder::game()->card('B', 'V', 'M1', '08:00')->card('B', 'J', 'M1', '04:00')->card('B', 'V', 'M2', '08:00')->goal('A', 'M2', '02:00', 7)->build());
        self::assertSame(['penalty_kill_2'], self::only(self::teamCodes($three, 'B'), ['penalty_kill', 'penalty_kill_2']));
        $two = self::compute(GameBuilder::game()->card('B', 'V', 'M1', '08:00')->card('B', 'J', 'M2', '08:00')->goal('A', 'M2', '02:00', 7)->build());
        self::assertSame(['penalty_kill'], self::only(self::teamCodes($two, 'B'), ['penalty_kill', 'penalty_kill_2']));
    }

    public function testMed85ScorerTiersDoNotAddUp(): void
    {
        self::assertSame(['quintuple'], self::only(self::playerCodes(self::compute(self::split(5)), 7), self::SCORER_TIERS));
        self::assertSame(['quadruple'], self::only(self::playerCodes(self::compute(self::split(4)), 7), self::SCORER_TIERS));
        self::assertSame(['hat_trick'], self::only(self::playerCodes(self::compute(self::split(3)), 7), self::SCORER_TIERS));
        self::assertSame(['natural_quadruple', 'quadruple'], self::only(self::playerCodes(self::compute(GameBuilder::game()->goals('AAAA', 7)->build()), 7), self::SCORER_TIERS));
    }

    public function testMed86TeamPlayNeedsFiveDifferentScorersCoachesAndUnknownExcluded(): void
    {
        $five = GameBuilder::game();
        foreach ([1, 2, 3, 4, 5] as $i => $player) {
            $five->goal('A', 'M1', null, $player);
        }
        self::assertContains('team_play', self::teamCodes(self::compute($five->build()), 'A'), 'score level: no time needed');

        $four = GameBuilder::game()->goal('A', 'M1', '09:00', 1)->goal('A', 'M1', '08:00', 2)->goal('A', 'M1', '07:00', 3)
            ->goal('A', 'M1', '06:00', 4)->goal('A', 'M1', '05:00', 5, coach: true)->goal('A', 'M1', '04:00');
        self::assertNotContains('team_play', self::teamCodes(self::compute($four->build()), 'A'));
    }

    public function testMed87SportSpiritCompetitionsWithholdDominationMedalsButKeepTheFirstTier(): void
    {
        $game = static fn (string $competition) => GameBuilder::game()->competition($competition)
            ->goals('AAAAAAAAA')->goal('A', 'M2', '09:00', 7)->goal('A', 'M2', '08:00', 7)->goal('A', 'M2', '07:00', 7)
            ->goal('A', 'M2', '06:00', 7)->goal('A', 'M2', '05:00', 7)->build();
        $spirit = self::compute($game('N15'), ['sportSpiritCompetitions' => ['N15']]);

        self::assertSame(['clean_sheet', 'scoring_run'], self::only(self::teamCodes($spirit, 'A'), [...self::RUN_TIERS, 'big_win', 'clean_sheet']));
        self::assertSame(['hat_trick', 'natural_hat_trick'], self::only(self::playerCodes($spirit, 7), self::SCORER_TIERS));

        $elsewhere = self::compute($game('N1H'), ['sportSpiritCompetitions' => ['N15']]);
        self::assertSame(['big_win', 'clean_sheet', 'scoring_run_3'], self::only(self::teamCodes($elsewhere, 'A'), [...self::RUN_TIERS, 'big_win', 'clean_sheet']));
        self::assertSame(['natural_quadruple', 'quintuple'], self::only(self::playerCodes($elsewhere, 7), self::SCORER_TIERS));
    }

    public function testARetiredTierLeavesItsPlaceToTheHighestAwardableOne(): void
    {
        $game = GameBuilder::game()->goals('AAAAAAAAA')->build();
        $rules = [new \App\MatchMedals\Rule\ScoringRun()];

        $medals = (new \App\MatchMedals\MatchMedalCalculator($rules))->compute($game, self::thresholds(), ['scoring_run_3']);

        self::assertSame(['scoring_run_2'], self::teamCodes($medals, 'A'));
    }

    public function testMed88TiersOfAMedalMustStayOrdered(): void
    {
        $thresholds = self::thresholds()->toArray();
        \App\MatchMedals\MedalThresholds::assertOrdered($thresholds);

        foreach ([['scoringRunGoals2' => 5], ['bounceBackSeconds3' => 10], ['quintupleGoals' => 4], ['penaltyKillExclusions2' => 2], ['fastStartSeconds2' => 20]] as $wrong) {
            try {
                \App\MatchMedals\MedalThresholds::assertOrdered([...$thresholds, ...$wrong]);
                self::fail('accepted '.json_encode($wrong));
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testMed88SportSpiritCompetitionsAreValidatedCodes(): void
    {
        self::assertSame(['sportSpiritCompetitions' => ['N15', 'N2D']], \App\MatchMedals\MedalThresholds::validate(['sportSpiritCompetitions' => [' N15', 'N2D', 'N15']]));
        self::assertSame(['sportSpiritCompetitions' => []], \App\MatchMedals\MedalThresholds::validate(['sportSpiritCompetitions' => []]));

        $this->expectException(\InvalidArgumentException::class);
        \App\MatchMedals\MedalThresholds::validate(['sportSpiritCompetitions' => ['N15; DROP']]);
    }

    /** One player scoring N goals, each followed by an opponent goal: never in a row. */
    private static function split(int $goals): \App\MatchMedals\Model\GameRecord
    {
        $game = GameBuilder::game();
        for ($i = 0; $i < $goals; ++$i) {
            $game->goal('A', 'M1', sprintf('%02d:00', 9 - $i), 7)->goal('B', 'M1', sprintf('%02d:30', 8 - $i), 8);
        }

        return $game->build();
    }

    /** @param list<string> $codes @param list<string> $among @return list<string> */
    private static function only(array $codes, array $among): array
    {
        return array_values(array_intersect($codes, $among));
    }
}
