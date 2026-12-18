<?php

namespace App\MatchMedals\Card;

use App\MatchMedals\Catalog\MedalCatalog;
use App\MatchMedals\Catalog\MedalSurface;
use App\MatchMedals\Share\MedalAttributions;
use App\MatchMedals\Share\MedalShareReader;
use App\Pdf\PdfRenderingFailed;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The image of an attribution (FEATURE_MEDAL_SHARING.md § 11.3): from the cache, else rendered by Gotenberg one card
 * at a time; a card that cannot be rendered in time, or beyond the rate limit, is replaced by the fallback image of
 * its medal (SHARE-16 to SHARE-18).
 */
class MedalCards
{
    /** The night prerendering (§ 11.5): the square French card shared from app2, of the rare attributions only */
    public const PRERENDER_MIN_STARS = 3;
    private const PRERENDER_LANG = 'fr';
    private const PRERENDER_ORIGIN = 'app2';

    public function __construct(
        private readonly MedalShareReader $shares,
        private readonly MedalCatalog $catalog,
        private readonly MedalCardRenderer $renderer,
        private readonly MedalCardCache $cache,
        private readonly MedalCardThrottle $throttle,
        private readonly Connection $connection,
        private readonly MedalAttributions $attributions,
        /** Longest wait of a card, lock included, before the fallback image (5 s, § 11.3) */
        #[Autowire('%medal_cards.wait_seconds%')]
        private readonly float $waitSeconds,
    ) {
    }

    /** @param string|null $clientIp null for the console (prerendering): never limited */
    public function card(string $token, MedalCardFormat $format, string $lang, string $origin, ?string $clientIp): MedalCardResult
    {
        $attribution = $this->shares->forToken($token);
        if ($attribution === null || !$attribution['available']) {
            return MedalCardResult::notFound();
        }
        $code = (string) $attribution['medal']['code'];
        $stamp = $this->seasonStamp((string) $attribution['competition']['season']);
        $cached = $this->cache->card($token, $format, $lang, $origin, $stamp);
        if ($cached !== null) {
            return MedalCardResult::image($cached);
        }
        if ($this->throttle->exceeded($clientIp)) {
            return MedalCardResult::fallback($code);
        }
        $start = microtime(true);
        $lock = $this->cache->renderLock();
        if (!$lock->acquire($this->waitSeconds)) {
            return MedalCardResult::fallback($code);
        }
        try {
            // rendered meanwhile by the request that held the lock
            $jpeg = $this->cache->card($token, $format, $lang, $origin, $stamp)
                ?? $this->renderer->card($attribution, $format, $lang, $origin, max(0.5, $this->waitSeconds - (microtime(true) - $start)));
            $this->cache->putCard($token, $format, $lang, $origin, $stamp, $jpeg);

            return MedalCardResult::image($jpeg);
        } catch (PdfRenderingFailed) {
            return MedalCardResult::fallback($code);
        } finally {
            $lock->release();
        }
    }

    /** The fallback image of a published medal, once generated; null otherwise. */
    public function fallback(string $code, MedalCardFormat $format, string $lang): ?string
    {
        $medal = $this->catalog->find($code);
        if ($medal === null || !$this->catalog->isVisible($medal, MedalSurface::Public)) {
            return null;
        }

        return $this->cache->fallback($code, $format->value, $lang);
    }

    /**
     * Renders the fallback images of every published medal, in every format and language (§ 11.4), one at a time.
     *
     * @return int images rendered
     *
     * @throws PdfRenderingFailed
     */
    public function renderFallbacks(float $timeoutSeconds): int
    {
        $season = $this->catalog->computedSeasons()[0] ?? null;
        $thresholds = $this->catalog->thresholdsOf($season);
        $stars = $this->catalog->starsOf($season);
        $count = 0;
        foreach ($this->catalog->visible(MedalSurface::Public, 'medal') as $row) {
            $medal = $this->catalog->present($row, $thresholds, $stars);
            foreach (MedalCardFormat::cases() as $format) {
                foreach (MedalCardText::LANGUAGES as $lang) {
                    $lock = $this->cache->renderLock();
                    $lock->acquire($timeoutSeconds);
                    try {
                        $this->cache->putFallback($row['code'], $format->value, $lang, $this->renderer->fallback($medal, $format, $lang, $timeoutSeconds));
                    } finally {
                        $lock->release();
                    }
                    ++$count;
                }
            }
        }

        return $count;
    }

    /**
     * Renders, one at a time, the square French card of the ★★★-and-more attributions published on app2 (SHARE-19):
     * of the games whose medals were computed since $computedSince (the cron: since the day before), or of a season,
     * from the games played on $playedSince (the reveal).
     *
     * @return array{rendered: int, fallback: int}
     */
    public function prerender(?\DateTimeImmutable $computedSince, ?string $season = null, ?string $playedSince = null): array
    {
        [$medalFilter, $medalParams] = $season === null
            ? ['mm.match_id IN (SELECT match_id FROM kp_match_insight WHERE computed_at >= ?)', [($computedSince ?? new \DateTimeImmutable('yesterday'))->format('Y-m-d H:i:s')]]
            : ['mm.match_id IN (SELECT match_id FROM kp_match_insight WHERE season = ?)', [$season]];
        [$filter, $params] = $playedSince === null ? ['1 = 1', []] : ['m.Date_match >= ?', [$playedSince]];
        $counts = ['rendered' => 0, 'fallback' => 0];
        foreach ($this->attributions->find(MedalSurface::App2, $medalFilter, $medalParams, $filter, $params) as $attribution) {
            if (($attribution['medal']['stars'] ?? 0) < self::PRERENDER_MIN_STARS) {
                continue;
            }
            $result = $this->card((string) $attribution['share_token'], MedalCardFormat::Square, self::PRERENDER_LANG, self::PRERENDER_ORIGIN, null);
            ++$counts[$result->jpeg === null ? 'fallback' : 'rendered'];
        }

        return $counts;
    }

    /** The last full computation of the season: a recalculation makes the cards in the cache useless. */
    private function seasonStamp(string $season): string
    {
        $computedAt = $this->connection->fetchOne('SELECT computed_at FROM kp_medal_season WHERE season = ?', [$season]);

        return $computedAt === false || $computedAt === null ? '0' : preg_replace('/\D/', '', (string) $computedAt);
    }
}
