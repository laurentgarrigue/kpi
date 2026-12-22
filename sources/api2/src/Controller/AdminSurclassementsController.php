<?php

namespace App\Controller;

use App\AgeCategory\AgeCategoryRule;
use App\Pdf\PdfCatalog;
use App\Pdf\PdfCompetitions;
use App\Pdf\PdfContent;
use App\Pdf\PdfLabels;
use App\Pdf\PdfRenderer;
use App\Pdf\PdfRenderingFailed;
use App\Pdf\PdfRequest;
use App\Pdf\PdfTheme;
use App\Surclassement\SurclassementList;
use Doctrine\DBAL\Connection;
use OpenApi\Attributes as OA;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Liste et exports des surclassements d'une saison (PAGE_SURCLASSEMENTS.md). Consultation : profils 1 à 8
 * (ROLE_VIEWER, comme la consultation des athlètes). L'écriture reste à AdminAthleteSurclassementController.
 */
#[Route('/admin/surclassements')]
#[IsGranted('ROLE_VIEWER')]
#[OA\Tag(name: '28. App4 - Athletes')]
class AdminSurclassementsController extends AbstractController
{
    /** Exported columns, with their French and English headings. */
    private const COLUMNS = [
        'licence' => ['Licence', 'Licence'],
        'nom' => ['Nom', 'Last name'],
        'prenom' => ['Prénom', 'First name'],
        'sexe' => ['Sexe', 'Gender'],
        'codeClub' => ['Code club', 'Club code'],
        'club' => ['Club', 'Club'],
        'categorieSaison' => ['Catégorie', 'Category'],
        'categorieSurclassement' => ['Surclassement', 'Waiver'],
        'date' => ['Date', 'Date'],
        'dateDecision' => ['Décision', 'Decision'],
        'source' => ['Source', 'Source'],
        'statut' => ['État', 'Status'],
    ];
    private const STATUS_LABELS = [
        'DEM' => ['Demandé', 'Requested'],
        'VAL' => ['Validé', 'Approved'],
        'REF' => ['Refusé', 'Refused'],
    ];
    private const TITLE = ['Surclassements', 'Age-group waivers'];

    public function __construct(
        private readonly Connection $connection,
        private readonly AgeCategoryRule $ageCategories,
        private readonly PdfRenderer $pdfRenderer,
        private readonly PdfLabels $pdfLabels,
        private readonly PdfCompetitions $pdfCompetitions,
    ) {
    }

    #[Route('', name: 'admin_surclassements_list', methods: ['GET'])]
    #[OA\Get(path: '/admin/surclassements', summary: 'Surclassements d\'une saison (?saison=, statut, source, q), avec les compteurs par état', tags: ['28. App4 - Athletes'])]
    #[OA\Response(response: 200, description: 'Liste et compteurs')]
    #[OA\Response(response: 400, description: 'Saison invalide')]
    public function list(Request $request): JsonResponse
    {
        $season = $this->season($request);

        return $season === null ? $this->invalidSeason() : $this->json($this->build($season, $request));
    }

    #[Route('/export/xlsx', name: 'admin_surclassements_export_xlsx', methods: ['GET'])]
    public function exportXlsx(Request $request): Response
    {
        $season = $this->season($request);
        if ($season === null) {
            return $this->invalidSeason();
        }
        $language = $this->language($request);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(self::TITLE[$language === 'en' ? 1 : 0]);
        $sheet->fromArray([$this->headings($language), ...array_map(array_values(...), $this->exportRows($season, $request, $language))], null, 'A1', true);
        $last = Coordinate::stringFromColumnIndex(count(self::COLUMNS));
        $sheet->getStyle("A1:{$last}1")->getFont()->setBold(true);
        foreach (range(1, count(self::COLUMNS)) as $column) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($column))->setAutoSize(true);
        }

        return new StreamedResponse(
            static function () use ($spreadsheet): void {
                (new Xlsx($spreadsheet))->save('php://output');
            },
            Response::HTTP_OK,
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => sprintf('attachment; filename="surclassements_%s.xlsx"', $season),
                'Cache-Control' => 'private, no-store',
            ],
        );
    }

    #[Route('/export/pdf', name: 'admin_surclassements_export_pdf', methods: ['GET'])]
    public function exportPdf(Request $request): Response
    {
        $season = $this->season($request);
        if ($season === null) {
            return $this->invalidSeason();
        }
        $language = $this->language($request);
        $timezone = (string) $request->query->get('timezone', PdfRequest::DEFAULT_TIMEZONE);
        $pdfRequest = PdfRequest::fromQuery([
            'season' => $season,
            'lang' => $language,
            'tz' => in_array($timezone, \DateTimeZone::listIdentifiers(), true) ? $timezone : PdfRequest::DEFAULT_TIMEZONE,
        ]);

        $rows = $this->exportRows($season, $request, $language);
        $headings = $this->headings($language);
        $title = self::TITLE[$language === 'en' ? 1 : 0] . ' ' . $season;
        $header = $this->pdfCompetitions->withVisualsOf(['code' => '', 'title' => $title, 'subtitle' => null], $season, null, false);
        $content = new PdfContent(
            template: 'sections.html.twig',
            title: $title,
            filename: sprintf('%s_surclassements_%s.pdf', PdfCatalog::STATS, $season),
            variables: [
                'competition' => $header['competition'],
                'columns' => array_map(
                    static fn (string $key, string $label): array => ['key' => $key, 'label' => $label, 'class' => ''],
                    array_keys(self::COLUMNS),
                    $headings,
                ),
                'sections' => [['rows' => $rows, 'subtitle' => sprintf('%d %s', count($rows), $this->pdfLabels->forLanguage($language)['stats.results'])]],
                'dense' => true,
                'internal' => true,
            ],
            landscape: true,
            images: $header['images'],
        );
        try {
            $pdf = $this->pdfRenderer->render($content, PdfTheme::Admin, $pdfRequest);
        } catch (PdfRenderingFailed $e) {
            return $this->json(['message' => $e->getMessage()], $e->getCode(), $e->getCode() === Response::HTTP_SERVICE_UNAVAILABLE
                ? ['Retry-After' => (string) PdfRenderingFailed::RETRY_AFTER_SECONDS]
                : []);
        }

        return new Response($pdf, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('attachment; filename="%s"', $content->filename),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @return array{surclassements: list<array<string, mixed>>, counts: array<string, int>} */
    private function build(string $season, Request $request): array
    {
        return SurclassementList::build(
            $this->rows($season),
            (string) $request->query->get('statut', ''),
            (string) $request->query->get('source', ''),
            (string) $request->query->get('q', ''),
        );
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $season): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT s.Matric, s.Cat, s.`Date`, s.Source, s.Statut, s.Date_decision, lc.Nom, lc.Prenom, lc.Sexe, lc.Naissance,
                    lc.Numero_club, c.Libelle AS club,
                    s.Categorie_id, k.Libelle AS Categorie
             FROM kp_surclassement s
             LEFT JOIN kp_surclassement_categorie k ON k.Id = s.Categorie_id
             INNER JOIN kp_licence lc ON lc.Matric = s.Matric
             LEFT JOIN kp_club c ON c.Code = lc.Numero_club
             WHERE s.Saison = ?',
            [$season]
        );

        return array_map(fn (array $row): array => [
            'licence' => (int) $row['Matric'],
            'nom' => mb_strtoupper((string) $row['Nom']),
            'prenom' => mb_convert_case(mb_strtolower((string) $row['Prenom']), MB_CASE_TITLE),
            'sexe' => $row['Sexe'],
            'codeClub' => $row['Numero_club'],
            'club' => $row['club'],
            'categorieSaison' => $this->ageCategories->categoryFor($row['Naissance'], $season)?->code,
            'categorieId' => $row['Categorie_id'] === null ? null : (int) $row['Categorie_id'],
            'categorieSurclassement' => $row['Categorie'],
            'date' => $row['Date'],
            'dateDecision' => $row['Date_decision'],
            'source' => $row['Source'],
            'statut' => $row['Statut'],
        ], $rows);
    }

    /**
     * The filtered rows, in the exported column order, with the state spelled out.
     *
     * @return list<array<string, string>>
     */
    private function exportRows(string $season, Request $request, string $language): array
    {
        $index = $language === 'en' ? 1 : 0;

        return array_map(static function (array $row) use ($index): array {
            $row['statut'] = self::STATUS_LABELS[$row['statut']][$index] ?? $row['statut'];

            return array_map(
                static fn (string $column): string => (string) ($row[$column] ?? ''),
                array_combine(array_keys(self::COLUMNS), array_keys(self::COLUMNS)),
            );
        }, $this->build($season, $request)['surclassements']);
    }

    /** @return list<string> */
    private function headings(string $language): array
    {
        return array_column(array_values(self::COLUMNS), $language === 'en' ? 1 : 0);
    }

    private function language(Request $request): string
    {
        return $request->query->get('locale') === 'en' ? 'en' : 'fr';
    }

    private function season(Request $request): ?string
    {
        $season = (string) $request->query->get('saison', '');

        return preg_match('/^\d{4}$/', $season) ? $season : null;
    }

    private function invalidSeason(): JsonResponse
    {
        return $this->json(['error' => true, 'message' => 'Saison invalide', 'code' => 'INVALID_SEASON'], Response::HTTP_BAD_REQUEST);
    }
}
