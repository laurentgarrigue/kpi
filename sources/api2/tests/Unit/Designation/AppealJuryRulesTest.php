<?php

namespace App\Tests\Unit\Designation;

use App\Designation\AppealJuryRules;
use App\Designation\AppealJurySeat;
use PHPUnit\Framework\TestCase;

/** Composition du jury d'appel, RG 12.2 (FEATURE_EVENT_NATURE.md NAT-08, NAT-09, NAT-12). */
final class AppealJuryRulesTest extends TestCase
{
    public function testNat08FrenchChampionshipsHaveFourMembersChairedByTheExecutiveBoardWithADoubleVote(): void
    {
        $seats = AppealJuryRules::forSeason('2027')->seats(AppealJuryRules::FRENCH_CHAMPIONSHIP);

        self::assertSame(['EXECUTIVE_BOARD', 'HOST_REGION', 'FEDERAL_COUNCIL', 'NATIONAL_COMMISSION'], self::codes($seats));
        self::assertTrue($seats[0]->president);
        self::assertTrue($seats[0]->doubleVote);
        self::assertSame([false, false, false], array_map(static fn (AppealJurySeat $seat): bool => $seat->president, array_slice($seats, 1)));
    }

    public function testNat09OtherwiseThreeMembersChairedByTheActivityCommissionOfTheLevel(): void
    {
        $rules = AppealJuryRules::forSeason('2027');

        foreach ([AppealJuryRules::NATIONAL => 'nationale', AppealJuryRules::REGIONAL => 'régionale'] as $level => $commission) {
            $seats = $rules->seats($level);
            self::assertSame(['ACTIVITY_COMMISSION', 'ORGANISER', 'COMPETITORS'], self::codes($seats), $level);
            self::assertTrue($seats[0]->president);
            self::assertFalse($seats[0]->doubleVote);
            self::assertStringContainsString($commission, $seats[0]->labelFr);
            self::assertStringContainsString('non compétiteur', $seats[1]->labelFr);
        }
    }

    public function testNat09TheLevelComesFromTheEventThenFromTheCompetition(): void
    {
        self::assertSame(AppealJuryRules::FRENCH_CHAMPIONSHIP, AppealJuryRules::levelOf(frenchChampionship: true, nationalCompetition: false));
        self::assertSame(AppealJuryRules::NATIONAL, AppealJuryRules::levelOf(frenchChampionship: false, nationalCompetition: true));
        self::assertSame(AppealJuryRules::REGIONAL, AppealJuryRules::levelOf(frenchChampionship: false, nationalCompetition: false));
    }

    public function testNat12EverySeatIsLabelledInBothLanguagesAndTheVersionCoversEverySeason(): void
    {
        foreach (['2010', '2027'] as $season) {
            $rules = AppealJuryRules::forSeason($season);
            self::assertSame(1, $rules->version);
            self::assertNotEmpty($rules->principles);
            foreach (AppealJuryRules::levels() as $level) {
                foreach ($rules->seats($level) as $seat) {
                    self::assertNotSame($seat->label('fr'), $seat->label('en'), $seat->code);
                }
            }
        }
    }

    /**
     * @param list<AppealJurySeat> $seats
     *
     * @return list<string>
     */
    private static function codes(array $seats): array
    {
        return array_map(static fn (AppealJurySeat $seat): string => $seat->code, $seats);
    }
}
