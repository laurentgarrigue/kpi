<?php

namespace App\MatchMedals\Share;

use App\MatchMedals\Catalog\MedalSurface;

/**
 * Data of the sharing page and of the card of one attribution (FEATURE_MEDAL_SHARING.md § 4, § 7, § 11.2). An
 * attribution is shown only while its game gives it, its game is validated and published, and its medal is published
 * on app2 or app3 (§ 1.1 « Révélation »); otherwise it is « no longer available », without any detail.
 */
final class MedalShareReader
{
    /** The sharing page also explains the medal and gives its rarity rate (§ 7). */
    private const MEDAL_FIELDS = [...MedalAttributions::MEDAL_FIELDS, 'explanation_fr', 'explanation_en', 'rate'];

    public function __construct(
        private readonly MedalShareRegistry $registry,
        private readonly MedalAttributions $attributions,
    ) {
    }

    /** @return array<string, mixed>|null null for an unknown token */
    public function forToken(string $token): ?array
    {
        $share = $this->registry->resolve($token);
        if ($share === null) {
            return null;
        }
        $found = $share->available ? $this->attributions->find(
            MedalSurface::Public,
            'mm.match_id = ?',
            [$share->gameId],
            'k.id = ?',
            [$share->medalId],
            self::MEDAL_FIELDS,
        ) : [];

        return $found === []
            ? ['token' => $share->token, 'available' => false]
            : ['token' => $share->token, 'available' => true, ...array_diff_key($found[0], ['share_token' => true])];
    }
}
