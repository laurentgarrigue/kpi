<?php

namespace App\Controller;

use App\Scoring\DirectChannel;
use App\Scoring\DirectFollowOutcome;
use App\Service\ScoringDirectDisplayService;
use App\Service\ScoringDisplaySettingsService;
use App\Trait\AdminLoggableTrait;
use Doctrine\DBAL\Connection;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Direct overlay, console side (FEATURE_DIRECT_OVERLAY.md): send the loaded match to a channel, or stop it.
 *
 * Profile 1 only, which has every gameday: no mandate check here. Opening it to other profiles (lot 2) must add the
 * one of ScoringController::assertMatchAuthorized.
 */
#[Route('/admin/scoring/direct', name: 'admin_scoring_direct_')]
#[IsGranted('ROLE_SUPER_ADMIN')]
#[OA\Tag(name: '6. Scoring (admin incrustations)')]
class AdminScoringDirectController extends AbstractController
{
    use AdminLoggableTrait;

    public function __construct(
        private readonly ScoringDirectDisplayService $direct,
        private readonly ScoringDisplaySettingsService $settings,
        /** Required by AdminLoggableTrait. */
        private readonly Connection $connection,
    ) {
    }

    #[Route('', name: 'list', methods: ['GET'])]
    #[OA\Get(
        path: '/admin/scoring/direct',
        summary: 'Channels on air, and settings of the direct overlays',
        tags: ['6. Scoring (admin incrustations)'],
        responses: [new OA\Response(response: 200, description: 'Active and known channels, settings (pitch = channel, null = all), defaults and choices')]
    )]
    public function list(): JsonResponse
    {
        return new JsonResponse([
            'active' => $this->direct->active(),
            'channels' => $this->direct->knownChannels(),
        ] + $this->settings->form(ScoringDisplaySettingsService::DIRECT));
    }

    #[Route('', name: 'settings', methods: ['PUT'])]
    #[OA\Put(
        path: '/admin/scoring/direct',
        summary: 'Set the options of a channel already used, or of every channel (pitch = null)',
        tags: ['6. Scoring (admin incrustations)'],
        responses: [
            new OA\Response(response: 200, description: 'Settings saved, applied at once to what is on air'),
            new OA\Response(response: 400, description: 'Unknown channel, or value out of its list'),
        ]
    )]
    public function putSettings(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $channel = ($data['pitch'] ?? '') === '' ? null : (string) $data['pitch'];
        if ($channel !== null && !in_array($channel, $this->direct->knownChannels(), true)) {
            return $this->invalidChannel();
        }

        try {
            $this->direct->saveSettings($channel, $data);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
        $this->logActionForSeason('Incrustation directe réglages', details: 'canal=' . ($channel ?? '*'));

        return new JsonResponse(['success' => true]);
    }

    #[Route('/match/{matchId}', name: 'match', methods: ['GET'], requirements: ['matchId' => '\d+'])]
    #[OA\Get(
        path: '/admin/scoring/direct/match/{matchId}',
        summary: 'Channel proposed for a match, and what it is showing',
        tags: ['6. Scoring (admin incrustations)'],
        responses: [new OA\Response(response: 200, description: 'Channel + match on air (null when none)')]
    )]
    public function forMatch(int $matchId): JsonResponse
    {
        $channel = $this->direct->channelFor($matchId);

        return $channel === null ? $this->matchNotFound() : $this->occupancy($channel);
    }

    #[Route('/{channel}', name: 'get', methods: ['GET'])]
    #[OA\Get(
        path: '/admin/scoring/direct/{channel}',
        summary: 'What a direct channel is showing',
        tags: ['6. Scoring (admin incrustations)'],
        responses: [new OA\Response(response: 200, description: 'Channel + match on air (null when none)')]
    )]
    public function get(string $channel): JsonResponse
    {
        $channel = DirectChannel::normalise($channel);

        return $channel === null ? $this->invalidChannel() : $this->occupancy($channel);
    }

    #[Route('/{channel}', name: 'send', methods: ['PUT'])]
    #[OA\Put(
        path: '/admin/scoring/direct/{channel}',
        summary: 'Send a match to a direct channel (activates it)',
        tags: ['6. Scoring (admin incrustations)'],
        responses: [
            new OA\Response(response: 200, description: 'Match on air'),
            new OA\Response(response: 409, description: 'Another match, not ended, is on air: resend with force = true'),
        ]
    )]
    public function send(string $channel, Request $request): JsonResponse
    {
        $channel = DirectChannel::normalise($channel);
        if ($channel === null) {
            return $this->invalidChannel();
        }

        $data = json_decode($request->getContent(), true);
        $matchId = (int) ($data['matchId'] ?? 0);
        if ($this->direct->channelFor($matchId) === null) {
            return $this->matchNotFound();
        }
        if (($data['force'] ?? false) !== true && $this->direct->wouldReplaceARunningMatch($channel, $matchId)) {
            return $this->occupancy($channel, Response::HTTP_CONFLICT);
        }

        $this->direct->send($channel, $matchId, (string) $this->getUser()?->getUserIdentifier());
        $this->logActionForSeason('Incrustation directe envoi', details: "canal={$channel} match={$matchId}");

        return $this->occupancy($channel);
    }

    #[Route('/{channel}/follow', name: 'follow', methods: ['POST'])]
    #[OA\Post(
        path: '/admin/scoring/direct/{channel}/follow',
        summary: 'Chain the next match of the console that is on air on this channel',
        tags: ['6. Scoring (admin incrustations)'],
        responses: [new OA\Response(response: 200, description: 'outcome: sent, stopped, ended, confirm_running or confirm_pitch')]
    )]
    public function follow(string $channel, Request $request): JsonResponse
    {
        $channel = DirectChannel::normalise($channel);
        if ($channel === null) {
            return $this->invalidChannel();
        }

        $data = json_decode($request->getContent(), true);
        $from = (int) ($data['from'] ?? 0);
        $matchId = (int) ($data['matchId'] ?? 0);
        if ($this->direct->channelFor($matchId) === null) {
            return $this->matchNotFound();
        }

        $user = (string) $this->getUser()?->getUserIdentifier();
        $outcome = $this->direct->follow($channel, $from, $matchId, $user, ($data['force'] ?? false) === true);
        if ($outcome === DirectFollowOutcome::Sent) {
            $this->logActionForSeason('Incrustation directe enchaînement', details: "canal={$channel} match={$matchId} après={$from}");
        }

        return new JsonResponse(['channel' => $channel, 'onAir' => $this->direct->onAir($channel), 'outcome' => $outcome->value]);
    }

    #[Route('/{channel}', name: 'stop', methods: ['DELETE'])]
    #[OA\Delete(
        path: '/admin/scoring/direct/{channel}',
        summary: 'Take a match off a direct channel (the link stays valid)',
        tags: ['6. Scoring (admin incrustations)'],
        responses: [new OA\Response(response: 200, description: 'What the channel shows now (null, or another match sent meanwhile)')]
    )]
    public function stop(string $channel, #[MapQueryParameter] int $matchId): JsonResponse
    {
        $channel = DirectChannel::normalise($channel);
        if ($channel === null) {
            return $this->invalidChannel();
        }

        $this->direct->stop($channel, $matchId);
        $this->logActionForSeason('Incrustation directe arrêt', details: "canal={$channel} match={$matchId}");

        return $this->occupancy($channel);
    }

    private function occupancy(string $channel, int $status = Response::HTTP_OK): JsonResponse
    {
        return new JsonResponse(['channel' => $channel, 'onAir' => $this->direct->onAir($channel)], $status);
    }

    private function invalidChannel(): JsonResponse
    {
        return new JsonResponse(['error' => 'Invalid channel'], Response::HTTP_BAD_REQUEST);
    }

    private function matchNotFound(): JsonResponse
    {
        return new JsonResponse(['error' => 'Match not found'], Response::HTTP_NOT_FOUND);
    }
}
