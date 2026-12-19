<?php

namespace App\Tests\Unit\PublicSite;

use App\PublicSite\DisplayProfile;
use App\PublicSite\PublicDisplayRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Catalogue `public-display` (PUBLIC_DISPLAY_RULES.md §§ 3 et 4). */
final class PublicDisplayRulesTest extends TestCase
{
    /** @return iterable<string, array{string, ?int, DisplayProfile}> */
    public static function profiles(): iterable
    {
        foreach (['CHPT', 'CP', 'MULTI'] as $type) {
            yield "{$type} privé" => [$type, 999, DisplayProfile::Private];
            yield "{$type} Divers" => [$type, 100, DisplayProfile::Misc];
        }
        yield 'MULTI national' => ['MULTI', 2, DisplayProfile::Multi];
        yield 'CP international' => ['CP', 1, DisplayProfile::Phased];
        yield 'CHPT régional' => ['CHPT', 3, DisplayProfile::Championship];
        yield 'CHPT sans section' => ['CHPT', null, DisplayProfile::Championship];
    }

    #[DataProvider('profiles')]
    public function testAff01TheProfileFollowsThePriorityOrder(string $type, ?int $section, DisplayProfile $expected): void
    {
        self::assertSame($expected, PublicDisplayRules::profile($type, $section));
    }

    public function testAff06TabsAndDefaultTabOfEachProfile(): void
    {
        $all = ['info', 'games', 'pitches', 'progress', 'ranking', 'stats'];
        self::assertSame($all, PublicDisplayRules::tabs(DisplayProfile::Championship));
        self::assertSame($all, PublicDisplayRules::tabs(DisplayProfile::Phased));
        self::assertSame(['info', 'ranking'], PublicDisplayRules::tabs(DisplayProfile::Multi));
        self::assertSame(['info'], PublicDisplayRules::tabs(DisplayProfile::Misc));
        self::assertSame([], PublicDisplayRules::tabs(DisplayProfile::Private));

        self::assertSame('games', PublicDisplayRules::defaultTab(DisplayProfile::Championship, 'ON'));
        self::assertSame('ranking', PublicDisplayRules::defaultTab(DisplayProfile::Phased, 'END'));
        self::assertSame('ranking', PublicDisplayRules::defaultTab(DisplayProfile::Multi, 'ATT'));
        self::assertSame('info', PublicDisplayRules::defaultTab(DisplayProfile::Misc, 'END'));
        self::assertNull(PublicDisplayRules::defaultTab(DisplayProfile::Private, 'END'));
    }

    public function testAff07OnlyChampionshipsAndPhasedCompetitionsAreFollowedLive(): void
    {
        self::assertTrue(PublicDisplayRules::hasLiveView(DisplayProfile::Championship));
        self::assertTrue(PublicDisplayRules::hasLiveView(DisplayProfile::Phased));
        self::assertFalse(PublicDisplayRules::hasLiveView(DisplayProfile::Multi));
        self::assertFalse(PublicDisplayRules::hasLiveView(DisplayProfile::Misc));
        self::assertFalse(PublicDisplayRules::hasLiveView(DisplayProfile::Private));
    }

    public function testAff05MultiAndPrivateCompetitionsHaveNoRendezVous(): void
    {
        self::assertTrue(PublicDisplayRules::hasRendezVous(DisplayProfile::Misc));
        self::assertTrue(PublicDisplayRules::hasRendezVous(DisplayProfile::Phased));
        self::assertTrue(PublicDisplayRules::hasRendezVous(DisplayProfile::Championship));
        self::assertFalse(PublicDisplayRules::hasRendezVous(DisplayProfile::Multi));
        self::assertFalse(PublicDisplayRules::hasRendezVous(DisplayProfile::Private));
    }

    public function testAff10OnlyPublicSectionsAreInTheApp(): void
    {
        self::assertTrue(PublicDisplayRules::isInApp(2));
        self::assertFalse(PublicDisplayRules::isInApp(100));
        self::assertFalse(PublicDisplayRules::isInApp(999));
    }

    public function testAff12AnEventIsFollowedLiveOnlyWhenItIsInTheApp(): void
    {
        self::assertTrue(PublicDisplayRules::eventHasLiveView('O'));
        self::assertFalse(PublicDisplayRules::eventHasLiveView('N'));
        self::assertFalse(PublicDisplayRules::eventHasLiveView(null));
    }
}
