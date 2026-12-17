<?php

namespace App\MatchMedals\Share;

/**
 * A registered attribution (FEATURE_MEDAL_SHARING.md § 2). `available` is false when its game no longer gives it
 * (unvalidated game, changed sheet, retired medal): the token still answers, with « no longer awarded » (§ 7).
 * The licence number stays inside api2: it is never part of a public response (SHARE-15).
 */
final readonly class MedalShare
{
    public bool $available;

    public function __construct(
        public string $token,
        public int $gameId,
        public string $code,
        /** team, player or referee */
        public string $scope,
        /** A or B: the team of the holder (also set for a player) */
        public ?string $side,
        public ?int $matric,
        /** kp_match_medal.id when the attribution is still given, else null */
        public ?int $medalId,
    ) {
        $this->available = $medalId !== null;
    }
}
