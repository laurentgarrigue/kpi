<?php

namespace App\Controller;

use App\Gameday\GamedayOrder;
use App\Service\ScoringDisplaySettingsService;
use App\Trait\AdminLoggableTrait;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Administration of the video overlays: **display tokens** and **chaining settings**
 * (PAGE_INCRUSTATION.md §7/§11bis, plan lot 4).
 *
 * Without this, a token could only be created and revoked in raw SQL — and the plan
 * (§4.4) requires revocation "from app4". Revocation in particular must be one click:
 * a token lives in an OBS configuration that can end up anywhere.
 *
 * Behind the /admin firewall (JWT), restricted to ROLE_ADMIN like the rest of the event
 * tooling. Every mutation is journalized.
 */
#[Route('/admin/scoring/displays', name: 'admin_scoring_displays_')]
#[IsGranted('ROLE_ADMIN')]
#[OA\Tag(name: '6. Scoring (admin incrustations)')]
class AdminScoringDisplayController extends AbstractController
{
    use AdminLoggableTrait;

    /** Never 0, the scope of the direct overlays (ScoringDisplaySettingsService::DIRECT), reserved to profile 1. */
    private const EVENT_ID = '[1-9]\d*';

    /** DBAL connection — also required by AdminLoggableTrait. */
    private Connection $connection;

    public function __construct(
        EntityManagerInterface $entityManager,
        private readonly ScoringDisplaySettingsService $settings,
    ) {
        $this->connection = $entityManager->getConnection();
    }

    #[Route('/{event}', name: 'get', methods: ['GET'], requirements: ['event' => self::EVENT_ID])]
    #[OA\Get(
        path: '/admin/scoring/displays/{event}',
        summary: 'Display tokens and chaining settings of an event',
        tags: ['6. Scoring (admin incrustations)'],
        responses: [new OA\Response(response: 200, description: 'Tokens + settings (event and per-pitch)')]
    )]
    public function get(int $event): JsonResponse
    {
        $tokens = $this->connection->fetchAllAssociative(
            'SELECT id, token, pitch, label, expires_at, revoked_at, last_used_at, created_at
             FROM scoring_display_token
             WHERE id_event = ?
             ORDER BY revoked_at IS NOT NULL, created_at DESC',
            [$event]
        );

        return new JsonResponse([
            'event' => $event,
            'tokens' => $tokens,
            'pitches' => $this->connection->fetchFirstColumn(
                "SELECT DISTINCT m.Terrain FROM kp_match m
                 INNER JOIN kp_evenement_journee ej ON ej.Id_journee = m.Id_journee
                 WHERE ej.Id_evenement = ? AND m.Terrain <> ''
                 ORDER BY LENGTH(m.Terrain), m.Terrain",
                [$event]
            ),
        ] + $this->settings->form($event));
    }

    #[Route('/{event}/tokens', name: 'token_create', methods: ['POST'], requirements: ['event' => self::EVENT_ID])]
    #[OA\Post(
        path: '/admin/scoring/displays/{event}/tokens',
        summary: 'Mint a display token for an event (optionally restricted to one pitch)',
        tags: ['6. Scoring (admin incrustations)'],
        responses: [new OA\Response(response: 201, description: 'Token created')]
    )]
    public function createToken(int $event, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent());

        $pitch = isset($data->pitch) && $data->pitch !== '' ? (string) $data->pitch : null;
        $label = isset($data->label) ? substr((string) $data->label, 0, 100) : null;
        // Default lifetime: a week — long enough for an event, short enough that a
        // forgotten token does not stay valid forever.
        $days = isset($data->days) ? max(1, min(365, (int) $data->days)) : 7;

        $token = bin2hex(random_bytes(24));

        $this->connection->executeStatement(
            'INSERT INTO scoring_display_token (token, id_event, pitch, label, expires_at)
             VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? DAY))',
            [$token, $event, $pitch, $label, $days]
        );
        // Read before logging: the journal insert below moves lastInsertId() to kp_journal.
        $id = (int) $this->connection->lastInsertId();

        $this->logDisplayAction($event, 'Incrustation jeton créé', "pitch=" . ($pitch ?? '*') . " label={$label} jours={$days}");

        return new JsonResponse([
            'id' => $id,
            'token' => $token,
            'pitch' => $pitch,
            'label' => $label,
        ], Response::HTTP_CREATED);
    }

    #[Route('/tokens/{id}', name: 'token_revoke', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[OA\Delete(
        path: '/admin/scoring/displays/tokens/{id}',
        summary: 'Revoke a display token immediately',
        tags: ['6. Scoring (admin incrustations)'],
        responses: [new OA\Response(response: 200, description: 'Token revoked')]
    )]
    public function revokeToken(int $id): JsonResponse
    {
        $row = $this->connection->fetchAssociative(
            'SELECT id_event, pitch, label FROM scoring_display_token WHERE id = ?',
            [$id]
        );
        if ($row === false) {
            return new JsonResponse(['error' => 'Token not found'], Response::HTTP_NOT_FOUND);
        }

        // Revoked, never deleted: the row keeps the audit trail (who displayed what, until when).
        $this->connection->executeStatement(
            'UPDATE scoring_display_token SET revoked_at = NOW() WHERE id = ? AND revoked_at IS NULL',
            [$id]
        );

        $this->logDisplayAction(
            (int) $row['id_event'],
            'Incrustation jeton révoqué',
            'pitch=' . ($row['pitch'] ?? '*') . ' label=' . ($row['label'] ?? '')
        );

        return new JsonResponse(['success' => true]);
    }

    #[Route('/{event}/settings', name: 'settings_put', methods: ['PUT'], requirements: ['event' => self::EVENT_ID])]
    #[OA\Put(
        path: '/admin/scoring/displays/{event}/settings',
        summary: 'Set the chaining settings of an event (pitch = null) or of one pitch',
        tags: ['6. Scoring (admin incrustations)'],
        responses: [new OA\Response(response: 200, description: 'Settings saved'), new OA\Response(response: 400, description: 'Value out of its list')]
    )]
    public function putSettings(int $event, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $pitch = isset($data['pitch']) && $data['pitch'] !== '' ? (string) $data['pitch'] : null;

        try {
            $this->settings->save($event, $pitch, $data);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
        $this->logDisplayAction($event, 'Incrustation réglages', 'niveau=' . ($pitch === null ? 'événement' : "terrain $pitch"));

        return new JsonResponse(['success' => true]);
    }

    /**
     * Journal an overlay administration action. The event is not a match, so the trait's
     * match-oriented helper does not apply: log against the event's first gameday, which
     * is what ties it to a season/competition.
     */
    private function logDisplayAction(int $idEvent, string $action, string $details): void
    {
        try {
            $row = $this->connection->fetchAssociative(
                'SELECT j.Id, j.Code_saison, j.Code_competition
                 FROM kp_evenement_journee ej
                 INNER JOIN kp_journee j ON j.Id = ej.Id_journee
                 WHERE ej.Id_evenement = ?
                 ORDER BY ' . GamedayOrder::byDate() . ' LIMIT 1',
                [$idEvent]
            );
            if ($row === false) {
                return;
            }
            $this->logActionForMatch(
                $action,
                $row['Code_saison'],
                $row['Code_competition'],
                (int) $row['Id'],
                0,
                "event={$idEvent} {$details}"
            );
        } catch (\Throwable) {
            // Journalling must never break an administration action.
        }
    }
}
