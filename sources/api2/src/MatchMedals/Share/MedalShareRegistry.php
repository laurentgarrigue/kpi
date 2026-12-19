<?php

namespace App\MatchMedals\Share;

use Doctrine\DBAL\Connection;

/**
 * Registry of the attribution tokens (FEATURE_MEDAL_SHARING.md § 2, § 11.1). The natural key of a kp_match_medal row
 * is computed in SQL (KEYED_MEDALS_SQL), so that the public endpoints join their medals to their token; the token is
 * computed here, once, and kept for ever (INSERT IGNORE on the natural key): a recalculation finds the same keys, a
 * withdrawn attribution keeps its token (its page then says « no longer awarded »).
 *
 * The key is converted to ascii_bin, the collation of kp_medal_share.natural_key: left in utf8mb4_unicode_ci the join
 * ignores the unique index and scans the whole table for every query (prod outage of 2026-12-20).
 */
final class MedalShareRegistry
{
    /**
     * kp_match_medal with its natural key `{match}-{code}-{t|p|r}-{holder}-{rank}`: holder = side of a team, licence
     * number of a player or a referee; rank = order of the attribution among the same medal of the same holder in the
     * game (row order = order of the sheet, rows being rewritten in that order at every computation).
     */
    public const KEYED_MEDALS_SQL = "SELECT mm.*, CONVERT(CONCAT_WS('-', mm.match_id, mm.code, LEFT(mm.scope, 1),
            IF(mm.scope = 'team', mm.team_side, mm.person_matric),
            ROW_NUMBER() OVER (PARTITION BY mm.match_id, mm.code, mm.scope, IF(mm.scope = 'team', mm.team_side, mm.person_matric) ORDER BY mm.id)
        ) USING ascii) COLLATE ascii_bin natural_key FROM kp_match_medal mm";

    private const SCOPES = ['t' => 'team', 'p' => 'player', 'r' => 'referee'];

    public function __construct(
        private readonly Connection $connection,
        private readonly MedalShareToken $tokens,
    ) {
    }

    /** Gives a token to the attributions of a game that have none yet. */
    public function registerGame(int $gameId): void
    {
        $this->register('WHERE k.match_id = ?', [$gameId]);
    }

    /** @return int attributions registered: those computed before the registry existed, or missed */
    public function registerMissing(): int
    {
        return $this->register('', []);
    }

    public function resolve(string $token): ?MedalShare
    {
        if (!MedalShareToken::isWellFormed($token)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(
            'SELECT s.token, s.natural_key, k.id medal_id, k.team_side FROM kp_medal_share s
            LEFT JOIN ('.self::KEYED_MEDALS_SQL.' WHERE mm.match_id = (SELECT match_id FROM kp_medal_share WHERE token = ?)) k ON (k.natural_key = s.natural_key)
            WHERE s.token = ?',
            [$token, $token],
        );
        if ($row === false) {
            return null;
        }
        [$gameId, $code, $scope, $holder] = explode('-', (string) $row['natural_key']);
        $isTeam = $scope === 't';

        return new MedalShare(
            (string) $row['token'],
            (int) $gameId,
            $code,
            self::SCOPES[$scope],
            $isTeam ? $holder : ($row['team_side'] === null ? null : (string) $row['team_side']),
            $isTeam ? null : (int) $holder,
            $row['medal_id'] === null ? null : (int) $row['medal_id'],
        );
    }

    /** @param list<int> $params */
    private function register(string $where, array $params): int
    {
        $missing = $this->connection->fetchAllAssociative(
            'SELECT k.natural_key, k.match_id, k.code FROM ('.self::KEYED_MEDALS_SQL.') k
            LEFT JOIN kp_medal_share s ON (s.natural_key = k.natural_key) '.($where === '' ? 'WHERE' : $where.' AND').' s.token IS NULL',
            $params,
        );
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        foreach ($missing as $row) {
            $this->connection->executeStatement(
                'INSERT IGNORE INTO kp_medal_share (token, natural_key, match_id, code, created_at) VALUES (?, ?, ?, ?, ?)',
                [$this->tokens->fromNaturalKey((string) $row['natural_key']), $row['natural_key'], $row['match_id'], $row['code'], $now],
            );
        }

        return count($missing);
    }
}
