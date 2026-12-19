<?php

namespace App\Tests\Unit\MatchMedals;

use App\MatchMedals\Share\MedalHolderName;
use PHPUnit\Framework\TestCase;

/** FEATURE_MEDAL_SHARING.md § 10: the name shown on cards and pages, first name + initial for a minor. */
final class MedalHolderNameTest extends TestCase
{
    public function testAnAdultIsShownWithFullName(): void
    {
        self::assertSame('Théo Marchand', MedalHolderName::display('THÉO', 'MARCHAND', '1998-04-12', '2027'));
    }

    public function testShare13AFourteenYearOldIsShownWithFirstNameAndInitial(): void
    {
        self::assertSame('Jade L.', MedalHolderName::display('Jade', 'LEFEBVRE', '2013-02-01', '2027'));
    }

    public function testEighteenInTheSeasonIsAnAdultSeventeenIsAMinor(): void
    {
        self::assertSame('Lou Martin', MedalHolderName::display('Lou', 'Martin', '2009-12-31', '2027'));
        self::assertSame('Lou M.', MedalHolderName::display('Lou', 'Martin', '2010-01-01', '2027'));
    }

    public function testShare14AnUnknownOrImplausibleBirthDateIsTreatedAsAMinor(): void
    {
        self::assertSame('Léa D.', MedalHolderName::display('Léa', 'Durand', null, '2027'));
        self::assertSame('Léa D.', MedalHolderName::display('Léa', 'Durand', '', '2027'));
        self::assertSame('Léa D.', MedalHolderName::display('Léa', 'Durand', '1901-01-01', '2027'), 'conventional « unknown » date');
        self::assertSame('Léa D.', MedalHolderName::display('Léa', 'Durand', '2026-06-01', '2027'), 'implausible: one year old');
    }

    public function testCompoundNamesKeepTheirCapitals(): void
    {
        self::assertSame('Jean-Marc Le Gall', MedalHolderName::display('JEAN-MARC', 'LE GALL', '1980-01-01', '2027'));
        self::assertSame('Jean-Marc L.', MedalHolderName::display('jean-marc', 'le gall', '2014-01-01', '2027'));
    }

    public function testAMissingLastNameLeavesTheFirstNameAlone(): void
    {
        self::assertSame('Jade', MedalHolderName::display('Jade', '', '2013-01-01', '2027'));
    }
}
