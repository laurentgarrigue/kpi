<?php

namespace App\MatchMedals;

use App\MatchMedals\Catalog\MedalCatalog;
use Doctrine\DBAL\Connection;

/**
 * Group medals (FEATURE_MATCH_MEDALS.md § 13.5): team distinctions over a group (every competition of a Code_ref of a
 * season, all phases), computed from the stored results of its eligible games, for the groups that are over only.
 * Started from the admin or the command, never by sync: computing a season replaces its group medals.
 */
final class GroupMedalService
{
    public const FAIR_PLAY = 'group_fair_play';
    public const WALL = 'group_wall';
    public const UNBEATEN = 'group_unbeaten';

    public function __construct(
        private readonly Connection $connection,
        private readonly MedalCatalog $catalog,
        private readonly MedalSettings $settings,
    ) {
    }

    /** @return array{groups: int, medals: int} groups over (computed) and medals given */
    public function computeSeason(string $season, string $user = 'system'): array
    {
        $thresholds = $this->catalog->thresholdsOf($season);
        $active = array_column(array_filter($this->catalog->all(), static fn (array $r): bool => $r['type'] === 'group' && $r['status'] === 'active'), 'code');
        $rows = [];
        $groups = $this->finishedGroups($season);
        foreach ($groups as $group) {
            foreach ($this->teams($season, $group) as $number => $team) {
                if ($team['games'] < $thresholds->groupMinGames) {
                    continue;
                }
                $earned = array_keys(array_filter([
                    self::FAIR_PLAY => $team['cards'] === 0,
                    self::WALL => $team['clean_sheets'] >= $thresholds->groupWallCleanSheets,
                    self::UNBEATEN => $team['defeats'] === 0,
                ]));
                foreach (array_intersect($earned, $active) as $code) {
                    $rows[] = ['season' => $season, 'group_code' => $group, 'team_number' => $number, 'code' => $code, 'games_count' => $team['games']];
                }
            }
        }
        $this->connection->transactional(function () use ($season, $rows): void {
            $this->connection->executeStatement('DELETE FROM kp_group_medal WHERE season = ?', [$season]);
            $now = date('Y-m-d H:i:s');
            foreach ($rows as $row) {
                $this->connection->insert('kp_group_medal', [...$row, 'computed_at' => $now]);
            }
        });
        $this->settings->journalSeason($user, sprintf('Saison %s : médailles de groupe calculées (%d groupes terminés, %d médailles)', $season, count($groups), count($rows)));

        return ['groups' => count($groups), 'medals' => count($rows)];
    }

    /** @return list<string> groups of the season whose games of published gamedays are all validated (§ 13.5, MED-93) */
    private function finishedGroups(string $season): array
    {
        return array_map('strval', $this->connection->fetchFirstColumn(
            "SELECT c.Code_ref FROM kp_competition c
            INNER JOIN kp_journee j ON (j.Code_competition = c.Code AND j.Code_saison = c.Code_saison)
            INNER JOIN kp_match m ON (m.Id_journee = j.Id)
            WHERE c.Code_saison = ? AND c.Code_ref <> '' AND j.Publication = 'O'
            GROUP BY c.Code_ref HAVING SUM(m.Validation <> 'O') = 0
            ORDER BY c.Code_ref",
            [$season],
        ));
    }

    /**
     * Per team number, its eligible computed games of the group: count, cards, clean sheets, defeats.
     *
     * @return array<int, array{games: int, cards: int, clean_sheets: int, defeats: int}>
     */
    private function teams(string $season, string $group): array
    {
        $games = $this->connection->fetchAllAssociative(
            "SELECT m.Id, m.ScoreA, m.ScoreB, ea.Numero number_a, eb.Numero number_b,
                (SELECT COUNT(*) FROM kp_match_card k WHERE k.match_id = m.Id AND k.team_side = 'A') cards_a,
                (SELECT COUNT(*) FROM kp_match_card k WHERE k.match_id = m.Id AND k.team_side = 'B') cards_b
            FROM kp_match_insight i
            INNER JOIN kp_match m ON (m.Id = i.match_id)
            INNER JOIN kp_journee j ON (j.Id = m.Id_journee)
            INNER JOIN kp_competition c ON (c.Code = j.Code_competition AND c.Code_saison = j.Code_saison)
            INNER JOIN kp_competition_equipe ea ON (ea.Id = m.Id_equipeA)
            INNER JOIN kp_competition_equipe eb ON (eb.Id = m.Id_equipeB)
            WHERE i.is_eligible = 1 AND m.Validation = 'O' AND c.Code_ref = ? AND c.Code_saison = ?",
            [$group, $season],
        );
        $teams = [];
        foreach ($games as $g) {
            foreach (['a' => 'b', 'b' => 'a'] as $side => $other) {
                $number = $g["number_$side"];
                if ($number === null) {
                    continue;
                }
                [$for, $against] = [(int) $g['Score'.strtoupper($side)], (int) $g['Score'.strtoupper($other)]];
                $teams[(int) $number] ??= ['games' => 0, 'cards' => 0, 'clean_sheets' => 0, 'defeats' => 0];
                $team = &$teams[(int) $number];
                ++$team['games'];
                $team['cards'] += (int) $g["cards_$side"];
                $team['clean_sheets'] += (int) ($against === 0);
                $team['defeats'] += (int) ($for < $against);
                unset($team);
            }
        }

        return $teams;
    }
}
