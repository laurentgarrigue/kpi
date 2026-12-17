<?php

namespace App\MatchMedals\Share;

use App\MatchMedals\Catalog\MedalCatalog;
use App\MatchMedals\Catalog\MedalSurface;
use App\PublicResults\CompetitionRules;
use App\PublicResults\SqlFilters;
use App\PublicResults\TeamLogos;
use Doctrine\DBAL\Connection;

/**
 * Data of the sharing page and of the card of one attribution (FEATURE_MEDAL_SHARING.md § 4, § 7, § 11.2). An
 * attribution is shown only while its game gives it, its game is validated and published, and its medal is published
 * on app2 or app3 (§ 1.1 « Révélation »); otherwise it is « no longer available ». No licence number, birth date or
 * sex in the result (SHARE-15): the sex only chooses the pill.
 */
final class MedalShareReader
{
    private const FEMALE = 'F';

    public function __construct(
        private readonly Connection $connection,
        private readonly MedalShareRegistry $registry,
        private readonly MedalCatalog $catalog,
        private readonly TeamLogos $logos,
    ) {
    }

    /** @return array<string, mixed>|null null for an unknown token */
    public function forToken(string $token): ?array
    {
        $share = $this->registry->resolve($token);
        if ($share === null) {
            return null;
        }
        $unavailable = ['token' => $share->token, 'available' => false];
        $medal = $this->catalog->find($share->code);
        $game = $share->available && $medal !== null && $this->catalog->isVisible($medal, MedalSurface::Public) ? $this->game($share->gameId) : null;
        if ($game === null) {
            return $unavailable;
        }
        $season = $game['competition']['season'];
        $holder = $this->holder($share, $game, $season);

        return [
            'token' => $share->token,
            'available' => true,
            'medal' => array_intersect_key(
                $this->catalog->present($medal, $this->catalog->thresholdsOf($season), $this->catalog->starsOf($season), $this->catalog->sportSpiritWithheld($season)),
                array_flip(['code', 'family', 'name_fr', 'name_en', 'explanation_fr', 'explanation_en', 'icon', 'icon_svg', 'stars', 'rate']),
            ),
            'badge' => $holder['badge'],
            'holder' => $holder['public'],
            'game' => $game,
        ];
    }

    /** @return array<string, mixed>|null the game, or null when it is not public any more */
    private function game(int $gameId): ?array
    {
        $row = $this->connection->fetchAssociative(
            "SELECT m.Id, m.Date_match, m.Heure_match, m.ScoreA, m.ScoreB, j.Phase, j.Lieu, j.Code_competition, j.Code_saison,
                c.Titre_actif, c.Libelle, c.Soustitre,
                ta.Id t_a_id, ta.Numero t_a_number, ta.Libelle t_a_name, ta.logo t_a_logo, ta.Code_club t_a_club,
                tb.Id t_b_id, tb.Numero t_b_number, tb.Libelle t_b_name, tb.logo t_b_logo, tb.Code_club t_b_club,
                (SELECT e.Id FROM kp_evenement_journee ej INNER JOIN kp_evenement e ON (e.Id = ej.Id_evenement)
                    WHERE ej.Id_journee = j.Id AND e.Publication = 'O' ORDER BY e.Id LIMIT 1) event_id
            FROM kp_match m INNER JOIN kp_journee j ON (j.Id = m.Id_journee)
            INNER JOIN kp_competition c ON (c.Code = j.Code_competition AND c.Code_saison = j.Code_saison)
            LEFT JOIN kp_competition_equipe ta ON (ta.Id = m.Id_equipeA)
            LEFT JOIN kp_competition_equipe tb ON (tb.Id = m.Id_equipeB)
            WHERE m.Id = ? AND m.Validation = 'O' AND ".SqlFilters::PUBLISHED_GAMES,
            [$gameId],
        );
        if ($row === false) {
            return null;
        }
        $row = $this->logos->fill([$row], 't_a_', 't_b_')[0];
        $team = static fn (string $prefix): ?array => $row[$prefix.'id'] === null ? null : [
            'id' => (int) $row[$prefix.'id'],
            'number' => $row[$prefix.'number'] === null ? null : (int) $row[$prefix.'number'],
            'name' => (string) $row[$prefix.'name'],
            'logo' => $row[$prefix.'logo'] ?: TeamLogos::EMPTY_LOGO,
        ];

        return [
            'id' => (int) $row['Id'],
            'date' => $row['Date_match'],
            'time' => $row['Heure_match'] === null || $row['Heure_match'] === '' ? null : substr((string) $row['Heure_match'], 0, 5),
            'competition' => [
                'code' => (string) $row['Code_competition'],
                'season' => (string) $row['Code_saison'],
                'label' => CompetitionRules::displayTitle((string) $row['Titre_actif'], $row['Libelle'], $row['Soustitre']),
            ],
            'phase' => $row['Phase'],
            'venue' => $row['Lieu'],
            'event_id' => $row['event_id'] === null ? null : (int) $row['event_id'],
            'team_a' => $team('t_a_'),
            'team_b' => $team('t_b_'),
            'score_a' => $row['ScoreA'] === null || trim((string) $row['ScoreA']) === '' ? null : (int) $row['ScoreA'],
            'score_b' => $row['ScoreB'] === null || trim((string) $row['ScoreB']) === '' ? null : (int) $row['ScoreB'],
        ];
    }

    /**
     * @param array<string, mixed> $game
     *
     * @return array{badge: string, public: array<string, mixed>}
     */
    private function holder(MedalShare $share, array $game, string $season): array
    {
        $team = $share->side === null ? null : $game['team_'.strtolower($share->side)];
        if ($share->scope === 'team') {
            return ['badge' => 'team', 'public' => ['scope' => 'team', 'display_name' => null, 'number' => null, 'team' => $team]];
        }
        $person = $this->connection->fetchAssociative(
            'SELECT l.Nom, l.Prenom, l.Naissance, l.Sexe,
                COALESCE((SELECT mj.Numero FROM kp_match_joueur mj WHERE mj.Id_match = ? AND mj.Matric = l.Matric LIMIT 1),
                    (SELECT cej.Numero FROM kp_competition_equipe_joueur cej WHERE cej.Id_equipe = ? AND cej.Matric = l.Matric LIMIT 1)) number
            FROM kp_licence l WHERE l.Matric = ?',
            [$share->gameId, $team['id'] ?? 0, $share->matric],
        ) ?: ['Nom' => '', 'Prenom' => '', 'Naissance' => null, 'Sexe' => null, 'number' => null];
        $isPlayer = $share->scope === 'player';

        return [
            'badge' => $isPlayer ? ($person['Sexe'] === self::FEMALE ? 'player_female' : 'player') : 'referee',
            'public' => [
                'scope' => $share->scope,
                'display_name' => MedalHolderName::display((string) $person['Prenom'], (string) $person['Nom'], $person['Naissance'], $season),
                'number' => $isPlayer && $person['number'] !== null && $person['number'] !== '' ? (int) $person['number'] : null,
                // the team of a player is named, without its logo: logos are for team cards only (§ 4.1)
                'team' => $isPlayer && $team !== null ? ['id' => $team['id'], 'number' => $team['number'], 'name' => $team['name']] : null,
            ],
        ];
    }
}
