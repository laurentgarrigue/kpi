<?php

namespace App\Controller;

use App\Pdf\Document\InstancesDocument;
use App\Pdf\InvalidPdfRequest;
use App\Pdf\PdfAccessChecker;
use App\Pdf\PdfAccessDenied;
use App\Pdf\PdfCatalog;
use App\Pdf\PdfRequest;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Proposed appeal jury of the instances sheet, edited in app4 before printing (PDF_GOTENBERG.md § 7.2, INST-03):
 * same parameters, role and perimeter as the `instances` document.
 */
#[OA\Tag(name: '8. PDF')]
final class InstancesAppealJuryController extends AbstractController
{
    public function __construct(
        private readonly InstancesDocument $instances,
        private readonly PdfAccessChecker $access,
    ) {
    }

    #[Route('/admin/pdf/instances/appeal-jury', name: 'pdf_admin_instances_appeal_jury', methods: ['GET'])]
    #[OA\Get(path: '/admin/pdf/instances/appeal-jury', summary: 'Proposed appeal jury of the instances sheet of a gameday', tags: ['8. PDF'])]
    public function proposedJury(Request $request): JsonResponse
    {
        try {
            $pdfRequest = PdfRequest::fromQuery($request->query->all());
            if (!$this->access->canGet(PdfCatalog::INSTANCES, $pdfRequest)) {
                return $this->error('Access denied.', Response::HTTP_FORBIDDEN);
            }
            $jury = $this->instances->proposedJury($pdfRequest);
        } catch (InvalidPdfRequest $e) {
            return $this->error($e->getMessage(), Response::HTTP_BAD_REQUEST);
        } catch (PdfAccessDenied) {
            return $this->error('Access denied.', Response::HTTP_FORBIDDEN);
        }

        return $jury === null ? $this->error('Gameday not found.', Response::HTTP_NOT_FOUND) : $this->json(['jury' => $jury]);
    }

    private function error(string $message, int $status): JsonResponse
    {
        return new JsonResponse(['message' => $message], $status);
    }
}
