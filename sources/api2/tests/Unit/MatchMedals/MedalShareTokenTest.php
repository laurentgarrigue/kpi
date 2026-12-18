<?php

namespace App\Tests\Unit\MatchMedals;

use App\MatchMedals\Share\MedalShareToken;
use PHPUnit\Framework\TestCase;

/** FEATURE_MEDAL_SHARING.md § 2: the token of an attribution, derived from its natural key. */
final class MedalShareTokenTest extends TestCase
{
    public function testATokenIsEightBase62Characters(): void
    {
        self::assertMatchesRegularExpression('/^[0-9A-Za-z]{8}$/', (new MedalShareToken('secret'))->fromNaturalKey('9461-opener-t-B-1'));
    }

    public function testShare11TheSameNaturalKeyAlwaysGivesTheSameToken(): void
    {
        $tokens = new MedalShareToken('secret');

        self::assertSame($tokens->fromNaturalKey('9461-hat_trick-p-9301-1'), $tokens->fromNaturalKey('9461-hat_trick-p-9301-1'));
    }

    public function testTwoAttributionsGetDifferentTokens(): void
    {
        $tokens = new MedalShareToken('secret');

        self::assertNotSame($tokens->fromNaturalKey('9461-powerplay-p-9301-1'), $tokens->fromNaturalKey('9461-powerplay-p-9301-2'));
    }

    public function testShare15TheTokenCannotBeGuessedWithoutTheSecret(): void
    {
        self::assertNotSame(
            (new MedalShareToken('secret'))->fromNaturalKey('9461-opener-t-B-1'),
            (new MedalShareToken('another secret'))->fromNaturalKey('9461-opener-t-B-1'),
        );
    }

    public function testTheTokenShapeIsCheckedBeforeAnyLookup(): void
    {
        self::assertTrue(MedalShareToken::isWellFormed('a1B2c3D4'));
        self::assertFalse(MedalShareToken::isWellFormed('a1B2c3D'));
        self::assertFalse(MedalShareToken::isWellFormed('a1B2c3D4!'));
        self::assertFalse(MedalShareToken::isWellFormed("a1B2c3D4\n"));
    }
}
