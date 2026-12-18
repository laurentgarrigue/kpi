<?php

namespace App\Tests\Integration;

use App\MatchMedals\Card\MedalCardCache;
use App\MatchMedals\Card\MedalCardFormat;
use App\MatchMedals\Catalog\MedalCatalog;
use App\MatchMedals\Catalog\MedalSurface;
use App\MatchMedals\MatchMedalService;
use App\Tests\Support\FakeGotenbergClient;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

/**
 * app:medal-cards:prerender (SHARE-19), app:medal-cards:fallback (§ 11.4) and app:medal-cards:purge (§ 10, § 11.3) on
 * the TSTMED fixtures (season 2998). Gotenberg is the test fake.
 */
final class MedalCardsCommandsTest extends ApiTestCase
{
    private Connection $db;

    private MedalCardCache $cache;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = $this->beginWrites();
        static::getContainer()->get(MatchMedalService::class)->computeSeason('2998');
        $this->cache = static::getContainer()->get(MedalCardCache::class);
        (new Filesystem())->remove($this->cache->directory());
        // the only ★★★ element of the season
        $this->db->executeStatement("UPDATE kp_medal_season SET stars = '{\"opener\":{\"stars\":3,\"rate\":4.0},\"fair_play\":{\"stars\":2,\"rate\":30.0}}' WHERE season = '2998'");
    }

    public function testShare19ThePrerenderingRendersTheSquareFrenchCardOfTheRareAttributionsComputedSinceTheDayBefore(): void
    {
        $expected = $this->db->fetchFirstColumn("SELECT s.token FROM kp_medal_share s INNER JOIN kp_match_insight i ON (i.match_id = s.match_id AND i.season = '2998') WHERE s.code = 'opener' ORDER BY s.token");
        self::assertNotEmpty($expected);

        $tester = $this->console('app:medal-cards:prerender');

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertCount(count($expected), $this->gotenberg()->screenshots, 'one card at a time, ★★★ and more only');
        self::assertSame($expected, $this->cachedTokens('square-fr-app2'));
        self::assertStringContainsString(count($expected) . ' rendered', $tester->getDisplay());
    }

    public function testShare19GamesComputedBeforeTheDayBeforeAreLeftToTheVisitors(): void
    {
        $this->db->executeStatement("UPDATE kp_match_insight SET computed_at = NOW() - INTERVAL 3 DAY WHERE season = '2998'");

        $this->console('app:medal-cards:prerender');

        self::assertSame([], $this->gotenberg()->screenshots);
    }

    public function testTheRevealOfASeasonRendersItsRareCardsFromAMatchDay(): void
    {
        $this->db->executeStatement("UPDATE kp_match_insight SET computed_at = NOW() - INTERVAL 3 DAY WHERE season = '2998'");

        $this->console('app:medal-cards:prerender', ['--season' => '2998', '--since' => '2999-01-01']);
        self::assertSame([], $this->gotenberg()->screenshots, 'no game played since');

        $this->console('app:medal-cards:prerender', ['--season' => '2998']);
        self::assertNotEmpty($this->gotenberg()->screenshots);
    }

    public function testThePrerenderingRefusesASinceWithoutSeasonOrAnInvalidDate(): void
    {
        foreach ([['--since' => '2998-05-01'], ['--season' => '98'], ['--season' => '2998', '--since' => '2998-02-30'], ['--season' => '2998', '--since' => 'yesterday']] as $options) {
            self::assertSame(Command::INVALID, $this->console('app:medal-cards:prerender', $options)->getStatusCode(), json_encode($options));
        }
        self::assertSame([], $this->gotenberg()->screenshots);
    }

    public function testTheFallbackImagesCoverEveryPublishedMedalInEveryFormatAndLanguage(): void
    {
        $codes = static::getContainer()->get(MedalCatalog::class)->visibleCodes(MedalSurface::Public, 'medal');

        $tester = $this->console('app:medal-cards:fallback');

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertCount(count($codes) * count(MedalCardFormat::cases()) * 2, $this->gotenberg()->screenshots);
        foreach (MedalCardFormat::cases() as $format) {
            foreach (['fr', 'en'] as $lang) {
                self::assertSame(FakeGotenbergClient::JPEG, $this->cache->fallback('opener', $format->value, $lang));
            }
        }
        $html = $this->gotenberg()->screenshots[0]['html'];
        self::assertStringNotContainsString('qrcode.svg', $html, 'no holder, no QR code');
        self::assertStringNotContainsString('class="holder"', $html);
    }

    public function testTheFallbackCommandFailsWhenGotenbergIsUnavailable(): void
    {
        $this->gotenberg()->unavailable = true;

        self::assertSame(Command::FAILURE, $this->console('app:medal-cards:fallback')->getStatusCode());
    }

    public function testThePurgeRemovesTheCardsNotReadFor90DaysOrEveryCardOfAToken(): void
    {
        $this->cache->putCard('AAAAAAAA', MedalCardFormat::Square, 'fr', 'app3', '1', 'old');
        $this->cache->putCard('AAAAAAAA', MedalCardFormat::Og, 'fr', 'app3', '1', 'recent');
        $this->cache->putCard('BBBBBBBB', MedalCardFormat::Square, 'fr', 'app3', '1', 'recent');
        $this->cache->putFallback('opener', 'square', 'fr', 'fallback');
        touch($this->cardFile('AAAAAAAA-square'), strtotime('-91 days'));
        touch($this->cache->directory() . '/fallback/opener-square-fr.jpg', strtotime('-200 days'));

        self::assertStringContainsString('1 not read', $this->console('app:medal-cards:purge')->getDisplay());
        self::assertSame(['AAAAAAAA', 'BBBBBBBB'], $this->cachedTokens('og-fr-app3', 'square-fr-app3'));
        self::assertSame('fallback', $this->cache->fallback('opener', 'square', 'fr'), 'the fallback images are kept');

        self::assertStringContainsString('1 deleted', $this->console('app:medal-cards:purge', ['--token' => 'AAAAAAAA'])->getDisplay());
        self::assertSame(['BBBBBBBB'], $this->cachedTokens('og-fr-app3', 'square-fr-app3'));
        self::assertSame(Command::INVALID, $this->console('app:medal-cards:purge', ['--token' => '../x'])->getStatusCode());
    }

    /** @param array<string, string> $options */
    private function console(string $command, array $options = []): CommandTester
    {
        $tester = new CommandTester((new Application(static::$kernel))->find($command));
        $tester->execute($options);

        return $tester;
    }

    /** @return list<string> tokens of the cached cards of these "{format}-{lang}-{origin}" */
    private function cachedTokens(string ...$variants): array
    {
        $tokens = [];
        foreach (glob($this->cache->directory() . '/cards/*/*.jpg') ?: [] as $file) {
            foreach ($variants as $variant) {
                if (preg_match('/^([0-9A-Za-z]{8})-' . preg_quote($variant, '/') . '-\d+\.jpg$/', basename($file), $m) === 1) {
                    $tokens[] = $m[1];
                }
            }
        }
        sort($tokens);

        return array_values(array_unique($tokens));
    }

    private function cardFile(string $prefix): string
    {
        $files = glob($this->cache->directory() . '/cards/*/' . $prefix . '-*.jpg') ?: [];
        self::assertCount(1, $files);

        return $files[0];
    }

    private function gotenberg(): FakeGotenbergClient
    {
        return static::getContainer()->get(FakeGotenbergClient::class);
    }
}
