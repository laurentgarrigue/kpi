<?php

namespace App\Entente;

use App\ClubRanking\ClubRankingRepository;
use App\Competition\CompetitionLevel;
use App\Eligibility\PlayerEligibilityRules;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Ententes between clubs of a season (DOC/specs/PAGE_ENTENTES.md): declared by profiles 1 and 2, read by the
 * « joueur en règle » rules and by the national club ranking.
 *
 * @phpstan-type ClubLabel array{code: string, label: string}
 */
final class EntenteService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly EntenteRepository $repository,
        private readonly SelectionClubs $selections,
        private readonly ClubRankingRepository $clubRanking,
    ) {
    }

    /** @return list<array{teamNumber: int, label: string, club: string, clubs: list<ClubLabel>}> club of the team first, then its partners */
    public function ententes(string $season): array
    {
        return $this->describe($this->repository->partnersByTeam($season));
    }

    /** @return list<array{teamNumber: int, label: string, club: string, clubs: list<ClubLabel>}> ententes of the previous season not declared yet */
    public function renewable(string $season): array
    {
        return $this->describe(array_diff_key($this->repository->partnersByTeam(self::previousSeason($season)), $this->repository->partnersByTeam($season)));
    }

    /**
     * Teams of the national competitions with a player of a club that is neither theirs nor a partner of their entente.
     *
     * @return list<array{teamNumber: int, label: string, club: string, entries: list<array{id: int, competition: string}>, clubs: list<array{code: string, label: string, players: list<array{matric: int, name: string}>}>}>
     */
    public function toCheck(string $season): array
    {
        $partners = $this->repository->partnersByTeam($season);
        $structures = $this->selections->structureCodes();
        $teams = [];
        foreach ($this->playersOfAnotherClub($season) as $row) {
            $number = (int) $row['Numero'];
            $club = (string) $row['player_club'];
            if (!CompetitionLevel::isNational((string) $row['Code_compet'])
                || SelectionClubs::isSelection((string) $row['Code_club'], $structures)
                || in_array($club, $partners[$number] ?? [], true)) {
                continue;
            }
            $teams[$number] ??= ['teamNumber' => $number, 'label' => (string) $row['Libelle'], 'club' => (string) $row['Code_club'], 'entries' => [], 'clubs' => []];
            $teams[$number]['entries'][(int) $row['Id']] = ['id' => (int) $row['Id'], 'competition' => (string) $row['Code_compet']];
            $teams[$number]['clubs'][$club] ??= ['code' => $club, 'label' => (string) ($row['club_label'] ?? $club), 'players' => []];
            $teams[$number]['clubs'][$club]['players'][(int) $row['Matric']] = ['matric' => (int) $row['Matric'], 'name' => trim($row['Nom'] . ' ' . $row['Prenom'])];
        }

        return array_map(static fn (array $team): array => [
            ...$team,
            'entries' => array_values($team['entries']),
            'clubs' => array_map(static fn (array $club): array => [...$club, 'players' => array_values($club['players'])], array_values($team['clubs'])),
        ], array_values($teams));
    }

    public function declare(string $season, int $teamNumber, string $clubCode): void
    {
        $teamClub = $this->connection->fetchOne('SELECT Code_club FROM kp_equipe WHERE Numero = ?', [$teamNumber]);
        if ($teamClub === false) {
            throw new EntenteError(sprintf('Équipe %d inconnue.', $teamNumber), 422);
        }
        if ($this->selections->contains((string) $teamClub)) {
            throw new EntenteError('Une sélection CR ou CD n\'a pas besoin d\'entente.', 422);
        }
        if ($this->connection->fetchOne('SELECT 1 FROM kp_club WHERE Code = ?', [$clubCode]) === false) {
            throw new EntenteError(sprintf('Club %s inconnu.', $clubCode), 422);
        }
        if ($clubCode === (string) $teamClub) {
            throw new EntenteError('Le club associé est déjà le club de l\'équipe.', 422);
        }
        $this->repository->add($season, $teamNumber, $clubCode);
        $this->clubRanking->markStale($season);
    }

    public function remove(string $season, int $teamNumber, string $clubCode): void
    {
        if ($this->repository->delete($season, $teamNumber, $clubCode) === 0) {
            throw new EntenteError('Entente introuvable.', 404);
        }
        $this->clubRanking->markStale($season);
    }

    /**
     * Declares again the ententes of the previous season, for the chosen teams only.
     *
     * @param list<int> $teamNumbers
     *
     * @return int partner clubs added
     */
    public function renew(string $season, array $teamNumbers): int
    {
        $previous = $this->repository->partnersByTeam(self::previousSeason($season));
        $added = 0;
        foreach (array_unique($teamNumbers) as $teamNumber) {
            foreach ($previous[$teamNumber] ?? [] as $clubCode) {
                $added += $this->repository->add($season, $teamNumber, $clubCode);
            }
        }
        if ($added > 0) {
            $this->clubRanking->markStale($season);
        }

        return $added;
    }

    private static function previousSeason(string $season): string
    {
        return (string) ((int) $season - 1);
    }

    /** @return list<array<string, mixed>> one row per entry and player, ordered by team, club and name */
    private function playersOfAnotherClub(string $season): array
    {
        return $this->connection->fetchAllAssociative(
            "SELECT ce.Id, ce.Numero, ce.Libelle, ce.Code_compet, ce.Code_club, l.Matric, l.Nom, l.Prenom, l.Numero_club AS player_club, c.Libelle AS club_label
             FROM kp_competition_equipe ce
             JOIN kp_competition_equipe_joueur cej ON cej.Id_equipe = ce.Id
             JOIN kp_licence l ON l.Matric = cej.Matric
             LEFT JOIN kp_club c ON c.Code = l.Numero_club
             WHERE ce.Code_saison = ? AND cej.Capitaine IN (?) AND l.Numero_club <> ce.Code_club AND l.Numero_club <> ''
             ORDER BY ce.Libelle, ce.Numero, ce.Code_compet, l.Numero_club, l.Nom, l.Prenom",
            [$season, PlayerEligibilityRules::PLAYING_STATUSES],
            [ParameterType::STRING, ArrayParameterType::STRING],
        );
    }

    /**
     * @param array<int, list<string>> $partnersByTeam
     *
     * @return list<array{teamNumber: int, label: string, club: string, clubs: list<ClubLabel>}> by team label
     */
    private function describe(array $partnersByTeam): array
    {
        if ($partnersByTeam === []) {
            return [];
        }
        $teams = $this->connection->fetchAllAssociativeIndexed('SELECT Numero, Libelle, Code_club FROM kp_equipe WHERE Numero IN (?)', [array_keys($partnersByTeam)], [ArrayParameterType::INTEGER]);
        $codes = array_values(array_unique([...array_column($teams, 'Code_club'), ...array_merge(...array_values($partnersByTeam))]));
        $labels = $this->connection->fetchAllKeyValue('SELECT Code, Libelle FROM kp_club WHERE Code IN (?)', [$codes], [ArrayParameterType::STRING]);

        $ententes = [];
        foreach ($partnersByTeam as $teamNumber => $partners) {
            $club = (string) ($teams[$teamNumber]['Code_club'] ?? '');
            $clubs = array_values(array_unique(array_filter([$club, ...$partners], static fn (string $code): bool => $code !== '')));
            $ententes[] = [
                'teamNumber' => $teamNumber, 'label' => (string) ($teams[$teamNumber]['Libelle'] ?? '?'), 'club' => $club,
                'clubs' => array_map(static fn (string $code): array => ['code' => $code, 'label' => (string) ($labels[$code] ?? $code)], $clubs),
            ];
        }
        usort($ententes, static fn (array $a, array $b): int => $a['label'] <=> $b['label']);

        return $ententes;
    }
}
