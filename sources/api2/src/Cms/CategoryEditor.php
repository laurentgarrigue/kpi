<?php

namespace App\Cms;

/**
 * Administration des catégories des actualités par le profil 1 (PAGE_CMS.md § 2.1, ADM-CMS-33) : ajout, libellés,
 * ordre, suppression d'une catégorie qu'aucun article n'utilise. Le slug, présent dans les adresses du site
 * (`/news?category=…`), ne change plus après la création.
 */
final class CategoryEditor
{
    public const SLUG_MAX_LENGTH = 80;
    public const LABEL_MAX_LENGTH = 150;

    public function __construct(private readonly CategoryRepository $categories)
    {
    }

    /** @return list<array{id: int, slug: string, label_fr: string, label_en: string, articles: int}> */
    public function list(): array
    {
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'slug' => (string) $row['slug'],
            'label_fr' => (string) $row['label_fr'],
            'label_en' => (string) $row['label_en'],
            'articles' => (int) $row['articles'],
        ], $this->categories->allWithUsage());
    }

    /**
     * @param array<string, mixed> $input `slug` (facultatif : tiré du libellé FR), `label_fr`, `label_en`
     *
     * @throws ValidationErrors
     */
    public function create(array $input): int
    {
        $errors = new ValidationErrors();
        [$labelFr, $labelEn] = $this->labels($input, $errors);
        $slug = trim((string) ($input['slug'] ?? '')) ?: substr(CmsRules::slugify($labelFr), 0, self::SLUG_MAX_LENGTH);
        if ($slug !== '' || !$errors->has('label_fr')) {
            $this->checkSlug($slug, $errors);
        }
        $errors->throwIfAny();

        return $this->categories->insert($slug, $labelFr, $labelEn);
    }

    /**
     * @param array<string, mixed> $input `label_fr`, `label_en`
     *
     * @throws ValidationErrors
     */
    public function update(int $id, array $input): void
    {
        $errors = new ValidationErrors();
        [$labelFr, $labelEn] = $this->labels($input, $errors);
        $errors->throwIfAny();
        $this->categories->updateLabels($id, $labelFr, $labelEn);
    }

    /** @throws ValidationErrors `category: in_use` si un article l'utilise */
    public function delete(int $id): void
    {
        if ($this->categories->articleCount($id) > 0) {
            throw (new ValidationErrors())->add('category', 'in_use');
        }
        $this->categories->delete($id);
    }

    /**
     * @param mixed $ids toutes les catégories, chacune une fois, dans le nouvel ordre
     *
     * @throws ValidationErrors `ids: invalid`
     */
    public function reorder(mixed $ids): void
    {
        $ids = is_array($ids) ? array_values(array_filter($ids, 'is_int')) : [];
        $known = $this->categories->ids();
        $sorted = $ids;
        sort($sorted);
        sort($known);
        if ($sorted !== $known) {
            throw (new ValidationErrors())->add('ids', 'invalid');
        }
        $this->categories->reorder($ids);
    }

    public function exists(int $id): bool
    {
        return $this->categories->exists($id);
    }

    private function checkSlug(string $slug, ValidationErrors $errors): void
    {
        if (strlen($slug) > self::SLUG_MAX_LENGTH || !CmsRules::isValidSlug($slug)) {
            $errors->add('slug', 'invalid');
        } elseif ($this->categories->idOfSlug($slug) !== null) {
            $errors->add('slug', 'taken');
        }
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{0: string, 1: string}
     */
    private function labels(array $input, ValidationErrors $errors): array
    {
        $labelFr = $errors->maxLength('label_fr', (string) ($input['label_fr'] ?? ''), self::LABEL_MAX_LENGTH);
        if ($labelFr === '') {
            $errors->add('label_fr', 'required');
        }
        $labelEn = $errors->maxLength('label_en', (string) ($input['label_en'] ?? ''), self::LABEL_MAX_LENGTH);

        return [$labelFr, $labelEn];
    }
}
