<?php

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Jwt\StaticTokenProvider;
use Symfony\Component\Mercure\MockHub;
use Symfony\Component\Mercure\Update;

/**
 * Incrustation directe (FEATURE_DIRECT_OVERLAY.md) : un match envoyé depuis la console sur un canal, sans événement,
 * sans worker et sans jeton.
 *
 * Fixtures : match 9401 (journée 9201, hors événement, passé), 9404 (journée 9202, lieu Rivecity, terrain 1).
 */
final class ScoringDirectDisplayTest extends ApiTestCase
{
    private const MATCH = 9401;
    private const OTHER_MATCH = 9404;
    private const CHANNEL = 'corbeil-essonnes-1';
    private const PUBLIC_URI = '/scoring/direct/' . self::CHANNEL;
    private const ADMIN_URI = '/admin/scoring/direct/' . self::CHANNEL;

    private Connection $db;

    /** @var list<Update> */
    private array $published = [];

    private bool $hubIsDown = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = $this->beginWrites();
        static::getContainer()->set(HubInterface::class, new MockHub(
            'http://hub.test/.well-known/mercure',
            new StaticTokenProvider('jwt'),
            function (Update $update): string {
                if ($this->hubIsDown) {
                    throw new \RuntimeException('hub down');
                }
                $this->published[] = $update;

                return 'urn:uuid:test';
            }
        ));
    }

    /** @return array<mixed> */
    private function send(int $matchId = self::MATCH, bool $force = false, int $expectedStatus = 200, string $uri = self::ADMIN_URI): array
    {
        return $this->requestAs('TSUPER', 'PUT', $uri, ['matchId' => $matchId, 'force' => $force], $expectedStatus);
    }

    private function setStatus(string $status): void
    {
        $this->db->executeStatement("UPDATE kp_match SET Validation = '', Publication = 'N', Statut = ? WHERE Id = ?", [$status, self::MATCH]);
    }

    private function goalAtTheConsole(): void
    {
        $this->requestAs('TSUPER', 'PUT', '/admin/scoring/gameParam/' . self::MATCH, ['param' => 'ScoreDetailA', 'value' => '4']);
    }

    /** @return list<string> */
    private function topics(): array
    {
        return array_merge(...array_map(static fn (Update $update): array => $update->getTopics(), $this->published));
    }

    public function testDir01AMatchWithoutEventNorPublicationNorTodayIsShown(): void
    {
        $this->setStatus('ON');

        $this->send();
        $body = $this->getJson(self::PUBLIC_URI);

        self::assertSame(self::MATCH, $body['current']['id']);
        self::assertSame('ON', $body['current']['statut']);
        self::assertSame(self::MATCH, $body['state']['matchId']);
        self::assertTrue($body['state']['exists']);
        self::assertSame('/scoring/direct/' . self::CHANNEL, $body['topicBase']);
        self::assertArrayHasKey('finalScoreDelay', $body['settings']);
    }

    public function testDir20TheMatchCarriesTheLogoOfEachTeam(): void
    {
        $this->db->executeStatement("UPDATE kp_competition_equipe SET logo = 'KIP/logo/custom.png' WHERE Id = 9301");
        $this->db->executeStatement("UPDATE kp_competition_equipe SET logo = NULL, Code_club = 'ZZZZ' WHERE Id = 9302");
        $this->send();

        $match = $this->getJson(self::PUBLIC_URI)['current'];

        self::assertSame('KIP/logo/custom.png', $match['logoA']);
        self::assertNull($match['logoB'], 'ni logo, ni logo de club, ni drapeau : null, pas le logo vide');
    }

    public function testDir02AGoalSignalsTheChannelWithoutTheWorker(): void
    {
        $this->setStatus('ON');
        $this->send();
        $this->published = [];

        $this->goalAtTheConsole();

        self::assertSame(['/scoring/direct/' . self::CHANNEL . '/program'], $this->topics());
        self::assertSame('program', $this->published[0]->getType());
        self::assertSame(4, $this->getJson(self::PUBLIC_URI)['state']['scoreA']);
    }

    public function testAMatchThatIsNotOnAirSignalsNothing(): void
    {
        $this->setStatus('ON');

        $this->goalAtTheConsole();

        self::assertSame([], $this->published);
    }

    public function testDir03And04SendingSignalsTheChannelAndReplacesTheEndedMatch(): void
    {
        self::assertNull($this->getJson(self::PUBLIC_URI)['current'], 'canal vide : réponse vide, pas une erreur');

        $this->send();
        $this->send(self::OTHER_MATCH);

        self::assertCount(2, $this->published);
        self::assertSame(self::OTHER_MATCH, $this->getJson(self::PUBLIC_URI)['current']['id']);
    }

    public function testDir05AMatchStillRunningIsReplacedOnlyWhenConfirmed(): void
    {
        $this->send(self::OTHER_MATCH);

        $conflict = $this->send(expectedStatus: 409);
        self::assertSame(self::OTHER_MATCH, $conflict['onAir']['matchId']);
        self::assertSame(self::OTHER_MATCH, $this->getJson(self::PUBLIC_URI)['current']['id']);

        $this->send(force: true);
        self::assertSame(self::MATCH, $this->getJson(self::PUBLIC_URI)['current']['id']);
    }

    public function testSendingTheSameMatchAgainNeedsNoConfirmation(): void
    {
        $this->send(self::OTHER_MATCH);

        self::assertSame(self::OTHER_MATCH, $this->send(self::OTHER_MATCH)['onAir']['matchId']);
    }

    public function testDir06StoppingEmptiesTheOverlay(): void
    {
        $this->send();
        $this->published = [];

        $this->requestAs('TSUPER', 'DELETE', self::ADMIN_URI . '?matchId=' . self::MATCH);

        self::assertCount(1, $this->published);
        $body = $this->getJson(self::PUBLIC_URI);
        self::assertNull($body['current']);
        self::assertNull($body['state']);
    }

    public function testStoppingLeavesAMatchSentMeanwhileByAnotherTable(): void
    {
        $this->send(self::OTHER_MATCH);

        $body = $this->requestAs('TSUPER', 'DELETE', self::ADMIN_URI . '?matchId=' . self::MATCH);

        self::assertSame(self::OTHER_MATCH, $body['onAir']['matchId']);
    }

    public function testDir06AnExpiredChannelIsEmptyAndFree(): void
    {
        $this->send(self::OTHER_MATCH);
        $this->db->executeStatement("UPDATE scoring_direct_display SET expires_at = '2020-01-01 00:00:00'");

        self::assertNull($this->getJson(self::PUBLIC_URI)['current']);
        $this->send();
    }

    /** Le match suivant du même terrain, en attente, hors événement comme le premier. */
    private function prepareNextMatch(string $pitch = '1'): void
    {
        $this->db->executeStatement("UPDATE kp_match SET Id_journee = 9201, Terrain = ?, Statut = 'ATT' WHERE Id = ?", [$pitch, self::OTHER_MATCH]);
    }

    /** @return array<mixed> */
    private function follow(bool $force = false, int $from = self::MATCH, int $to = self::OTHER_MATCH): array
    {
        return $this->requestAs('TSUPER', 'POST', self::ADMIN_URI . '/follow', ['from' => $from, 'matchId' => $to, 'force' => $force]);
    }

    public function testDir12TheNextMatchIsChainedWithoutExtendingTheExpiry(): void
    {
        $this->prepareNextMatch();
        $this->send();
        $this->db->executeStatement("UPDATE scoring_direct_display SET expires_at = '2099-01-01 00:00:00'");
        $this->published = [];

        $body = $this->follow();

        self::assertSame('sent', $body['outcome']);
        self::assertStringStartsWith('2099-01-01', $body['onAir']['expiresAt']);
        self::assertCount(1, $this->published);
        self::assertSame(self::OTHER_MATCH, $this->getJson(self::PUBLIC_URI)['current']['id']);
    }

    public function testDir13NothingIsChainedOnceStoppedExpiredOrTakenOver(): void
    {
        $this->prepareNextMatch();
        $this->send();
        $this->db->executeStatement("UPDATE scoring_direct_display SET expires_at = '2020-01-01 00:00:00'");
        self::assertSame('stopped', $this->follow()['outcome']);

        $this->send();
        $this->requestAs('TSUPER', 'DELETE', self::ADMIN_URI . '?matchId=' . self::MATCH);
        self::assertSame('stopped', $this->follow()['outcome']);

        $this->send();
        self::assertSame('stopped', $this->follow(from: 9402)['outcome']);
        self::assertSame(self::MATCH, $this->getJson(self::PUBLIC_URI)['current']['id']);
    }

    public function testDir14AnEndedMatchIsNeverChained(): void
    {
        $this->send();

        self::assertSame('ended', $this->follow(force: true, to: 9402)['outcome']);
        self::assertSame(self::MATCH, $this->getJson(self::PUBLIC_URI)['current']['id']);
    }

    public function testDir15AMatchStillPlayedOrAnotherPitchNeedsAConfirmation(): void
    {
        $this->prepareNextMatch('2');
        $this->send();
        self::assertSame('confirm_pitch', $this->follow()['outcome']);

        $this->requestAs('TSUPER', 'DELETE', self::ADMIN_URI . '?matchId=' . self::MATCH);
        $this->db->executeStatement('DELETE FROM scoring_live_state WHERE id_match = ?', [self::MATCH]);
        $this->setStatus('ON');
        $this->send();
        self::assertSame('confirm_running', $this->follow()['outcome']);
        self::assertSame(self::MATCH, $this->getJson(self::PUBLIC_URI)['current']['id']);

        self::assertSame('sent', $this->follow(force: true)['outcome']);
    }

    public function testDir16OptionsAreInheritedThenOverriddenByTheChannelAndAppliedAtOnce(): void
    {
        $this->send();
        $default = $this->getJson(self::PUBLIC_URI)['settings'];
        self::assertSame(['score,clock,shotclock,penalty,next', 'club', 'transparent'], [$default['blocks'], $default['teamFormat'], $default['background']]);
        $this->published = [];

        $this->requestAs('TSUPER', 'PUT', '/admin/scoring/direct', ['pitch' => '', 'blocks' => ['clock', 'score'], 'background' => 'magenta']);
        $this->requestAs('TSUPER', 'PUT', '/admin/scoring/direct', ['pitch' => self::CHANNEL, 'background' => 'lime']);

        $settings = $this->getJson(self::PUBLIC_URI)['settings'];
        self::assertSame(['score,clock', 'lime'], [$settings['blocks'], $settings['background']]);
        self::assertSame(array_fill(0, 2, '/scoring/direct/' . self::CHANNEL . '/program'), $this->topics());
        self::assertSame('magenta', $this->getJson('/scoring/direct/autre-1')['settings']['background']);
    }

    public function testDir17OnlyKnownChannelsAndListedValuesAreAccepted(): void
    {
        $this->send();

        $this->requestAs('TSUPER', 'PUT', '/admin/scoring/direct', ['pitch' => 'inconnu-1', 'lang' => 'en'], 400);
        $this->requestAs('TSUPER', 'PUT', '/admin/scoring/direct', ['pitch' => self::CHANNEL, 'lang' => 'de'], 400);
        $this->requestAs('TSUPER', 'PUT', '/admin/scoring/direct', ['pitch' => self::CHANNEL, 'blocks' => ['score', 'fact']], 400);
    }

    public function testDir18TheChannelsOnAirAreListed(): void
    {
        $this->send();
        $body = $this->requestAs('TSUPER', 'GET', '/admin/scoring/direct');
        self::assertSame([self::CHANNEL], array_column($body['active'], 'channel'));
        self::assertSame(self::MATCH, $body['active'][0]['onAir']['matchId']);
        self::assertSame('TSUPER', $body['active'][0]['sentBy']);

        $this->requestAs('TSUPER', 'DELETE', self::ADMIN_URI . '?matchId=' . self::MATCH);
        $body = $this->requestAs('TSUPER', 'GET', '/admin/scoring/direct');
        self::assertSame([], $body['active']);
        self::assertContains(self::CHANNEL, $body['channels']);
    }

    public function testDir07TheFeatureIsReservedToProfile1(): void
    {
        foreach (['GET', 'PUT', 'DELETE'] as $method) {
            $this->requestAs('TADMIN', $method, self::ADMIN_URI . '?matchId=' . self::MATCH, $method === 'PUT' ? ['matchId' => self::MATCH] : null, 403);
        }
        $this->requestAs('TADMIN', 'GET', '/admin/scoring/direct', expectedStatus: 403);
        $this->requestAs('TADMIN', 'PUT', '/admin/scoring/direct', ['lang' => 'en'], 403);
        $this->requestAs('TADMIN', 'POST', self::ADMIN_URI . '/follow', ['from' => 1, 'matchId' => self::MATCH], 403);
        $this->requestAs('TADMIN', 'GET', '/admin/scoring/direct/match/' . self::MATCH, expectedStatus: 403);
    }

    public function testDir08TheSubscriberTokenIsLimitedToTheChannel(): void
    {
        $token = $this->getJson(self::PUBLIC_URI)['mercureToken'];
        $claims = json_decode((string) base64_decode(strtr(explode('.', $token)[1], '-_', '+/')), true);

        self::assertSame(['/scoring/direct/' . self::CHANNEL . '/{type}'], $claims['mercure']['subscribe']);
    }

    public function testDir09AHubDownNeverBreaksTheConsole(): void
    {
        $this->setStatus('ON');
        $this->send();
        $this->hubIsDown = true;

        $this->goalAtTheConsole();

        self::assertSame(4, $this->getJson(self::PUBLIC_URI)['state']['scoreA']);
    }

    public function testDir11TheDefaultChannelIsThePlaceAndThePitch(): void
    {
        $this->db->executeStatement("UPDATE kp_journee SET Lieu = 'Corbeil-Essonnes' WHERE Id = 9201");

        $body = $this->requestAs('TSUPER', 'GET', '/admin/scoring/direct/match/' . self::MATCH);

        self::assertSame(self::CHANNEL, $body['channel']);
        self::assertNull($body['onAir']);
    }

    public function testAMatchOnAirIsFoundBackOnItsRenamedChannel(): void
    {
        $this->send(uri: '/admin/scoring/direct/Finale%20Dames');

        $body = $this->requestAs('TSUPER', 'GET', '/admin/scoring/direct/match/' . self::MATCH);

        self::assertSame('finale-dames', $body['channel']);
        self::assertSame(self::MATCH, $body['onAir']['matchId']);
    }

    public function testAWaitingMatchIsPresentedAsTheNextOne(): void
    {
        $this->setStatus('ATT');
        $this->send();

        self::assertSame(self::MATCH, $this->getJson(self::PUBLIC_URI)['next']['id']);
    }

    public function testUnknownMatchAndInvalidChannelAreRefused(): void
    {
        $this->send(999999999, expectedStatus: 404);
        $this->send(uri: '/admin/scoring/direct/---', expectedStatus: 400);
        $this->getJson('/scoring/direct/---', 404);
    }

    public function testThePublicAnswerIsPrivateRevalidatedAndClosedToOtherSites(): void
    {
        $this->client->request('GET', self::PUBLIC_URI);
        $headers = $this->client->getResponse()->headers;
        self::assertStringContainsString('private', (string) $headers->get('Cache-Control'));

        $this->client->request('GET', self::PUBLIC_URI, server: ['HTTP_IF_NONE_MATCH' => (string) $headers->get('ETag')]);
        self::assertSame(304, $this->client->getResponse()->getStatusCode());

        $this->client->request('GET', self::PUBLIC_URI, server: ['HTTP_ORIGIN' => 'https://autre.example', 'HTTP_SEC_FETCH_SITE' => 'cross-site']);
        self::assertSame(403, $this->client->getResponse()->getStatusCode());
    }
}
