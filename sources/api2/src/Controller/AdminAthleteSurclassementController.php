<?php

namespace App\Controller;

use App\AgeCategory\AgeCategoryRule;
use App\Eligibility\SurclassementRules;
use App\Surclassement\SurclassementCategories;
use App\Trait\AdminLoggableTrait;
use Doctrine\DBAL\Connection;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Gestion des surclassements dans KPI (FEATURE_SURCLASSEMENTS_CNA.md § 3 et 4).
 *
 * Profils 1 et 2 (ROLE_ADMIN) : lignes saisies dans KPI (Source = KPI). Les lignes de l'import PCE sont en lecture seule,
 * sauf pour le profil 1 (ROLE_SUPER_ADMIN) qui doit confirmer le risque d'écrasement au prochain import. Le profil 3
 * et les suivants consultent seulement (fiche athlète).
 */
#[IsGranted('ROLE_ADMIN')]
#[OA\Tag(name: '28. App4 - Athletes')]
class AdminAthleteSurclassementController extends AbstractController
{
    use AdminLoggableTrait;

    public function __construct(
        private readonly Connection $connection,
        private readonly AgeCategoryRule $ageCategories,
        private readonly SurclassementCategories $categories,
    ) {
    }

    #[Route('/admin/athletes/{matric}/surclassement', name: 'admin_athletes_surclassement_create', methods: ['POST'], requirements: ['matric' => '\d+'])]
    #[OA\Post(path: '/admin/athletes/{matric}/surclassement', summary: 'Enregistrer un surclassement (demande à la CNA) saisi dans KPI', tags: ['28. App4 - Athletes'])]
    #[OA\Response(response: 201, description: 'Surclassement créé (Source = KPI)')]
    #[OA\Response(response: 400, description: 'Donnée invalide, ou surclassement déjà existant pour la saison')]
    #[OA\Response(response: 404, description: 'Athlète introuvable')]
    public function create(int $matric, Request $request): JsonResponse
    {
        $athlete = $this->connection->fetchAssociative('SELECT Matric, Naissance FROM kp_licence WHERE Matric = ?', [$matric]);
        if (!$athlete) {
            return $this->error('Athlète introuvable', 'NOT_FOUND', Response::HTTP_NOT_FOUND);
        }
        $data = $this->body($request);
        $invalid = $this->validate($data);
        if ($invalid !== null) {
            return $invalid;
        }
        $season = (string) $data['saison'];

        $existing = $this->find($matric, $season);
        if ($existing !== null) {
            return $this->error(
                sprintf('Un surclassement existe déjà pour cette saison (source %s).', $existing['Source']),
                'ALREADY_EXISTS',
                Response::HTTP_BAD_REQUEST,
            );
        }

        $categoryId = $this->categoryId($data);
        if ($categoryId === null ? $this->categories->list($season) !== [] : !$this->categories->isOffered($categoryId, $season)) {
            return $this->invalidCategory();
        }

        $status = (string) $data['statut'];
        $category = $this->ageCategories->categoryFor($athlete['Naissance'], $season)->code ?? '';
        $this->connection->insert('kp_surclassement', [
            'Matric' => $matric,
            'Saison' => $season,
            'Cat' => $category,
            'Date' => $this->dateOrToday($data['date'] ?? null),
            'Source' => SurclassementRules::SOURCE_KPI,
            'Statut' => $status,
            'Date_decision' => $this->decisionDate($status),
            'Date_modif' => date('Y-m-d H:i:s'),
            'Modifie_par' => $this->userCode(),
            'Categorie_id' => $categoryId,
        ]);
        $this->logActionForSeason('SURCLASSEMENT_CREATE', $season, sprintf('Surclassement %s : athlète %d (%s)', $season, $matric, $status));

        return $this->json(['surclassement' => $this->present($this->find($matric, $season) ?? [])], Response::HTTP_CREATED);
    }

    #[Route('/admin/athletes/{matric}/surclassement', name: 'admin_athletes_surclassement_update', methods: ['PUT'], requirements: ['matric' => '\d+'])]
    #[OA\Put(path: '/admin/athletes/{matric}/surclassement', summary: 'Modifier l\'état d\'un surclassement (profil 1 : aussi une ligne PCE, après confirmation)', tags: ['28. App4 - Athletes'])]
    #[OA\Response(response: 200, description: 'Surclassement modifié')]
    #[OA\Response(response: 403, description: 'Ligne PCE en lecture seule (profil 2)')]
    #[OA\Response(response: 409, description: 'Ligne PCE : confirmation du risque d\'écrasement requise (profil 1)')]
    public function update(int $matric, Request $request): JsonResponse
    {
        $data = $this->body($request);
        $invalid = $this->validate($data);
        if ($invalid !== null) {
            return $invalid;
        }
        $season = (string) $data['saison'];
        $existing = $this->find($matric, $season);
        if ($existing === null) {
            return $this->error('Surclassement introuvable', 'NOT_FOUND', Response::HTTP_NOT_FOUND);
        }
        $blocked = $this->guardPceRow($existing, (bool) ($data['confirmOverwriteRisk'] ?? false));
        if ($blocked !== null) {
            return $blocked;
        }

        $status = (string) $data['statut'];
        $changes = [
            'Statut' => $status,
            'Date_decision' => $this->decisionDate($status),
            'Date_modif' => date('Y-m-d H:i:s'),
            'Modifie_par' => $this->userCode(),
        ];
        $categoryId = $this->categoryId($data);
        if ($categoryId !== null && $categoryId !== (int) $existing['Categorie_id']) {
            if (!$this->categories->isOffered($categoryId, $season)) {
                return $this->invalidCategory();
            }
            $changes['Categorie_id'] = $categoryId;
        }
        if (!empty($data['date'])) {
            $changes['Date'] = $this->dateOrToday($data['date']);
        }
        $this->connection->update('kp_surclassement', $changes, ['Matric' => $matric, 'Saison' => $season]);
        $this->logActionForSeason('SURCLASSEMENT_UPDATE', $season, sprintf('Surclassement %s : athlète %d (%s)', $season, $matric, $status));

        return $this->json(['surclassement' => $this->present($this->find($matric, $season) ?? [])]);
    }

    #[Route('/admin/athletes/{matric}/surclassement', name: 'admin_athletes_surclassement_delete', methods: ['DELETE'], requirements: ['matric' => '\d+'])]
    #[OA\Delete(path: '/admin/athletes/{matric}/surclassement', summary: 'Supprimer un surclassement (?saison=, profil 1 : aussi une ligne PCE, après confirmation)', tags: ['28. App4 - Athletes'])]
    #[OA\Response(response: 200, description: 'Surclassement supprimé')]
    #[OA\Response(response: 403, description: 'Ligne PCE en lecture seule (profil 2)')]
    #[OA\Response(response: 409, description: 'Ligne PCE : confirmation du risque d\'écrasement requise (profil 1)')]
    public function delete(int $matric, Request $request): JsonResponse
    {
        $season = (string) $request->query->get('saison', '');
        if (!preg_match('/^\d{4}$/', $season)) {
            return $this->error('Saison invalide', 'INVALID_SEASON', Response::HTTP_BAD_REQUEST);
        }
        $existing = $this->find($matric, $season);
        if ($existing === null) {
            return $this->error('Surclassement introuvable', 'NOT_FOUND', Response::HTTP_NOT_FOUND);
        }
        $blocked = $this->guardPceRow($existing, $request->query->getBoolean('confirmOverwriteRisk'));
        if ($blocked !== null) {
            return $blocked;
        }

        $this->connection->delete('kp_surclassement', ['Matric' => $matric, 'Saison' => $season]);
        $this->logActionForSeason('SURCLASSEMENT_DELETE', $season, sprintf('Surclassement %s : athlète %d supprimé (source %s)', $season, $matric, $existing['Source']));

        return $this->json(['success' => true]);
    }

    /**
     * Ligne PCE : lecture seule pour le profil 2, modifiable par le profil 1 seulement s'il a confirmé qu'un prochain
     * import PCE peut écraser sa modification.
     *
     * @param array<string, mixed> $row
     */
    private function guardPceRow(array $row, bool $confirmed): ?JsonResponse
    {
        if ($row['Source'] !== SurclassementRules::SOURCE_PCE) {
            return null;
        }
        if (!$this->isGranted('ROLE_SUPER_ADMIN')) {
            return $this->error('Ce surclassement vient de PCE : lecture seule.', 'PCE_READ_ONLY', Response::HTTP_FORBIDDEN);
        }
        if (!$confirmed) {
            return $this->error(
                'Ce surclassement vient de PCE : le prochain import peut écraser votre modification.',
                'PCE_OVERWRITE_RISK',
                Response::HTTP_CONFLICT,
            );
        }

        return null;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function validate(array $data): ?JsonResponse
    {
        if (!preg_match('/^\d{4}$/', (string) ($data['saison'] ?? ''))) {
            return $this->error('Saison invalide', 'INVALID_SEASON', Response::HTTP_BAD_REQUEST);
        }
        if (!in_array($data['statut'] ?? null, SurclassementRules::STATUSES, true)) {
            return $this->error('Statut invalide (DEM, VAL ou REF)', 'INVALID_STATUS', Response::HTTP_BAD_REQUEST);
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function body(Request $request): array
    {
        return json_decode($request->getContent(), true) ?? [];
    }

    /** @return array<string, mixed>|null */
    private function find(int $matric, string $season): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT s.Matric, s.Saison, s.Cat, s.`Date`, s.Source, s.Statut, s.Date_decision, s.Date_modif, s.Modifie_par,
                    s.Categorie_id, k.Libelle AS Categorie
             FROM kp_surclassement s
             LEFT JOIN kp_surclassement_categorie k ON k.Id = s.Categorie_id
             WHERE s.Matric = ? AND s.Saison = ?',
            [$matric, $season]
        );

        return $row ?: null;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function present(array $row): array
    {
        return [
            'saison' => $row['Saison'] ?? null,
            'cat' => $row['Cat'] ?? null,
            'categorieId' => isset($row['Categorie_id']) ? (int) $row['Categorie_id'] : null,
            'categorie' => $row['Categorie'] ?? null,
            'date' => $row['Date'] ?? null,
            'source' => $row['Source'] ?? null,
            'statut' => $row['Statut'] ?? null,
            'dateDecision' => $row['Date_decision'] ?? null,
            'modifiePar' => $row['Modifie_par'] ?? null,
        ];
    }

    /** @param array<string, mixed> $data */
    private function categoryId(array $data): ?int
    {
        $id = (int) ($data['categorieId'] ?? 0);

        return $id > 0 ? $id : null;
    }

    private function invalidCategory(): JsonResponse
    {
        return $this->error('Catégorie de surclassement manquante ou non proposée pour cette saison.', 'INVALID_CATEGORY', Response::HTTP_BAD_REQUEST);
    }

    private function decisionDate(string $status): ?string
    {
        return $status === SurclassementRules::STATUS_REQUESTED ? null : date('Y-m-d');
    }

    private function dateOrToday(mixed $date): string
    {
        $date = is_string($date) ? $date : '';

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : date('Y-m-d');
    }

    private function userCode(): string
    {
        return mb_substr($this->getUser()?->getUserIdentifier() ?? 'system', 0, 20);
    }

    private function error(string $message, string $code, int $status): JsonResponse
    {
        return $this->json(['error' => true, 'message' => $message, 'code' => $code], $status);
    }
}
