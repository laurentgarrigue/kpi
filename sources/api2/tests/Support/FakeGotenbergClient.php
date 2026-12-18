<?php

namespace App\Tests\Support;

use App\Pdf\GotenbergClient;
use App\Pdf\PdfRenderingFailed;

/**
 * Gotenberg stand-in of the test environment: keeps what it is asked to render, answers a minimal PDF, or a minimal
 * JPEG for a screenshot (medal cards).
 */
final class FakeGotenbergClient extends GotenbergClient
{
    public const PDF = "%PDF-1.4\n% fake\n";

    public ?string $html = null;
    public ?string $footer = null;

    /** @var array<string, string> */
    public array $files = [];

    public bool $landscape = false;
    public bool $withSponsor = false;
    public bool $unavailable = false;

    public const JPEG = "\xFF\xD8\xFF\xE0fake-jpeg\xFF\xD9";

    /** @var list<array{html: string, files: array<string, string>, width: int, height: int}> */
    public array $screenshots = [];

    public function __construct()
    {
    }

    public function render(string $html, string $footer, array $files, bool $landscape, bool $withSponsor = false): string
    {
        if ($this->unavailable) {
            throw PdfRenderingFailed::unavailable();
        }
        $this->html = $html;
        $this->footer = $footer;
        $this->files = $files;
        $this->landscape = $landscape;
        $this->withSponsor = $withSponsor;

        return self::PDF;
    }

    public function screenshot(string $html, array $files, int $width, int $height, float $timeoutSeconds): string
    {
        if ($this->unavailable) {
            throw PdfRenderingFailed::unavailable();
        }
        $this->screenshots[] = ['html' => $html, 'files' => $files, 'width' => $width, 'height' => $height];

        return self::JPEG;
    }
}
