<?php

namespace App\Tests\Unit\Scoring;

use App\Scoring\DirectChannel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Nom du canal d'incrustation directe (FEATURE_DIRECT_OVERLAY.md § 3, R1). */
final class DirectChannelTest extends TestCase
{
    /** @return iterable<string, array{?string, ?string, string}> */
    public static function defaults(): iterable
    {
        yield 'lieu et terrain' => ['Bastia', '2', 'bastia-2'];
        yield 'DIR-11 lieu avec tiret' => ['Corbeil-Essonnes', '1', 'corbeil-essonnes-1'];
        yield 'accents, espaces et apostrophe' => ["Saint-Étienne l'Étrat", '3', 'saint-etienne-l-etrat-3'];
        yield 'sans lieu' => [null, '2', '2'];
        yield 'sans terrain' => ['Bastia', '', 'bastia-1'];
        yield 'ni lieu ni terrain' => ['', null, '1'];
    }

    #[DataProvider('defaults')]
    public function testDefaultName(?string $place, ?string $pitch, string $expected): void
    {
        self::assertSame($expected, DirectChannel::defaultFor($place, $pitch));
    }

    public function testATypedNameIsNormalisedSoThatEveryWritingReachesTheSameChannel(): void
    {
        self::assertSame('corbeil-essonnes-1', DirectChannel::normalise(' Corbeil Essonnes-1 '));
        self::assertNull(DirectChannel::normalise(' -- '));
        self::assertNull(DirectChannel::normalise(str_repeat('a', DirectChannel::MAX_LENGTH + 1)));
    }

    public function testTheLongestPlaceAndPitchFit(): void
    {
        $channel = DirectChannel::defaultFor(str_repeat('a', 50), str_repeat('1', 30));

        self::assertSame($channel, DirectChannel::normalise($channel));
    }
}
