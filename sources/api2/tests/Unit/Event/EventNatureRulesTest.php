<?php

namespace App\Tests\Unit\Event;

use App\Event\EventCompetition;
use App\Event\EventNature;
use App\Event\EventNatureRules;
use PHPUnit\Framework\TestCase;

/** Nature des événements : catalogue et proposition (FEATURE_EVENT_NATURE.md § 3, § 4, NAT-01 à NAT-04, NAT-12). */
final class EventNatureRulesTest extends TestCase
{
    private const SEASON = '2027';

    public function testNat01EveryNatureHasItsLabelsInPriorityOrder(): void
    {
        self::assertSame(
            ['INTERNATIONAL_OFFICIAL', 'FINAL_MULTI', 'FINAL_SINGLE', 'CUP_FINAL', 'DAY_MULTI', 'DAY_SINGLE', 'INTERNATIONAL_OTHER', 'OTHER'],
            array_map(static fn (EventNature $nature): string => $nature->value, self::rules()->priority),
        );
        foreach (EventNature::cases() as $nature) {
            self::assertNotSame('', $nature->label('fr'), $nature->value);
            self::assertNotSame($nature->label('fr'), $nature->label('en'), $nature->value);
        }
        self::assertSame('Finale de Coupe de France', EventNature::CupFinal->label('fr'));
        self::assertSame('French Cup final', EventNature::CupFinal->label('en'));
    }

    public function testNat02AnInternationalCompetitionMakesAnOfficialInternationalEvent(): void
    {
        self::assertSame(EventNature::InternationalOfficial, self::rules()->propose([
            self::national('N1H', final: 'N1H'),
            new EventCompetition('ECA', international: true, national: false),
        ]));
    }

    public function testNat03FinalsOfOneOrSeveralCategories(): void
    {
        $rules = self::rules();

        self::assertSame(EventNature::FinalMulti, $rules->propose([self::national('NPOH', final: 'N1H'), self::national('NPOD', final: 'N1D')]));
        self::assertSame(EventNature::FinalSingle, $rules->propose([self::national('NPOH', final: 'N1H'), self::national('N2H', division: 'N2H')]));
        self::assertSame(EventNature::CupFinal, $rules->propose([self::national('CFHF', final: 'CFH')]));
        self::assertSame(EventNature::FinalMulti, $rules->propose([self::national('CFHF', final: 'CFH'), self::national('CFDF', final: 'CFD')]));
    }

    public function testNat04NationalDaysOtherEventsAndEmptyEvents(): void
    {
        $rules = self::rules();

        self::assertSame(EventNature::DayMulti, $rules->propose([self::national('N2H', division: 'N2H'), self::national('N3H', division: 'N3H')]));
        self::assertSame(EventNature::DaySingle, $rules->propose([self::national('N2H', division: 'N2H'), self::national('N2H_2', division: 'N2H')]));
        self::assertSame(EventNature::Other, $rules->propose([new EventCompetition('REG', international: false, national: false)]));
        self::assertNull($rules->propose([]));
    }

    public function testNat05AGamedayOfSeveralEventsTakesTheFirstNatureInPriorityOrder(): void
    {
        self::assertSame(EventNature::FinalSingle, self::rules()->first([EventNature::DayMulti, EventNature::FinalSingle, EventNature::Other]));
        self::assertNull(self::rules()->first([]));
    }

    public function testNat12FinalsAreFrenchChampionshipsAndUnofficialTournamentsEarnNoPoint(): void
    {
        $rules = self::rules();

        self::assertSame(
            [EventNature::FinalMulti, EventNature::FinalSingle, EventNature::CupFinal],
            array_values(array_filter(EventNature::cases(), $rules->isFrenchChampionship(...))),
        );
        self::assertSame('7.2.1', $rules->clubRankingItem(EventNature::InternationalOfficial));
        self::assertSame('7.2.3', $rules->clubRankingItem(EventNature::CupFinal));
        self::assertNull($rules->clubRankingItem(EventNature::InternationalOther));
        self::assertNull($rules->clubRankingItem(EventNature::Other));
    }

    public function testNat12TheVersionInForceAppliesToEverySeasonUntilANewOneStarts(): void
    {
        foreach (['2010', '2026', '2027'] as $season) {
            self::assertSame(1, EventNatureRules::forSeason($season)->version, $season);
        }
    }

    private static function rules(): EventNatureRules
    {
        return EventNatureRules::forSeason(self::SEASON);
    }

    private static function national(string $code, ?string $final = null, ?string $division = null): EventCompetition
    {
        return new EventCompetition($code, international: false, national: true, finalCategory: $final, division: $division ?? $final ?? $code);
    }
}
