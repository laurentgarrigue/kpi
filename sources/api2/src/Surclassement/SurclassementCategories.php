<?php

namespace App\Surclassement;

use Doctrine\DBAL\Connection;

/**
 * Catégories de surclassement administrées (PAGE_SURCLASSEMENTS.md § 6). Une saison propose les catégories actives dont
 * la première saison est antérieure ou égale.
 */
final class SurclassementCategories
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return list<array{id: int, libelle: string, saisonDebut: string, active: bool}> offered in this season, or all
     */
    public function list(?string $season = null): array
    {
        $sql = 'SELECT Id, Libelle, Saison_debut, Active FROM kp_surclassement_categorie';
        if ($season !== null) {
            $sql .= ' WHERE Active = 1 AND Saison_debut <= ?';
        }
        $rows = $this->connection->fetchAllAssociative($sql . ' ORDER BY Saison_debut, Id', $season === null ? [] : [$season]);

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['Id'],
            'libelle' => (string) $row['Libelle'],
            'saisonDebut' => (string) $row['Saison_debut'],
            'active' => (bool) $row['Active'],
        ], $rows);
    }

    public function isOffered(int $id, string $season): bool
    {
        return in_array($id, array_column($this->list($season), 'id'), true);
    }
}
