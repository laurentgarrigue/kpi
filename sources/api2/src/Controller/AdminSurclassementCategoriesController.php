<?php

namespace App\Controller;

use App\Surclassement\SurclassementCategories;
use App\Trait\AdminLoggableTrait;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Liste des catégories de surclassement (PAGE_SURCLASSEMENTS.md § 6) : lecture profils 1 à 8, administration profil 1.
 */
#[Route('/admin/surclassements/categories')]
#[IsGranted('ROLE_VIEWER')]
#[OA\Tag(name: '28. App4 - Athletes')]
class AdminSurclassementCategoriesController extends AbstractController
{
    use AdminLoggableTrait;

    private const MAX_LABEL_LENGTH = 30;

    public function __construct(
        private readonly Connection $connection,
        private readonly SurclassementCategories $categories,
    ) {
    }

    #[Route('', name: 'admin_surclassement_categories_list', methods: ['GET'])]
    #[OA\Get(path: '/admin/surclassements/categories', summary: 'Catégories de surclassement (?saison= : celles proposées)', tags: ['28. App4 - Athletes'])]
    public function list(Request $request): JsonResponse
    {
        $season = (string) $request->query->get('saison', '');

        return $this->json(['categories' => $this->categories->list(preg_match('/^\d{4}$/', $season) ? $season : null)]);
    }

    #[Route('', name: 'admin_surclassement_categories_create', methods: ['POST'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    #[OA\Post(path: '/admin/surclassements/categories', summary: 'Ajouter une catégorie de surclassement', tags: ['28. App4 - Athletes'])]
    public function create(Request $request): JsonResponse
    {
        $values = $this->values($request);
        if ($values === null) {
            return $this->invalid();
        }
        try {
            $this->connection->insert('kp_surclassement_categorie', $values);
        } catch (UniqueConstraintViolationException) {
            return $this->duplicate();
        }
        $id = (int) $this->connection->lastInsertId();
        $this->log('SURCLASSEMENT_CATEGORY_CREATE', $values);

        return $this->json(['id' => $id], Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: 'admin_surclassement_categories_update', methods: ['PUT'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    #[OA\Put(path: '/admin/surclassements/categories/{id}', summary: 'Renommer, activer ou désactiver une catégorie', tags: ['28. App4 - Athletes'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $values = $this->values($request);
        if ($values === null) {
            return $this->invalid();
        }
        if (!$this->exists($id)) {
            return $this->notFound();
        }
        try {
            $this->connection->update('kp_surclassement_categorie', $values, ['Id' => $id]);
        } catch (UniqueConstraintViolationException) {
            return $this->duplicate();
        }
        $this->log('SURCLASSEMENT_CATEGORY_UPDATE', $values);

        return $this->json(['id' => $id]);
    }

    #[Route('/{id}', name: 'admin_surclassement_categories_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    #[OA\Delete(path: '/admin/surclassements/categories/{id}', summary: 'Supprimer une catégorie jamais utilisée', tags: ['28. App4 - Athletes'])]
    public function delete(int $id): JsonResponse
    {
        if (!$this->exists($id)) {
            return $this->notFound();
        }
        if ($this->connection->fetchOne('SELECT 1 FROM kp_surclassement WHERE Categorie_id = ? LIMIT 1', [$id])) {
            return $this->error('Catégorie utilisée : désactivez-la.', 'CATEGORY_IN_USE', Response::HTTP_CONFLICT);
        }
        $this->connection->delete('kp_surclassement_categorie', ['Id' => $id]);
        $this->log('SURCLASSEMENT_CATEGORY_DELETE', ['Libelle' => (string) $id]);

        return $this->json(['success' => true]);
    }

    /** @return array{Libelle: string, Saison_debut: string, Active: int}|null null when the body is invalid */
    private function values(Request $request): ?array
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $label = trim((string) ($data['libelle'] ?? ''));
        $season = (string) ($data['saisonDebut'] ?? '');
        if ($label === '' || mb_strlen($label) > self::MAX_LABEL_LENGTH || !preg_match('/^\d{4}$/', $season)) {
            return null;
        }

        return ['Libelle' => $label, 'Saison_debut' => $season, 'Active' => (int) (bool) ($data['active'] ?? true)];
    }

    private function exists(int $id): bool
    {
        return (bool) $this->connection->fetchOne('SELECT 1 FROM kp_surclassement_categorie WHERE Id = ?', [$id]);
    }

    /** @param array<string, mixed> $values */
    private function log(string $action, array $values): void
    {
        $this->logActionForSeason($action, (string) ($values['Saison_debut'] ?? ''), sprintf('Catégorie de surclassement : %s', $values['Libelle']));
    }

    private function invalid(): JsonResponse
    {
        return $this->error('Libellé (30 caractères au plus) et première saison obligatoires.', 'INVALID_CATEGORY', Response::HTTP_BAD_REQUEST);
    }

    private function duplicate(): JsonResponse
    {
        return $this->error('Une catégorie porte déjà ce libellé.', 'ALREADY_EXISTS', Response::HTTP_BAD_REQUEST);
    }

    private function notFound(): JsonResponse
    {
        return $this->error('Catégorie introuvable', 'NOT_FOUND', Response::HTTP_NOT_FOUND);
    }

    private function error(string $message, string $code, int $status): JsonResponse
    {
        return $this->json(['error' => true, 'message' => $message, 'code' => $code], $status);
    }
}
