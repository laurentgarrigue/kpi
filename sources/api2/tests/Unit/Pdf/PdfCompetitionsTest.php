<?php

namespace App\Tests\Unit\Pdf;

use App\Pdf\PdfAssets;
use App\Pdf\PdfCompetitions;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

/** Header of the event-scoped documents (FEATURE_EVENT_PICTOGRAM.md § 2.5, EVI-12). */
final class PdfCompetitionsTest extends TestCase
{
    private const ASSETS = __DIR__ . '/../../../assets/pdf';

    public function testEvi12TheHeaderOfAnEventCarriesThePictogram(): void
    {
        $competitions = new PdfCompetitions($this->createStub(Connection::class), new PdfAssets(self::ASSETS, '/nowhere'));

        $header = $competitions->eventHeader(['title' => 'Finales', 'place' => 'Saint-Omer'], null, true);

        self::assertSame('Finales', $header['competition']['title']);
        self::assertSame('Saint-Omer', $header['competition']['subtitle']);
        self::assertStringEqualsFile(self::ASSETS . '/img/' . PdfAssets::EVENT_PICTOGRAM, $header['competition']['event_pictogram'], 'inline SVG');
        self::assertSame([], $header['images'], 'no competition visuals, nothing to send');
    }

    public function testEvi12AnEventWithoutPlaceHasNoSubtitle(): void
    {
        $competitions = new PdfCompetitions($this->createStub(Connection::class), new PdfAssets(self::ASSETS, '/nowhere'));

        self::assertNull($competitions->eventHeader(['title' => 'Finales', 'place' => ''], null, false)['competition']['subtitle']);
    }
}
