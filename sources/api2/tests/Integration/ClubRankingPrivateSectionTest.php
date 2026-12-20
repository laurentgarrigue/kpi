<?php

namespace App\Tests\Integration;

use App\ClubRanking\Data\Gameday;
use App\ClubRanking\Data\TeamEntry;
use App\ClubRanking\Model\Scale;
use App\ClubRanking\SeasonDataLoader;

/**
 * Le classement des clubs ignore la section Privé (PUBLIC_DISPLAY_RULES.md § 4.5) : les sauvegardes et bacs à sable
 * du groupe M engagent de vraies équipes, qui ne doivent rapporter aucun point. Fixture : PRV (groupe TSTPRV,
 * section 999), journée 9281, équipes 9871 (Alpha) et 9872 (Bravo).
 */
final class ClubRankingPrivateSectionTest extends ApiTestCase
{
    public function testAff09TheClubRankingLoadsNothingFromThePrivateSection(): void
    {
        $loader = self::getContainer()->get(SeasonDataLoader::class);
        self::assertInstanceOf(SeasonDataLoader::class, $loader);

        $data = $loader->load(new Scale('2999', [], []));

        self::assertNull($data->competition('PRV'));
        self::assertNotNull($data->competition('RCH'), 'les autres compétitions restent chargées');
        self::assertNotContains('PRV', array_map(static fn (TeamEntry $entry): string => $entry->competition, $data->teamEntries));
        self::assertNotContains(9281, array_map(static fn (Gameday $gameday): int => $gameday->id, $data->gamedays));
    }

    public function testTheClubRankingLoadsNothingFromAnUnpublishedCompetitionOrGameday(): void
    {
        $loader = self::getContainer()->get(SeasonDataLoader::class);
        self::assertInstanceOf(SeasonDataLoader::class, $loader);

        $data = $loader->load(new Scale('2999', [], []));

        self::assertNull($data->competition('RNP'), 'compétition non publiée');
        self::assertNotNull($data->competition('RCH'), 'compétition publiée');
        $gamedays = array_map(static fn (Gameday $gameday): int => $gameday->id, $data->gamedays);
        self::assertNotContains(9203, $gamedays, 'journée non publiée d\'une compétition publiée');
        self::assertContains(9201, $gamedays, 'journée publiée');
    }
}
