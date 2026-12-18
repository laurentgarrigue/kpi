<?php

namespace App\MatchMedals\Share;

use App\MatchMedals\Catalog\MedalCatalog;
use App\MatchMedals\Catalog\MedalSurface;
use App\PublicResults\CompetitionRules;
use App\PublicResults\SqlFilters;
use App\PublicResults\TeamLogos;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Public attributions, as the sharing page, the card and the page « Dernières médailles » show them
 * (FEATURE_MEDAL_SHARING.md § 4, § 7, § 9): the medal, the pill, the holder and the game. Only attributions of validated
 * and published games whose medal is published on the surface (§ 1.1 « Révélation »). No licence number, birth date or
 * sex in the result (SHARE-15): the birth date only shortens a minor's name, the sex only chooses the pill.
 */
final class MedalAttributions
{
    private const FEMALE = 'F';
    /** What a list shows of a medal; the sharing page adds its explanation and rarity rate. */
    public const MEDAL_FIELDS = ['code', 'family', 'name_fr', 'name_en', 'icon', 'icon_svg', 'stars'];

    public function __construct(
        private readonly Connection $connection,
        private readonly MedalCatalog $catalog,
        private readonly TeamLogos $logos,
    ) {
    }

    /**
     * @param string            $medalFilter SQL condition on kp_match_medal `mm`, applied before the ranks are numbered
     *                                       (always the whole games: a rank counts among the attributions of a game)
     * @param string            $filter      SQL condition on the attribution `k`, the game `m`, the gameday `j`, the competition `c`
     * @param list<int|string>  $medalParams
     * @param list<int|string>  $params
     * @param list<string>|null $medalFields fields of the medal kept; null = all of MedalCatalog::present()
     *
     * @return list<array<string, mixed>> rarest first within a day, latest day first
     */
    public function find(
        MedalSurface $surface,
        string $medalFilter,
        array $medalParams,
        string $filter = '1 = 1',
        array $params = [],
        ?array $medalFields = self::MEDAL_FIELDS,
    ): array {
        $visible = $this->catalog->visibleCodes($surface, 'medal');
        if ($visible === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            "SELECT k.id medal_id, k.code, k.scope, k.team_side, k.match_id, s.token,
                m.Date_match, m.Heure_match, m.ScoreA, m.ScoreB, j.Phase, j.Lieu, j.Code_competition, j.Code_saison,
                c.Titre_actif, c.Libelle, c.Soustitre,
                ta.Id t_a_id, ta.Numero t_a_number, ta.Libelle t_a_name, ta.logo t_a_logo, ta.Code_club t_a_club,
                tb.Id t_b_id, tb.Numero t_b_number, tb.Libelle t_b_name, tb.logo t_b_logo, tb.Code_club t_b_club,
                (SELECT e.Id FROM kp_evenement_journee ej INNER JOIN kp_evenement e ON (e.Id = ej.Id_evenement)
                    WHERE ej.Id_journee = j.Id AND e.Publication = 'O' ORDER BY e.Id LIMIT 1) event_id,
                l.Nom, l.Prenom, l.Naissance, l.Sexe, COALESCE(mj.Numero, cej.Numero) player_number
            FROM (".MedalShareRegistry::KEYED_MEDALS_SQL." WHERE $medalFilter) k
            INNER JOIN kp_medal_share s ON (s.natural_key = k.natural_key)
            INNER JOIN kp_match m ON (m.Id = k.match_id)
            INNER JOIN kp_journee j ON (j.Id = m.Id_journee)
            INNER JOIN kp_competition c ON (c.Code = j.Code_competition AND c.Code_saison = j.Code_saison)
            LEFT JOIN kp_competition_equipe ta ON (ta.Id = m.Id_equipeA)
            LEFT JOIN kp_competition_equipe tb ON (tb.Id = m.Id_equipeB)
            LEFT JOIN kp_licence l ON (l.Matric = k.person_matric)
            LEFT JOIN kp_match_joueur mj ON (mj.Id_match = k.match_id AND mj.Matric = k.person_matric)
            LEFT JOIN kp_competition_equipe_joueur cej ON (cej.Id_equipe = k.team_id AND cej.Matric = k.person_matric)
            WHERE m.Validation = 'O' AND ".SqlFilters::PUBLISHED_GAMES." AND k.code IN (?) AND ($filter)
            ORDER BY m.Date_match DESC, m.Heure_match DESC, k.match_id DESC, k.id",
            [...$medalParams, $visible, ...$params],
            [...array_fill(0, count($medalParams), \PDO::PARAM_STR), ArrayParameterType::STRING, ...array_fill(0, count($params), \PDO::PARAM_STR)],
        );
        $rows = $this->logos->fill($rows, 't_a_', 't_b_');
        $medals = [];
        $attributions = [];
        foreach ($rows as $row) {
            $season = (string) $row['Code_saison'];
            $medals[$season][$row['code']] ??= $this->medal($season, (string) $row['code'], $medalFields);
            $attributions[] = $this->present($row, $medals[$season][$row['code']]);
        }
        $order = array_flip($visible);
        // stable: the latest day first, then the rarest, then the catalogue order (§ 9.1)
        usort($attributions, static fn (array $a, array $b): int => [$b['game']['date'], $b['medal']['stars'] ?? 0, $order[$a['medal']['code']]]
            <=> [$a['game']['date'], $a['medal']['stars'] ?? 0, $order[$b['medal']['code']]]);

        return $attributions;
    }

    /**
     * @param list<string>|null $fields
     *
     * @return array<string, mixed>
     */
    private function medal(string $season, string $code, ?array $fields): array
    {
        $medal = $this->catalog->present(
            (array) $this->catalog->find($code),
            $this->catalog->thresholdsOf($season),
            $this->catalog->starsOf($season),
            $this->catalog->sportSpiritWithheld($season),
        );

        return $fields === null ? $medal : array_intersect_key($medal, array_flip($fields));
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $medal
     *
     * @return array<string, mixed>
     */
    private function present(array $row, array $medal): array
    {
        $team = static fn (string $prefix): ?array => $row[$prefix.'id'] === null ? null : [
            'id' => (int) $row[$prefix.'id'],
            'number' => $row[$prefix.'number'] === null ? null : (int) $row[$prefix.'number'],
            'name' => (string) $row[$prefix.'name'],
            'logo' => $row[$prefix.'logo'] ?: TeamLogos::EMPTY_LOGO,
        ];
        $game = [
            'id' => (int) $row['match_id'],
            'date' => $row['Date_match'],
            'time' => $row['Heure_match'] === null || $row['Heure_match'] === '' ? null : substr((string) $row['Heure_match'], 0, 5),
            'phase' => $row['Phase'],
            'team_a' => $team('t_a_'),
            'team_b' => $team('t_b_'),
            'score_a' => self::score($row['ScoreA']),
            'score_b' => self::score($row['ScoreB']),
        ];
        $holderTeam = $row['team_side'] === null ? null : $game['team_'.strtolower((string) $row['team_side'])];

        return [
            'share_token' => $row['token'],
            'medal' => $medal,
            ...$this->holder($row, (string) $row['Code_saison'], $holderTeam),
            'game' => $game,
            'competition' => [
                'code' => (string) $row['Code_competition'],
                'season' => (string) $row['Code_saison'],
                'label' => CompetitionRules::displayTitle((string) $row['Titre_actif'], $row['Libelle'], $row['Soustitre']),
                'venue' => $row['Lieu'],
                'event_id' => $row['event_id'] === null ? null : (int) $row['event_id'],
            ],
        ];
    }

    /**
     * @param array<string, mixed>      $row
     * @param array<string, mixed>|null $team
     *
     * @return array{badge: string, holder: array<string, mixed>}
     */
    private function holder(array $row, string $season, ?array $team): array
    {
        $scope = (string) $row['scope'];
        if ($scope === 'team') {
            return ['badge' => 'team', 'holder' => ['scope' => 'team', 'display_name' => null, 'number' => null, 'team' => $team]];
        }
        $isPlayer = $scope === 'player';

        return [
            'badge' => $isPlayer ? ($row['Sexe'] === self::FEMALE ? 'player_female' : 'player') : 'referee',
            'holder' => [
                'scope' => $scope,
                'display_name' => MedalHolderName::display((string) $row['Prenom'], (string) $row['Nom'], $row['Naissance'], $season),
                'number' => $isPlayer ? self::score($row['player_number']) : null,
                // the team of a player is named, without its logo: logos are for team cards only (§ 4.1)
                'team' => $isPlayer && $team !== null ? array_diff_key($team, ['logo' => true]) : null,
            ],
        ];
    }

    private static function score(mixed $value): ?int
    {
        return $value === null || trim((string) $value) === '' ? null : (int) $value;
    }
}
