<?php

namespace App\Controller;

use App\Entente\EntenteError;
use App\Entente\EntenteService;
use App\Trait\AdminLoggableTrait;
use Doctrine\DBAL\Connection;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Ententes between clubs of a season (DOC/specs/PAGE_ENTENTES.md), profiles 1 and 2. */
#[Route('/admin/ententes')]
#[IsGranted('ROLE_ADMIN')]
#[OA\Tag(name: 'Admin - Ententes entre clubs')]
final class AdminEntentesController extends AbstractController
{
    use AdminLoggableTrait;

    private const SEASON = '\d{4}';

    public function __construct(
        private readonly EntenteService $service,
        private readonly Connection $connection,
    ) {
    }

    #[Route('', name: 'admin_ententes_list', methods: ['GET'])]
    #[OA\Get(path: '/admin/ententes', summary: 'Ententes of a season (?season=), teams to check and ententes of the previous season to renew')]
    public function list(Request $request): JsonResponse
    {
        return $this->handle(function () use ($request): JsonResponse {
            $season = self::seasonOf($request->query->getString('season'));

            return $this->json([
                'season' => $season,
                'ententes' => $this->service->ententes($season),
                'toCheck' => $this->service->toCheck($season),
                'renewable' => $this->service->renewable($season),
            ]);
        });
    }

    #[Route('', name: 'admin_ententes_create', methods: ['POST'])]
    #[OA\Post(path: '/admin/ententes', summary: 'Declare a partner club of a team: season, teamNumber, club')]
    public function create(Request $request): JsonResponse
    {
        return $this->handle(function () use ($request): JsonResponse {
            $body = self::body($request);
            $season = self::seasonOf((string) ($body['season'] ?? ''));
            $teamNumber = (int) ($body['teamNumber'] ?? 0);
            $club = (string) ($body['club'] ?? '');
            $this->service->declare($season, $teamNumber, $club);
            $this->logActionForSeason('Ajout entente', $season, sprintf('Equipe %d - Club %s', $teamNumber, $club));

            return $this->json(['success' => true], Response::HTTP_CREATED);
        });
    }

    #[Route('/renew', name: 'admin_ententes_renew', methods: ['POST'])]
    #[OA\Post(path: '/admin/ententes/renew', summary: 'Declare again the ententes of the previous season for the chosen teams: season, teams')]
    public function renew(Request $request): JsonResponse
    {
        return $this->handle(function () use ($request): JsonResponse {
            $body = self::body($request);
            $season = self::seasonOf((string) ($body['season'] ?? ''));
            $teams = array_values(array_map('intval', (array) ($body['teams'] ?? [])));
            $added = $this->service->renew($season, $teams);
            $this->logActionForSeason('Reconduction ententes', $season, sprintf('Equipes %s', implode(', ', $teams)));

            return $this->json(['added' => $added]);
        });
    }

    #[Route('/{season}/{teamNumber}/{club}', name: 'admin_ententes_delete', methods: ['DELETE'], requirements: ['season' => self::SEASON, 'teamNumber' => '\d+'])]
    #[OA\Delete(path: '/admin/ententes/{season}/{teamNumber}/{club}', summary: 'Remove a partner club of a team')]
    public function delete(string $season, int $teamNumber, string $club): JsonResponse
    {
        return $this->handle(function () use ($season, $teamNumber, $club): JsonResponse {
            $this->service->remove($season, $teamNumber, $club);
            $this->logActionForSeason('Suppression entente', $season, sprintf('Equipe %d - Club %s', $teamNumber, $club));

            return $this->json(null, Response::HTTP_NO_CONTENT);
        });
    }

    /** @param callable(): JsonResponse $action */
    private function handle(callable $action): JsonResponse
    {
        try {
            return $action();
        } catch (EntenteError $error) {
            return $this->json(['message' => $error->getMessage()], $error->status);
        }
    }

    private static function seasonOf(string $season): string
    {
        return preg_match('/^' . self::SEASON . '$/', $season) === 1 ? $season : throw new EntenteError('Saison invalide.', Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /** @return array<string, mixed> */
    private static function body(Request $request): array
    {
        $body = json_decode($request->getContent(), true);

        return is_array($body) ? $body : [];
    }
}
