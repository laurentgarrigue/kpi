<?php

namespace App\Cms;

use Doctrine\DBAL\Connection;

/** Catégories des actualités (FEATURE_CMS.md § 3.1), administrées par le profil 1 (PAGE_CMS.md ADM-CMS-33). */
final class CategoryRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /** @return list<array<string, mixed>> dans l'ordre d'affichage */
    public function all(): array
    {
        return $this->connection->fetchAllAssociative('SELECT * FROM kp_cms_category ORDER BY position, id');
    }

    /** @return list<array<string, mixed>> dans l'ordre d'affichage, avec le nombre d'articles (`articles`) */
    public function allWithUsage(): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT c.*, COUNT(ac.article_id) AS articles FROM kp_cms_category c
             LEFT JOIN kp_cms_article_category ac ON ac.category_id = c.id
             GROUP BY c.id ORDER BY c.position, c.id'
        );
    }

    public function idOfSlug(string $slug): ?int
    {
        $id = $this->connection->fetchOne('SELECT id FROM kp_cms_category WHERE slug = ?', [$slug]);

        return $id === false ? null : (int) $id;
    }

    /** @return list<int> */
    public function ids(): array
    {
        return array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM kp_cms_category'));
    }

    public function exists(int $id): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM kp_cms_category WHERE id = ?', [$id]) !== false;
    }

    public function articleCount(int $id): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM kp_cms_article_category WHERE category_id = ?', [$id]);
    }

    /** Ajoute la catégorie en dernière position ; l'identifiant n'est pas auto-incrémenté (table historique). */
    public function insert(string $slug, string $labelFr, string $labelEn): int
    {
        $this->connection->executeStatement(
            'INSERT INTO kp_cms_category (id, slug, label_fr, label_en, position)
             SELECT COALESCE(MAX(id), 0) + 1, ?, ?, ?, COALESCE(MAX(position), 0) + 1 FROM kp_cms_category',
            [$slug, $labelFr, $labelEn]
        );

        return (int) $this->idOfSlug($slug);
    }

    public function updateLabels(int $id, string $labelFr, string $labelEn): void
    {
        $this->connection->update('kp_cms_category', ['label_fr' => $labelFr, 'label_en' => $labelEn], ['id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->connection->delete('kp_cms_category', ['id' => $id]);
    }

    /** @param list<int> $ids toutes les catégories, dans le nouvel ordre */
    public function reorder(array $ids): void
    {
        $this->connection->transactional(function () use ($ids): void {
            foreach ($ids as $index => $id) {
                $this->connection->update('kp_cms_category', ['position' => $index + 1], ['id' => $id]);
            }
        });
    }
}
