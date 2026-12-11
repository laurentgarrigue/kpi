<?php

namespace App\MatchMedals;

use App\MatchMedals\Model\Award;
use App\MatchMedals\Model\AwardScope;

/**
 * Counts of the rarity measure (§ 13.6): for each code, the team-games, games or game-referee pairs that received it,
 * and the possible ones — reliable games only for a timeline medal, without the games where the code is withheld.
 */
final class RaritySample
{
    private const SIDES_PER_GAME = 2;

    /** @var list<array{reliable: bool, referees: int, withheld: list<string>}> */
    private array $games = [];
    /** @var array<string, array<string, true>> code => awarded keys (game-side, game, game-referee) */
    private array $awarded = [];

    /** @param list<string> $withheld codes the game's competition does not award */
    public function add(MatchMedals $result, array $withheld): void
    {
        $gameId = $result->timeline->game->id;
        $this->games[] = ['reliable' => $result->timeline->isReliable(), 'referees' => count($result->timeline->referees()), 'withheld' => $withheld];
        foreach ($result->awards as $award) {
            $this->awarded[$award->code][self::key($gameId, $award)] = true;
        }
    }

    /**
     * Share (%) of the possible awards that received the code; null without any possible award.
     *
     * @param AwardScope $scope Team for a team or player medal (counted by team-game), Game for a label, Referee
     */
    public function rate(string $code, AwardScope $scope, bool $needsReliableTimeline): ?float
    {
        $possible = 0;
        foreach ($this->games as $game) {
            if (($needsReliableTimeline && !$game['reliable']) || in_array($code, $game['withheld'], true)) {
                continue;
            }
            $possible += match ($scope) {
                AwardScope::Game => 1,
                AwardScope::Referee => $game['referees'],
                default => self::SIDES_PER_GAME,
            };
        }

        return $possible === 0 ? null : 100 * count($this->awarded[$code] ?? []) / $possible;
    }

    /** A team medal and its player version count once per team-game; a referee medal once per referee. */
    private static function key(int $gameId, Award $award): string
    {
        return match ($award->scope) {
            AwardScope::Game => (string) $gameId,
            AwardScope::Referee => $gameId.'-r'.$award->matric,
            default => $gameId.'-'.$award->side,
        };
    }
}
