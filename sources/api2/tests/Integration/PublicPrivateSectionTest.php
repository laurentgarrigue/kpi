<?php

namespace App\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * Section Privé (PUBLIC_DISPLAY_RULES.md § 4.5, AFF-09) : la compétition PRV du groupe TSTPRV (section 999) est
 * publiée, terminée en tour final, a une journée (9281), deux équipes (Alpha 101, Bravo 102) et un match validé
 * (9491), mais n'apparaît sur aucune surface publique : chaque URL directe répond 404, chaque liste l'ignore.
 */
final class PublicPrivateSectionTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    /** @return iterable<string, array{string}> */
    public static function directUrls(): iterable
    {
        foreach (['', '/games', '/charts', '/ranking', '/info', '/stats', '/labels', '/calendar.ics'] as $suffix) {
            yield 'competition' . $suffix => ['/competition/2999/PRV' . $suffix];
        }
        yield 'gameday ics' => ['/gameday/9281.ics'];
        yield 'roster' => ['/team/101/roster/2999/PRV'];
        yield 'history' => ['/history/TSTPRV'];
        yield 'game sheet' => ['/game-sheet/9491'];
        yield 'ranking pdf' => ['/pdf/ranking?season=2999&competition=PRV'];
    }

    #[DataProvider('directUrls')]
    public function testAff09PrivateCompetitionUrlsAreNotFound(string $uri): void
    {
        $this->client->request('GET', $uri);

        self::assertSame(404, $this->client->getResponse()->getStatusCode(), $uri);
    }

    /** @return iterable<string, array{string}> */
    public static function lists(): iterable
    {
        yield 'calendar' => ['/calendar?start=2999-09-01&end=2999-09-30'];
        yield 'calendar groups' => ['/calendar/groups'];
        yield 'site fixtures' => ['/fixtures/site'];
        yield 'app fixtures' => ['/fixtures/app'];
        yield 'history' => ['/history'];
        yield 'team sheet' => ['/team/101'];
        yield 'search' => ['/search?q=sauvegarde'];
        yield 'group competitions' => ['/group/2999/TSTPRV/competitions'];
        yield 'group games' => ['/group/2999/TSTPRV/games'];
        yield 'group charts' => ['/group/2999/TSTPRV/charts'];
        yield 'group teams' => ['/group/2999/TSTPRV/teams'];
        yield 'groups of the season' => ['/groups/2999'];
        yield 'team medals' => ['/competition/2999/PRV/team/9871/medals'];
    }

    #[DataProvider('lists')]
    public function testAff09ListsIgnoreThePrivateCompetition(string $uri): void
    {
        self::mockTime('2999-04-02 08:00:00 Europe/Paris');
        $this->client->request('GET', $uri);
        $response = $this->client->getResponse();

        self::assertContains($response->getStatusCode(), [200, 404], $uri);
        $body = (string) $response->getContent();
        foreach (['PRV', 'Sauvegarde', '9281', '9491'] as $trace) {
            self::assertStringNotContainsString($trace, $body, "{$uri} : {$trace}");
        }
    }
}
