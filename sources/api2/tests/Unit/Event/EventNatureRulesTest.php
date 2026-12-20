<?php

namespace App\Tests\Unit\Event;

use App\Event\EventCompetition;
use App\Event\EventNature;
use App\Event\EventNatureRules;
use PHPUnit\Framework\TestCase;

/** Nature des événements : catalogue et proposition (FEATURE_EVENT_NATURE.md § 3, § 4, NAT-01 à NAT-05, NAT-12 à NAT-14). */
final class EventNatureRulesTest extends TestCase
{
    private const SEASON = '2027';

    public function testNat01EveryNatureHasItsLabelsInPriorityOrder(): void
    {
        self::assertSame(
            ['INTERNATIONAL_OFFICIAL', 'FRENCH_CHAMPIONSHIP', 'CUP_FINAL', 'FINAL_MULTI', 'FINAL_SINGLE', 'DAY_MULTI', 'DAY_SINGLE', 'INTERNATIONAL_OTHER', 'OTHER'],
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

        self::assertSame(EventNature::FinalMulti, $rules->propose([self::national('N2HF', final: 'N2H'), self::national('N2DF', final: 'N2D')]));
        self::assertSame(EventNature::FinalSingle, $rules->propose([self::national('N2HF', final: 'N2H'), self::national('N3H', division: 'N3H')]));
        self::assertSame(EventNature::FinalMulti, $rules->propose([self::national('N2HF', final: 'N2H'), self::national('CFHF', final: 'CFH')]), 'a cup final among championship finals');
    }

    public function testNat14AnEventHostingThePlayoffsIsTheFrenchChampionshipsFinal(): void
    {
        $rules = self::rules();

        self::assertSame(['NPOH', 'NPOF', 'NPOD'], $rules->frenchChampionshipCompetitions);
        self::assertSame(EventNature::FrenchChampionship, $rules->propose([self::national('NPOH', final: 'N1H'), self::national('NPOD', final: 'N1D'), self::national('U18HF', final: 'U18H')]));
        self::assertSame(EventNature::FrenchChampionship, $rules->propose([self::national('NPOF', final: 'N1D')]), 'one playoff is enough');
        self::assertSame(EventNature::InternationalOfficial, $rules->propose([self::national('NPOH', final: 'N1H'), new EventCompetition('ECA', international: true, national: false)]));
    }

    public function testNat03TheCupFinalOfOneOrSeveralDivisions(): void
    {
        $rules = self::rules();

        self::assertSame(EventNature::CupFinal, $rules->propose([self::national('CFHF', final: 'CFH')]));
        self::assertSame(EventNature::CupFinal, $rules->propose([self::national('CFHF', final: 'CFH'), self::national('CFDF', final: 'CFD'), self::national('CFU15F', final: 'CFU15')]));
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
        self::assertSame(EventNature::FrenchChampionship, self::rules()->ofGameday([EventNature::DayMulti, EventNature::FrenchChampionship], self::national('N1H')));
    }

    public function testNat13AGamedayWithoutEventIsASingleNationalDay(): void
    {
        $rules = self::rules();

        self::assertSame(EventNature::DaySingle, $rules->ofGameday([], self::national('N2H', division: 'N2H')));
        self::assertSame(EventNature::Other, $rules->ofGameday([], new EventCompetition('REG', international: false, national: false)));
    }

    public function testNat12OnlyTheFrenchChampionshipsAndCupFinalsGetTheFrenchJuryAndUnofficialTournamentsEarnNoPoint(): void
    {
        $rules = self::rules();

        self::assertSame(
            [EventNature::FrenchChampionship, EventNature::CupFinal],
            array_values(array_filter(EventNature::cases(), $rules->isFrenchChampionship(...))),
            'the other national finals keep the jury of their level (N6, N7)',
        );
        self::assertSame('7.2.1', $rules->clubRankingItem(EventNature::InternationalOfficial));
        self::assertSame(['7.2.2', '7.2.3', '7.2.2', '7.2.3'], array_map($rules->clubRankingItem(...), [EventNature::FrenchChampionship, EventNature::CupFinal, EventNature::FinalMulti, EventNature::FinalSingle]));
        self::assertNull($rules->clubRankingItem(EventNature::InternationalOther));
        self::assertNull($rules->clubRankingItem(EventNature::Other));
    }

    public function testNat11TheFinalsAreFinalsHosted(): void
    {
        $rules = self::rules();

        self::assertSame(
            [EventNature::FrenchChampionship, EventNature::CupFinal, EventNature::FinalMulti, EventNature::FinalSingle],
            array_values(array_filter(EventNature::cases(), $rules->isFinal(...))),
        );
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
