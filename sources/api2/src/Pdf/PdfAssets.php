<?php

namespace App\Pdf;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Files sent to Gotenberg with every page (PDF_GOTENBERG.md § 8): stylesheet, charter tokens, fonts and logos, copied
 * under assets/pdf/ by `app:pdf:sync-assets`, plus the images of the legacy media tree. Nothing is fetched by
 * Chromium (§ 9).
 */
class PdfAssets
{
    public const STYLESHEET = 'pdf.css';

    /** Copied from the charters by `app:pdf:sync-assets`: published name => source, relative to the legacy tree. */
    public const CHARTER_FILES = [
        'fonts/raleway-latin.woff2' => 'kpi-layer/public/fonts/raleway/raleway-latin-wght-normal.woff2',
        'fonts/raleway-latin-ext.woff2' => 'kpi-layer/public/fonts/raleway/raleway-latin-ext-wght-normal.woff2',
        'fonts/agencyfb.ttf' => 'kpi-layer/public/fonts/agency-fb/agencyfb.ttf',
        'img/logo-kpi.png' => 'app4/public/img/logo_kp.png',
        // KPI logo in the charter blue (pictogram + « KPI »), header of the medal cards (FEATURE_MEDAL_SHARING.md § 4.1)
        'img/logo-kpi-blue.png' => 'kpi-layer/public/img/brand/kpi.png',
        'img/logo-ffck.png' => 'kpi-layer/public/img/brand/ffck.png',
        'img/logo-cna.png' => 'kpi-layer/public/img/brand/cna-kayak-polo.png',
        // Pictogram of the event, header of the event-scoped documents (FEATURE_EVENT_PICTOGRAM.md § 2.5)
        'img/' . self::EVENT_PICTOGRAM => 'kpi-layer/app/assets/icons/event.svg',
    ];

    /** Logos of each charter (§ 8.3, § 8.4, PDF-DESIGN-04). */
    public const LOGOS = [
        PdfTheme::Admin->value => ['logo-kpi.png'],
        PdfTheme::Public->value => ['logo-ffck.png', 'logo-cna.png'],
    ];

    /** Logos of a scoresheet without banner nor logo of its competition (§ 8.4.1). */
    public const SCORESHEET_LOGOS = ['logo-ffck.png', 'logo-kpi.png'];

    /** Pictogram of the event (FEATURE_EVENT_PICTOGRAM.md § 2.5), inlined in the event-scoped documents. */
    public const EVENT_PICTOGRAM = 'event.svg';

    public const MEDAL_CARD_LOGO = 'logo-kpi-blue.png';
    public const MEDAL_CARD_QR_LOGO = 'logo-kpi.png';

    private const FONTS = ['raleway-latin.woff2', 'raleway-latin-ext.woff2', 'agencyfb.ttf'];

    public function __construct(
        #[Autowire('%kernel.project_dir%/assets/pdf')]
        private readonly string $directory,
        private readonly string $legacyDocumentRoot,
    ) {
    }

    public function directory(): string
    {
        return $this->directory;
    }

    public static function tokensFile(PdfTheme $theme): string
    {
        return sprintf('tokens-%s.css', $theme->value);
    }

    /** @return array<string, string> files of the theme, by the name the page uses */
    public function files(PdfTheme $theme): array
    {
        $files = [
            self::STYLESHEET => $this->read(self::STYLESHEET),
            self::tokensFile($theme) => $this->read('tokens/' . $theme->value . '.css'),
        ];
        foreach (self::FONTS as $font) {
            $files[$font] = $this->read('fonts/' . $font);
        }
        foreach (self::LOGOS[$theme->value] as $logo) {
            $files[$logo] = $this->read('img/' . $logo);
        }

        return $files;
    }

    /**
     * Files of a medal card (FEATURE_MEDAL_SHARING.md § 11.3): public charter tokens, fonts, KPI logo in the charter
     * blue for the header and the KPI pictogram for the centre of the QR code.
     *
     * @return array<string, string>
     */
    public function medalCardFiles(): array
    {
        $files = [self::tokensFile(PdfTheme::Public) => $this->read('tokens/' . PdfTheme::Public->value . '.css')];
        foreach (self::FONTS as $font) {
            $files[$font] = $this->read('fonts/' . $font);
        }
        foreach ([self::MEDAL_CARD_LOGO, self::MEDAL_CARD_QR_LOGO] as $logo) {
            $files[$logo] = $this->read('img/' . $logo);
        }

        return $files;
    }

    /**
     * Logo of a charter (`logo-ffck.png`…), to send with a page of the other charter.
     *
     * @return array{name: string, content: string}
     */
    public function charterLogo(string $name): array
    {
        return ['name' => $name, 'content' => $this->read('img/' . $name)];
    }

    /** Markup of the pictogram of the event (SVG), inlined in the header of an event-scoped document. */
    public function eventPictogram(): string
    {
        return $this->read('img/' . self::EVENT_PICTOGRAM);
    }

    /**
     * Image of the legacy media tree (path relative to /img/, as the public endpoints give it), or null when it is a
     * remote URL or a missing file: Chromium never fetches anything.
     *
     * @return array{name: string, content: string}|null
     */
    public function legacyImage(?string $path): ?array
    {
        if ($path === null || $path === '' || str_contains($path, '://') || str_contains($path, '..')) {
            return null;
        }
        $file = $this->legacyDocumentRoot . '/img/' . $path;
        if (!is_file($file)) {
            return null;
        }

        return ['name' => 'media-' . hash('xxh64', $path) . '.' . pathinfo($file, PATHINFO_EXTENSION), 'content' => (string) file_get_contents($file)];
    }

    private function read(string $relativePath): string
    {
        $content = @file_get_contents($this->directory . '/' . $relativePath);
        if ($content === false) {
            throw new \LogicException(sprintf('PDF asset "%s" is missing: run bin/console app:pdf:sync-assets.', $relativePath));
        }

        return $content;
    }
}
