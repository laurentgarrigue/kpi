<?php

namespace App\Tests\Unit\Pdf\Document;

use App\ClubRanking\ClubRankingRepository;
use App\ClubRanking\ClubRankingService;
use App\Pdf\Document\ClubRankingDocument;
use App\Pdf\PdfLabels;
use App\Pdf\PdfRequest;
use App\Pdf\PdfTheme;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

/** The public view of the `club-ranking` document (PAGE_CLASSEMENT_NATIONAL_CLUBS.md, CNC-30). */
final class ClubRankingDocumentTest extends TestCase
{
    public function testCnc30PublicViewStartsWithTheRankAndIsCompact(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturn(['season' => '2026', 'top_n' => 40]);
        $connection->method('fetchOne')->willReturn(json_encode([
            'top_n' => 40,
            'reference_date' => '2026-12-21',
            'standings' => [['rank' => 1, 'label' => 'Club A', 'club' => '5006', 'total' => 664]],
        ]));
        // never called once a publication exists
        $service = (new \ReflectionClass(ClubRankingService::class))->newInstanceWithoutConstructor();
        $document = new ClubRankingDocument(new ClubRankingRepository($connection), $service, new PdfLabels(__DIR__ . '/../../../../config/pdf/labels.yaml'));

        $content = $document->content(PdfRequest::fromQuery(['season' => '2026'], $document->options()), PdfTheme::Admin, null);

        self::assertNotNull($content);
        self::assertSame(['rank', 'label', 'club', 'department', 'region', 'total'], array_column($content->variables['columns'], 'key'));
        self::assertSame('pdf-club-ranking', $content->variables['table_class']);
    }
}
