<?php

namespace App\MatchMedals\Share;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Token of an attribution (FEATURE_MEDAL_SHARING.md § 2): 8 base62 characters derived from its natural key by HMAC with
 * the application secret. Stable across recalculations, not guessable, holds no personal data. The registry
 * (kp_medal_share) keeps the first token given to a natural key, so a later change of secret never breaks a shared link.
 */
final class MedalShareToken
{
    public const LENGTH = 8;
    private const ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

    public function __construct(
        #[Autowire('%kernel.secret%')]
        private readonly string $secret,
    ) {
    }

    public function fromNaturalKey(string $naturalKey): string
    {
        $bytes = hash_hmac('sha256', $naturalKey, $this->secret, true);
        $token = '';
        for ($i = 0; $i < self::LENGTH; ++$i) {
            $token .= self::ALPHABET[ord($bytes[$i]) % strlen(self::ALPHABET)];
        }

        return $token;
    }

    public static function isWellFormed(string $token): bool
    {
        return preg_match('/^[0-9A-Za-z]{'.self::LENGTH.'}$/D', $token) === 1;
    }
}
