<?php

namespace App\Tests\Unit\MatchMedals;

use App\MatchMedals\Card\MedalCardText;
use PHPUnit\Framework\TestCase;

/** FEATURE_MEDAL_SHARING.md § 4.1, § 6 and § 8: the texts of a medal card. */
final class MedalCardTextTest extends TestCase
{
    private const SITE = 'https://www.kayak-polo.info';

    public function testShare06TheHashtagsAlwaysStartWithKpi(): void
    {
        self::assertSame('#KPI #médaillesKPI #kayakpolo', MedalCardText::hashtags('fr'));
        self::assertSame('#KPI #KPImedals #canoepolo', MedalCardText::hashtags('en'));
    }

    public function testShare05ThePillSaysWhatKindOfMedalItIs(): void
    {
        self::assertSame(
            ['Médaille de joueur', 'Médaille de joueuse', 'Médaille d’équipe', 'Médaille d’arbitre'],
            array_map(static fn (string $b): string => MedalCardText::badge($b, 'fr'), ['player', 'player_female', 'team', 'referee']),
        );
        self::assertSame(
            ['Player medal', 'Player medal', 'Team medal', 'Referee medal'],
            array_map(static fn (string $b): string => MedalCardText::badge($b, 'en'), ['player', 'player_female', 'team', 'referee']),
        );
    }

    public function testShare07TheQrCodeEncodesTheShortAddressWithItsOriginAndLanguage(): void
    {
        self::assertSame('https://www.kayak-polo.info/m/a1B2c3D4?q=app2', MedalCardText::qrUrl(self::SITE, 'a1B2c3D4', 'fr', 'app2'));
        self::assertSame('https://www.kayak-polo.info/m/a1B2c3D4?q=dernieres&lang=en', MedalCardText::qrUrl(self::SITE.'/', 'a1B2c3D4', 'en', 'dernieres'));
    }

    public function testShare07ThePrintedAddressHasNoSchemeNoWwwAndNoParameter(): void
    {
        self::assertSame('kayak-polo.info/m/a1B2c3D4', MedalCardText::printedUrl(self::SITE, 'a1B2c3D4'));
        self::assertSame('preprod.kayak-polo.info/m/a1B2c3D4', MedalCardText::printedUrl('https://preprod.kayak-polo.info/', 'a1B2c3D4'));
    }

    public function testTheDateIsWrittenInTheLanguageOfTheCard(): void
    {
        self::assertSame('13 mars 2027', MedalCardText::date('2027-03-13', 'fr'));
        self::assertSame('13 March 2027', MedalCardText::date('2027-03-13', 'en'));
        self::assertSame('1er mai 2027', MedalCardText::date('2027-05-01', 'fr'));
    }

    public function testInFrenchTheEnglishNameIsAddedUnlessItIsTheSame(): void
    {
        self::assertSame(['Triplé', 'Hat-trick'], MedalCardText::names(['name_fr' => 'Triplé', 'name_en' => 'Hat-trick'], 'fr'));
        self::assertSame(['Knockout', null], MedalCardText::names(['name_fr' => 'Knockout', 'name_en' => 'Knockout'], 'fr'));
        self::assertSame(['Hat-trick', null], MedalCardText::names(['name_fr' => 'Triplé', 'name_en' => 'Hat-trick'], 'en'));
    }

    public function testTheAlternativeTextNamesTheMedalTheHolderTheCompetitionAndTheDate(): void
    {
        self::assertSame(
            'Triplé consécutif — Théo Marchand, Nationale 1 Hommes, 13 mars 2027',
            MedalCardText::alt('Triplé consécutif', 'Théo Marchand', 'Nationale 1 Hommes', '2027-03-13', 'fr'),
        );
    }

    public function testATeamWithoutLogoShowsTheInitialsOfItsName(): void
    {
        self::assertSame('VL', MedalCardText::initials('Ville-sur-Lac 1'), 'capitalised words');
        self::assertSame('MP', MedalCardText::initials('Medal Papa'));
        self::assertSame('R', MedalCardText::initials('Rennes'));
        self::assertSame('KC', MedalCardText::initials('kayak club 2'), 'no capital: the first words');
        self::assertSame('ÉS', MedalCardText::initials('Étoile Sportive'));
    }
}
