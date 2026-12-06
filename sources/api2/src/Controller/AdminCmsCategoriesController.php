<?php

namespace App\Controller;

use App\Cms\App3CachePurger;
use App\Cms\CategoryEditor;
use App\Cms\ValidationErrors;
use App\Http\UnicodeJsonResponse;
use Doctrine\DBAL\Connection;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Catégories des actualités : profil 1 seulement (PAGE_CMS.md § 2.1, ADM-CMS-33). La liste simple utilisée par
 * l'édition d'un article reste `GET /admin/cms/categories` (AdminCmsContentController).
 */
#[Route('/admin/cms/categories')]
#[IsGranted('ROLE_SUPER_ADMIN')]
#[OA\Tag(name: '40. App4 - Editorial')]
class AdminCmsCategoriesController extends AdminCmsBaseController
{
    /** Les libellés des catégories apparaissent sur les actualités, l'accueil et le menu. */
    private const PURGED_PATHS = ['/*'];

    public function __construct(
        Connection $connection,
        App3CachePurger $purger,
        private readonly CategoryEditor $categories,
    ) {
        parent::__construct($connection, $purger);
    }

    #[Route('/manage', name: 'admin_cms_categories_manage', methods: ['GET'])]
    public function list(): JsonResponse
    {
        return $this->ok($this->categories->list());
    }

    #[Route('', name: 'admin_cms_category_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        try {
            $id = $this->categories->create(self::body($request));
        } catch (ValidationErrors $errors) {
            return $this->validationFailed($errors);
        }
        $this->journal('Ajout catégorie', sprintf('Catégorie %d', $id));

        return $this->ok(['id' => $id], Response::HTTP_CREATED);
    }

    #[Route('/order', name: 'admin_cms_categories_order', methods: ['PUT'])]
    public function reorder(Request $request): JsonResponse
    {
        try {
            $this->categories->reorder(self::body($request)['ids'] ?? null);
        } catch (ValidationErrors $errors) {
            return $this->validationFailed($errors);
        }
        $this->journal('Ordre catégories', 'Catégories');
        $this->purge(self::PURGED_PATHS);

        return $this->ok($this->categories->list());
    }

    #[Route('/{id}', name: 'admin_cms_category_update', methods: ['PUT'], requirements: ['id' => '\d+'])]
    public function update(int $id, Request $request): JsonResponse
    {
        if (!$this->categories->exists($id)) {
            return $this->notFound();
        }
        try {
            $this->categories->update($id, self::body($request));
        } catch (ValidationErrors $errors) {
            return $this->validationFailed($errors);
        }
        $this->journal('Modification catégorie', sprintf('Catégorie %d', $id));
        $this->purge(self::PURGED_PATHS);

        return $this->ok(['updated' => true]);
    }

    #[Route('/{id}', name: 'admin_cms_category_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(int $id): JsonResponse
    {
        if (!$this->categories->exists($id)) {
            return $this->notFound();
        }
        try {
            $this->categories->delete($id);
        } catch (ValidationErrors $errors) {
            return new UnicodeJsonResponse(['error' => 'in_use', 'errors' => $errors->all()], Response::HTTP_CONFLICT);
        }
        $this->journal('Suppression catégorie', sprintf('Catégorie %d', $id));
        $this->purge(self::PURGED_PATHS);

        return $this->ok(['deleted' => true]);
    }
}
