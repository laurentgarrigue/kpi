<?php

namespace App\Cms;

use App\PublicResults\CompetitionRules;
use Doctrine\DBAL\Connection;

/**
 * Recherche de la cible d'un lien d'article (PAGE_CMS.md § 2.2) par son nom ou son code. Rend la « ref » telle que
 * {@see ArticleLinks} la lit : compétition « {saison}/{code} », événement (id), club (code).
 */
final class ArticleLinkSearch
{
    public const MIN_LENGTH = 2;
    private const LIMIT = 15;

    public function __construct(private readonly Connection $connection)
    {
    }

    /** @return list<array{ref: string, label: string, detail: string}> */
    public function search(string $kind, string $term): array
    {
        $term = trim($term);
        if (mb_strlen($term) < self::MIN_LENGTH) {
            return [];
        }
        $like = '%' . addcslashes($term, '%_\\') . '%';

        return match ($kind) {
            'competition' => $this->competitions($term, $like),
            'event' => $this->events($term, $like),
            'club' => $this->clubs($like),
            default => [],
        };
    }

    /** @return list<array{ref: string, label: string, detail: string}> */
    private function competitions(string $term, string $like): array
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT c.Code, c.Code_saison, c.Libelle, c.Soustitre, c.Titre_actif FROM kp_competition c
            WHERE c.Code LIKE ? OR c.Libelle LIKE ? OR c.Soustitre LIKE ? OR CONCAT(c.Code_saison, '/', c.Code) LIKE ?
            ORDER BY c.Code_saison DESC, c.Libelle LIMIT " . self::LIMIT,
            [$like, $like, $like, $like],
        );

        return array_map(static fn (array $row): array => [
            'ref' => $row['Code_saison'] . '/' . $row['Code'],
            'label' => CompetitionRules::displayTitle((string) $row['Titre_actif'], $row['Libelle'], $row['Soustitre']),
            'detail' => $row['Code_saison'] . '/' . $row['Code'],
        ], $rows);
    }

    /** @return list<array{ref: string, label: string, detail: string}> */
    private function events(string $term, string $like): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT Id, Libelle, Lieu, Date_debut FROM kp_evenement WHERE Id = ? OR Libelle LIKE ? OR Lieu LIKE ?
            ORDER BY Date_debut DESC, Id DESC LIMIT ' . self::LIMIT,
            [ctype_digit($term) ? (int) $term : 0, $like, $like],
        );

        return array_map(static fn (array $row): array => [
            'ref' => (string) $row['Id'],
            'label' => (string) $row['Libelle'],
            'detail' => trim(sprintf('N° %d · %s %s', $row['Id'], $row['Lieu'], substr((string) $row['Date_debut'], 0, 4))),
        ], $rows);
    }

    /** @return list<array{ref: string, label: string, detail: string}> */
    private function clubs(string $like): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT Code, Libelle FROM kp_club WHERE Libelle LIKE ? OR Code LIKE ? ORDER BY Libelle LIMIT ' . self::LIMIT,
            [$like, $like],
        );

        return array_map(static fn (array $row): array => ['ref' => (string) $row['Code'], 'label' => (string) $row['Libelle'], 'detail' => (string) $row['Code']], $rows);
    }
}
