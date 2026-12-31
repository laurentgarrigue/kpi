<?php

namespace App\Entente;

use Doctrine\DBAL\Connection;

/** Partner clubs of a team for a season (`kp_entente`, DOC/specs/PAGE_ENTENTES.md § 6). */
final class EntenteRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /** @return array<int, list<string>> team number → partner clubs */
    public function partnersByTeam(string $season): array
    {
        $partners = [];
        foreach ($this->connection->fetchAllAssociative('SELECT team_number, club_code FROM kp_entente WHERE season = ? ORDER BY team_number, club_code', [$season]) as $row) {
            $partners[(int) $row['team_number']][] = (string) $row['club_code'];
        }

        return $partners;
    }

    /** @return list<string> */
    public function partnersOf(string $season, int $teamNumber): array
    {
        return array_map('strval', $this->connection->fetchFirstColumn('SELECT club_code FROM kp_entente WHERE season = ? AND team_number = ? ORDER BY club_code', [$season, $teamNumber]));
    }

    public function add(string $season, int $teamNumber, string $clubCode): int
    {
        return (int) $this->connection->executeStatement('INSERT IGNORE INTO kp_entente (season, team_number, club_code) VALUES (?, ?, ?)', [$season, $teamNumber, $clubCode]);
    }

    public function delete(string $season, int $teamNumber, string $clubCode): int
    {
        return (int) $this->connection->delete('kp_entente', ['season' => $season, 'team_number' => $teamNumber, 'club_code' => $clubCode]);
    }

    /** Teams merged: the ententes of the source team become those of the target one. */
    public function moveToTeam(int $sourceNumber, int $targetNumber): void
    {
        $this->connection->executeStatement(
            'INSERT IGNORE INTO kp_entente (season, team_number, club_code) SELECT season, ?, club_code FROM kp_entente WHERE team_number = ?',
            [$targetNumber, $sourceNumber],
        );
        $this->deleteTeam($sourceNumber);
    }

    public function deleteTeam(int $teamNumber): void
    {
        $this->connection->delete('kp_entente', ['team_number' => $teamNumber]);
    }
}
