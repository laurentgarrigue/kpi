<?php

namespace App\Tests\Integration;

use App\MatchMedals\Card\MedalCardCache;
use App\MatchMedals\MatchMedalService;
use App\Tests\Support\FakeGotenbergClient;
use Doctrine\DBAL\Connection;
use Symfony\Component\Filesystem\Filesystem;

/**
 * GET /medals/cards/{token}/{format}.jpg and /medals/fallback/{code}/{format}.jpg (FEATURE_MEDAL_SHARING.md § 4,
 * § 11.3, § 11.4) on the TSTMED fixtures (game 9461, 1 May 2998, Medal Oscar 4-3 Medal Papa, at Testville).
 * Gotenberg is the test fake; the cards are written to a directory of the test environment, emptied before each test.
 */
final class MedalCardsEndpointTest extends ApiTestCase
{
    /** A public address of its own per run: the counters of the rate limit outlive a test in the cache. */
    private string $publicIp;

    private Connection $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = $this->beginWrites();
        static::getContainer()->get(MatchMedalService::class)->computeSeason('2998');
        (new Filesystem())->remove(static::getContainer()->get(MedalCardCache::class)->directory());
        $this->publicIp = sprintf('198.51.%d.%d', random_int(0, 255), random_int(1, 254));
    }

    public function testShare04ThePlayerCardShowsTheMedalItsHolderAndTheWayBackToKpiAndNothingElse(): void
    {
        $this->db->executeStatement("UPDATE kp_licence SET Naissance = '2970-03-01', Sexe = 'F' WHERE Matric = 9531");
        $this->db->executeStatement("INSERT INTO kp_match_joueur (Id_match, Matric, Numero, Equipe) VALUES (9461, 9531, 7, 'A')");
        $token = $this->token('9461-powerplay-p-9531-1');

        $this->getImage("/medals/cards/$token/square.jpg");

        $card = $this->lastScreenshot();
        $html = $card['html'];
        foreach (['logo-kpi-blue.png', 'Médaille de joueuse', '<i class="num">#7</i>Ana Medal', 'Medal Oscar', 'Médailles Test · 1er mai 2998', '#KPI #médaillesKPI #kayakpolo', "/m/$token</span>", 'qrcode.svg'] as $expected) {
            self::assertStringContainsString($expected, $html);
        }
        $powerplay = array_values(array_filter($this->getJson('/medals/catalog?season=2998')['items'], static fn (array $i): bool => $i['code'] === 'powerplay'))[0];
        foreach (['Testville', 'Medal Papa', 'Poule A', $powerplay['explanation_fr']] as $absent) {
            self::assertStringNotContainsString($absent, $html, "the card shows no score, opponent, venue, rarity rate nor explanation: $absent");
        }
        self::assertArrayHasKey('qrcode.svg', $card['files']);
        self::assertArrayHasKey('agencyfb.ttf', $card['files']);
    }

    public function testATeamCardShowsTheTeamNameAndItsCrest(): void
    {
        $this->getImage('/medals/cards/'.$this->token('9461-opener-t-B-1').'/story.jpg');

        $html = $this->lastScreenshot()['html'];
        self::assertStringContainsString('Médaille d’équipe', $html);
        self::assertStringContainsString('Medal Papa', $html);
        self::assertStringContainsString('class="crest', $html, 'logo of the team, the club or the nation, else its initials');
    }

    public function testShare05And06AnEnglishRefereeCard(): void
    {
        $this->getImage('/medals/cards/'.$this->token('9461-ref_thriller-r-9921-1').'/square.jpg?lang=en&from=dernieres');

        $html = $this->lastScreenshot()['html'];
        self::assertStringContainsString('Referee medal', $html);
        self::assertStringContainsString('#KPI #KPImedals #canoepolo', $html);
        self::assertStringContainsString('1 May 2998', $html);
        self::assertStringContainsString('One R.', $html, 'no birth date: a minor');
    }

    public function testShare08EachFormatHasItsExactSizeAndThePreviewHasNoQrCode(): void
    {
        $token = $this->token('9461-opener-t-B-1');
        $sizes = [];
        foreach (['square', 'story', 'og'] as $format) {
            $this->getImage("/medals/cards/$token/$format.jpg");
            $card = $this->lastScreenshot();
            $sizes[$format] = [$card['width'], $card['height'], isset($card['files']['qrcode.svg'])];
        }

        self::assertSame(['square' => [1080, 1080, true], 'story' => [1080, 1920, true], 'og' => [1200, 630, false]], $sizes);
    }

    public function testShare16ACardInTheCacheIsServedWithoutGotenberg(): void
    {
        $uri = '/medals/cards/'.$this->token('9461-opener-t-B-1').'/square.jpg';

        $this->getImage($uri);
        $this->getImage($uri);

        self::assertCount(1, $this->gotenberg()->screenshots);
        self::assertSame(FakeGotenbergClient::JPEG, $this->client->getResponse()->getContent());
    }

    public function testShare12AWithdrawnUnpublishedOrUnknownAttributionHasNoCard(): void
    {
        foreach ([
            '/medals/cards/'.$this->token('9461-tiebreaker-p-9532-1').'/square.jpg',
            '/medals/cards/zzzzzzzz/square.jpg',
            '/medals/cards/'.$this->token('9461-opener-t-B-1').'/poster.jpg',
        ] as $uri) {
            $this->client->request('GET', $uri);
            self::assertSame(404, $this->client->getResponse()->getStatusCode(), $uri);
        }
        $this->client->request('GET', '/medals/cards/'.$this->token('9461-opener-t-B-1').'/square.jpg?lang=de');
        self::assertSame(400, $this->client->getResponse()->getStatusCode());
        self::assertSame([], $this->gotenberg()->screenshots);
    }

    public function testShare17ACardThatCannotBeRenderedRedirectsToTheFallbackOfItsMedal(): void
    {
        $this->gotenberg()->unavailable = true;

        $this->client->request('GET', '/medals/cards/'.$this->token('9461-opener-t-B-1').'/story.jpg?lang=en');

        self::assertSame(302, $this->client->getResponse()->getStatusCode());
        self::assertSame('../../fallback/opener/story.jpg?lang=en', $this->client->getResponse()->headers->get('Location'));
    }

    public function testShare17OneCardRenderingAtATimeAndAWaitBeyondTheLimitGivesTheFallback(): void
    {
        $lock = static::getContainer()->get(MedalCardCache::class)->renderLock();
        self::assertTrue($lock->acquire(0.0), 'another card is being rendered');

        $this->client->request('GET', '/medals/cards/'.$this->token('9461-opener-t-B-1').'/square.jpg');

        self::assertSame(302, $this->client->getResponse()->getStatusCode());
        self::assertSame([], $this->gotenberg()->screenshots);
        $lock->release();
    }

    public function testShare18BeyondThirtyCardsAMinuteNotInTheCacheTheFallbackIsServed(): void
    {
        $tokens = [$this->token('9461-opener-t-B-1'), $this->token('9461-powerplay-t-A-1')];
        $uris = [];
        foreach ($tokens as $token) {
            foreach (['square', 'story', 'og'] as $format) {
                foreach (['fr', 'en'] as $lang) {
                    foreach (['app2', 'app3', 'dernieres'] as $origin) {
                        $uris[] = "/medals/cards/$token/$format.jpg?lang=$lang&from=$origin";
                    }
                }
            }
        }

        $statuses = [];
        foreach (array_slice($uris, 0, 31) as $uri) {
            $this->client->request('GET', $uri, server: ['REMOTE_ADDR' => $this->publicIp]);
            $statuses[] = $this->client->getResponse()->getStatusCode();
        }

        self::assertSame(array_fill(0, 30, 200), array_slice($statuses, 0, 30));
        self::assertSame(302, $statuses[30]);
    }

    public function testTheFallbackImageIsServedOnceGeneratedAndOnlyForAPublishedMedal(): void
    {
        $this->client->request('GET', '/medals/fallback/opener/square.jpg');
        self::assertSame(404, $this->client->getResponse()->getStatusCode(), 'not generated yet');

        static::getContainer()->get(MedalCardCache::class)->putFallback('opener', 'square', 'fr', FakeGotenbergClient::JPEG);
        $this->getImage('/medals/fallback/opener/square.jpg');

        $this->client->request('GET', '/medals/fallback/tiebreaker/square.jpg');
        self::assertSame(404, $this->client->getResponse()->getStatusCode(), 'published nowhere');
    }

    private function getImage(string $uri): void
    {
        $this->client->request('GET', $uri);
        $response = $this->client->getResponse();
        self::assertSame(200, $response->getStatusCode(), "GET $uri: ".substr((string) $response->getContent(), 0, 300));
        self::assertSame('image/jpeg', $response->headers->get('Content-Type'));
        self::assertStringContainsString('max-age=86400', (string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString('public', (string) $response->headers->get('Cache-Control'));
    }

    /** @return array{html: string, files: array<string, string>, width: int, height: int} */
    private function lastScreenshot(): array
    {
        $screenshots = $this->gotenberg()->screenshots;
        self::assertNotEmpty($screenshots, 'no card rendered');

        return $screenshots[array_key_last($screenshots)];
    }

    private function gotenberg(): FakeGotenbergClient
    {
        return static::getContainer()->get(FakeGotenbergClient::class);
    }

    private function token(string $naturalKey): string
    {
        $token = $this->db->fetchOne('SELECT token FROM kp_medal_share WHERE natural_key = ?', [$naturalKey]);
        self::assertIsString($token, "no token for $naturalKey");

        return $token;
    }
}
