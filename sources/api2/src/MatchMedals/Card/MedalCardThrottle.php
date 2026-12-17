<?php

namespace App\MatchMedals\Card;

use App\PublicSite\FixedWindowThrottle;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Rate limit of the cards not in the cache (FEATURE_MEDAL_SHARING.md § 11.3, SHARE-18): 30 a minute and per IP address,
 * as the public PDFs; beyond, the fallback image. Private addresses (Docker network) are not limited.
 */
class MedalCardThrottle
{
    public const LIMIT = 30;
    private const WINDOW_SECONDS = 60;

    public function __construct(private readonly FixedWindowThrottle $throttle)
    {
    }

    /** Counts a rendering; true when it is beyond the limit. */
    public function exceeded(?string $clientIp): bool
    {
        if ($clientIp === null || IpUtils::isPrivateIp($clientIp)) {
            return false;
        }

        return $this->throttle->hit('medal_card.'.$clientIp, self::LIMIT, self::WINDOW_SECONDS) !== null;
    }
}
