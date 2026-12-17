<?php

namespace App\MatchMedals;

use App\MatchMedals\Catalog\MedalCatalog;
use App\MatchMedals\Catalog\MedalSurface;
use App\MatchMedals\Stats\MedalScope;
use App\MatchMedals\Stats\MedalStatsData;
use App\PublicResults\Scope\ResultsScope;
use App\PublicResults\SqlFilters;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/** Read side of the stored medals for the public pages (§ 6.4): one game, the labels of a competition, a team. */
final class MatchMedalReader
{
    public function __construct(private readonly Connection $connection, private readonly MedalCatalog $catalog)
    {
    }

    /**
     * Medals of a game visible on the surface; empty arrays when the game is not validated (MED-01).
     *
     * @return array{reliable: bool|null, labels: list<string>, team: list<array<string, mixed>>, player: list<array<string, mixed>>, referee: list<array<string, mixed>>}
     */
    public function forGame(int $gameId, MedalSurface $surface): array
    {
        $empty = ['reliable' => null, 'sport_spirit' => false, 'labels' => [], 'team' => [], 'player' => [], 'referee' => []];
        $game = $this->connection->fetchAssociative(
            "SELECT j.Code_saison season, j.Code_competition competition FROM kp_match_insight i
            INNER JOIN kp_match m ON (m.Id = i.match_id) INNER JOIN kp_journee j ON (j.Id = m.Id_journee)
            WHERE i.match_id = ? AND i.is_eligible = 1 AND m.Validation = 'O'",
            [$gameId],
        );
        if ($game === false) {
            return $empty;
        }
        $thresholds = $this->catalog->thresholdsOf($game['season']);
        $data = new MedalStatsData($this->connection, new MedalScope($game['season'], [$game['competition']]), $thresholds);
        if (!isset($data->games()[$gameId])) {
            return $empty;
        }
        $rarest = $this->rarestFirst($game['season'], $this->catalog->visibleCodes($surface));
        $visible = $this->catalog->visibleCodes($surface);
        $medals = array_values(array_filter($data->medals(), static fn (array $m): bool => $m['match_id'] === $gameId && in_array($m['code'], $visible, true)));
        $team = [];
        foreach (array_filter($medals, static fn (array $m): bool => $m['scope'] === 'team') as $m) {
            $key = $m['code'].$m['side'];
            $team[$key] ??= ['code' => $m['code'], 'side' => $m['side'], 'count' => 0, 'events' => [], 'share_tokens' => []];
            ++$team[$key]['count'];
            $team[$key]['share_tokens'][] = $m['share_token'];
            if ($m['event_id'] !== null) {
                $team[$key]['events'][] = ['event_id' => $m['event_id'], 'seconds' => $m['seconds']];
            }
        }
        $referee = [];
        foreach (array_filter($medals, static fn (array $m): bool => $m['scope'] === 'referee') as $m) {
            $referee[$m['code']]['code'] = $m['code'];
            $referee[$m['code']]['share_tokens'][] = $m['share_token'];
        }

        $players = array_values(array_filter($medals, static fn (array $m): bool => $m['scope'] === 'player' && $m['team_id'] !== null));
        usort($players, static fn (array $a, array $b): int => $rarest($a['code'], $b['code']));
        $team = array_values($team);
        usort($team, static fn (array $a, array $b): int => $rarest($a['code'], $b['code'], $b['count'] <=> $a['count']));

        return [
            'reliable' => $data->games()[$gameId]['timeline_reliable'],
            'sport_spirit' => MedalCatalog::isSportSpirit([$game['competition']], $thresholds),
            'labels' => array_values(array_intersect($data->labels($gameId), $visible)),
            'team' => $team,
            'player' => array_map(static fn (array $m): array => [
                'code' => $m['code'],
                'side' => $m['side'],
                ...$data->player((int) $m['team_id'], (int) $m['matric']),
                'event_id' => $m['event_id'],
                'seconds' => $m['seconds'],
                'share_token' => $m['share_token'],
            ], $players),
            // common to both referees of the game (§ 9.1); one attribution, so one token, per referee
            'referee' => array_values($referee),
        ];
    }

    /** @return array<int, list<string>> visible labels by game id, Goal Fest included */
    public function competitionLabels(string $season, string $competition, MedalSurface $surface): array
    {
        $data = new MedalStatsData($this->connection, new MedalScope($season, [$competition]), $this->catalog->thresholdsOf($season));
        $visible = $this->catalog->visibleCodes($surface, 'label');
        $labels = [];
        foreach (array_keys($data->games()) as $gameId) {
            $game = array_values(array_intersect($data->labels($gameId), $visible));
            if ($game !== []) {
                $labels[$gameId] = $game;
            }
        }

        return $labels;
    }

    /**
     * Medals of a team (kp_equipe number) over a season, by code, with the games concerned (§ 9.2, MED-49). A player
     * medal without a team version counts for the team; one with a team version counts once.
     *
     * @return list<array{code: string, count: int, games: list<array<string, mixed>>}>
     */
    public function teamSeason(int $teamNumber, string $season, MedalSurface $surface): array
    {
        $competitions = $this->connection->fetchFirstColumn(
            "SELECT DISTINCT ce.Code_compet FROM kp_competition_equipe ce INNER JOIN kp_competition c ON (c.Code = ce.Code_compet AND c.Code_saison = ce.Code_saison)
            WHERE ce.Numero = ? AND ce.Code_saison = ? AND " . SqlFilters::PUBLIC_COMPETITION,
            [$teamNumber, $season],
        );
        $data = new MedalStatsData($this->connection, new MedalScope($season, $competitions), $this->catalog->thresholdsOf($season));
        $visible = $this->catalog->visibleCodes($surface, 'medal');
        $teamCodes = $this->codesWithATeamVersion();
        $byCode = [];
        foreach ($data->medals() as $m) {
            $team = $data->team($m['team_id']);
            if ($team === null || $team['number'] !== $teamNumber || !in_array($m['code'], $visible, true)
                || $m['scope'] === 'referee' || ($m['scope'] === 'player' && in_array($m['code'], $teamCodes, true))) {
                continue;
            }
            $byCode[$m['code']] ??= ['code' => $m['code'], 'count' => 0, 'games' => []];
            ++$byCode[$m['code']]['count'];
            $byCode[$m['code']]['games'][$m['match_id']] ??= ['side' => $m['side'], ...$data->gameSummary($m['match_id']), 'share_tokens' => []];
            $byCode[$m['code']]['games'][$m['match_id']]['share_tokens'][] = $m['share_token'];
        }
        foreach ($this->groupMedals($season, $teamNumber, null, $surface) as $code) {
            $byCode[$code] ??= ['code' => $code, 'count' => 0, 'games' => []];
            ++$byCode[$code]['count'];
        }
        $rarest = $this->rarestFirst($season, [...$visible, ...$this->catalog->visibleCodes($surface, 'group')]);
        uasort($byCode, static fn (array $a, array $b): int => $rarest($a['code'], $b['code'], $b['count'] <=> $a['count']));

        return array_values(array_map(static fn (array $c): array => [...$c, 'games' => array_values($c['games'])], $byCode));
    }

    /**
     * Medals of a team over a perimeter (an event, a gameday or a group), for app2's team page: the team's own, and the
     * players' (§ 9.1, MED-63, MED-64). The team is identified by a `kp_competition_equipe` Id and found again in the
     * other competitions of the perimeter by its number. No licence number: a player is named and numbered.
     *
     * @return array{team: list<array{code: string, count: int}>, players: list<array<string, mixed>>}|null null for an unknown team
     */
    public function teamInScope(ResultsScope $scope, int $teamId, MedalSurface $surface): ?array
    {
        $number = $this->connection->fetchOne('SELECT Numero FROM kp_competition_equipe WHERE Id = ?', [$teamId]);
        if ($number === false || $number === null) {
            return null;
        }
        $journees = $this->connection->fetchAllAssociative(
            "SELECT j.Id, j.Code_saison season, j.Code_competition competition FROM kp_journee j
            INNER JOIN kp_competition c ON (c.Code = j.Code_competition AND c.Code_saison = j.Code_saison) {$scope->join()}
            WHERE j.Publication = 'O' AND " . SqlFilters::PUBLIC_COMPETITION . " AND {$scope->condition()}",
            $scope->parameters(),
        );
        $matchIds = $journees === [] ? [] : array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT Id FROM kp_match WHERE Id_journee IN (?)',
            [array_column($journees, 'Id')],
            [ArrayParameterType::INTEGER],
        ));
        $competitionsBySeason = [];
        foreach ($journees as $journee) {
            $competitionsBySeason[$journee['season']][$journee['competition']] = $journee['competition'];
        }
        $visible = $this->catalog->visibleCodes($surface, 'medal');
        $teamVersion = $this->codesWithATeamVersion();
        $team = [];
        $teamGames = [];
        $players = [];
        foreach ($competitionsBySeason as $season => $competitions) {
            $data = new MedalStatsData($this->connection, new MedalScope((string) $season, array_values($competitions)), $this->catalog->thresholdsOf((string) $season));
            foreach ($data->medals() as $m) {
                $owner = $data->team($m['team_id']);
                if ($owner === null || $owner['number'] !== (int) $number || !in_array($m['code'], $visible, true)
                    || $m['scope'] === 'referee' || !in_array($m['match_id'], $matchIds, true)) {
                    continue;
                }
                if ($m['scope'] === 'team' || !in_array($m['code'], $teamVersion, true)) {
                    $team[$m['code']] = ($team[$m['code']] ?? 0) + 1;
                    $teamGames[$m['code']] = self::withGame($teamGames[$m['code']] ?? [], $m, $data);
                }
                if ($m['scope'] === 'player' && $m['matric'] !== null) {
                    $key = (string) $m['matric'];
                    $players[$key] ??= [...$data->player((int) $m['team_id'], (int) $m['matric']), 'medals' => [], 'games' => []];
                    $players[$key]['medals'][$m['code']] = ($players[$key]['medals'][$m['code']] ?? 0) + 1;
                    $players[$key]['games'][$m['code']] = self::withGame($players[$key]['games'][$m['code']] ?? [], $m, $data);
                }
            }
        }
        $groups = $this->connection->fetchAllAssociative(
            "SELECT DISTINCT c.Code_saison season, c.Code_ref code FROM kp_journee j
            INNER JOIN kp_competition c ON (c.Code = j.Code_competition AND c.Code_saison = j.Code_saison) WHERE j.Id IN (?)",
            [array_column($journees, 'Id') ?: [0]],
            [ArrayParameterType::INTEGER],
        );
        foreach ($groups as $group) {
            foreach ($this->groupMedals((string) $group['season'], (int) $number, (string) $group['code'], $surface) as $code) {
                $team[$code] = ($team[$code] ?? 0) + 1;
            }
        }
        $season = array_key_first($competitionsBySeason);
        $rarest = $this->rarestFirst($season === null ? null : (string) $season, [...$visible, ...$this->catalog->visibleCodes($surface, 'group')]);
        // each counter lists its games, each with the tokens of its attributions (FEATURE_MEDAL_SHARING.md § 5.1)
        $ranked = static function (array $counts, array $games) use ($rarest): array {
            uksort($counts, static fn (string $a, string $b): int => $rarest($a, $b, $counts[$b] <=> $counts[$a]));

            return array_map(
                static fn (string $code, int $count): array => ['code' => $code, 'count' => $count, 'games' => array_values($games[$code] ?? [])],
                array_keys($counts),
                $counts,
            );
        };
        $players = array_map(
            static fn (array $p): array => [...array_diff_key($p, ['games' => true]), 'medals' => $ranked($p['medals'], $p['games'])],
            array_values($players),
        );
        usort($players, static fn (array $a, array $b): int => [$a['number'] ?? PHP_INT_MAX, $a['last_name'], $a['first_name']] <=> [$b['number'] ?? PHP_INT_MAX, $b['last_name'], $b['first_name']]);
        $sportSpirit = $competitionsBySeason !== [];
        foreach ($competitionsBySeason as $s => $competitions) {
            $sportSpirit = $sportSpirit && MedalCatalog::isSportSpirit(array_values($competitions), $this->catalog->thresholdsOf((string) $s));
        }

        return ['sport_spirit' => $sportSpirit, 'team' => $ranked($team, $teamGames), 'players' => $players];
    }

    /**
     * One more attribution in the games of a counter: the game's summary, once, and the attribution's token.
     *
     * @param array<int, array<string, mixed>> $games
     * @param array<string, mixed>             $medal
     *
     * @return array<int, array<string, mixed>>
     */
    private static function withGame(array $games, array $medal, MedalStatsData $data): array
    {
        $games[$medal['match_id']] ??= [...$data->gameSummary($medal['match_id']), 'share_tokens' => []];
        $games[$medal['match_id']]['share_tokens'][] = $medal['share_token'];

        return $games;
    }

    /**
     * Comparator putting the rarest medals first (§ 13.6, MED-97): more stars first (none last), then the tie-break given
     * (usually the count), then the catalogue order.
     *
     * @param list<string> $order visible codes in catalogue order
     *
     * @return \Closure(string, string, int=): int
     */
    private function rarestFirst(?string $season, array $order): \Closure
    {
        $stars = array_map(static fn (array $s): int => (int) $s['stars'], $this->catalog->starsOf($season));
        $position = array_flip($order);

        return static fn (string $a, string $b, int $tie = 0): int => (($stars[$b] ?? 0) <=> ($stars[$a] ?? 0)) ?: $tie ?: (($position[$a] ?? PHP_INT_MAX) <=> ($position[$b] ?? PHP_INT_MAX));
    }

    /** @return list<string> group medals of a team number over a season (one group, or all), visible on the surface (§ 13.5) */
    private function groupMedals(string $season, int $teamNumber, ?string $group, MedalSurface $surface): array
    {
        $codes = $this->connection->fetchFirstColumn(
            'SELECT code FROM kp_group_medal WHERE season = ? AND team_number = ? AND (? IS NULL OR group_code = ?) ORDER BY code',
            [$season, $teamNumber, $group, $group],
        );

        return array_values(array_intersect($codes, $this->catalog->visibleCodes($surface, 'group')));
    }

    /** @return list<string> codes of the medals that also exist for a team: their player version is not added to the team's count */
    private function codesWithATeamVersion(): array
    {
        return array_column(array_filter($this->catalog->all(), static fn (array $r): bool => str_contains((string) $r['scopes'], 'T')), 'code');
    }
}
