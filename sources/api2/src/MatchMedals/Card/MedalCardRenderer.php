<?php

namespace App\MatchMedals\Card;

use App\Pdf\GotenbergClient;
use App\Pdf\PdfAssets;
use App\Pdf\PdfRenderingFailed;
use App\Pdf\PdfTheme;
use App\PublicResults\TeamLogos;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\SvgWriter;
use Twig\Environment;

/**
 * HTML of a medal card and its JPEG by Gotenberg (FEATURE_MEDAL_SHARING.md § 4, § 11.3). A card shows an attribution
 * as MedalShareReader gives it; a fallback image (§ 11.4) shows its medal only: no pill, no holder, no QR code.
 */
class MedalCardRenderer
{
    private const TEMPLATE = 'medal_card/card.html.twig';
    private const QR_FILE = 'qrcode.svg';
    private const QR_SIZE = 400;
    /** Charter navy (--color-navy) */
    private const QR_INK = [32, 38, 91];

    public function __construct(
        private readonly Environment $twig,
        private readonly GotenbergClient $gotenberg,
        private readonly PdfAssets $assets,
        private readonly string $publicSiteUrl,
    ) {
    }

    /**
     * @param array<string, mixed> $attribution as MedalShareReader::forToken() gives it (available)
     *
     * @throws PdfRenderingFailed
     */
    public function card(array $attribution, MedalCardFormat $format, string $lang, string $origin, float $timeoutSeconds): string
    {
        $page = $this->cardPage($attribution, $format, $lang, $origin);

        return $this->gotenberg->screenshot($page['html'], $page['files'], $format->width(), $format->height(), $timeoutSeconds);
    }

    /**
     * @param array<string, mixed> $medal as MedalCatalog::present() gives it
     *
     * @throws PdfRenderingFailed
     */
    public function fallback(array $medal, MedalCardFormat $format, string $lang, float $timeoutSeconds): string
    {
        $page = $this->page($medal, $format, $lang, ['alt' => MedalCardText::names($medal, $lang)[0]]);

        return $this->gotenberg->screenshot($page['html'], $page['files'], $format->width(), $format->height(), $timeoutSeconds);
    }

    /**
     * The page as Gotenberg receives it.
     *
     * @param array<string, mixed> $attribution
     *
     * @return array{html: string, files: array<string, string>}
     */
    public function cardPage(array $attribution, MedalCardFormat $format, string $lang, string $origin): array
    {
        $medal = $attribution['medal'];
        $holder = $attribution['holder'];
        $competition = $attribution['competition'];
        $date = (string) $attribution['game']['date'];
        $isTeam = $holder['scope'] === 'team';
        $name = $isTeam ? (string) $holder['team']['name'] : (string) $holder['display_name'];
        $files = [];
        $crest = null;
        if ($isTeam) {
            $logo = $holder['team']['logo'] === TeamLogos::EMPTY_LOGO ? null : $this->assets->legacyImage($holder['team']['logo']);
            if ($logo !== null) {
                $files[$logo['name']] = $logo['content'];
            }
            $crest = ['logo' => $logo['name'] ?? null, 'initials' => MedalCardText::initials($name)];
        }
        if ($format->hasQrCode()) {
            $files[self::QR_FILE] = $this->qrCode(MedalCardText::qrUrl($this->publicSiteUrl, (string) $attribution['token'], $lang, $origin));
        }

        return $this->page($medal, $format, $lang, [
            'badge' => MedalCardText::badge((string) $attribution['badge'], $lang),
            'holder' => [
                'number' => $holder['number'],
                'name' => $name,
                'team' => $holder['scope'] === 'player' ? ($holder['team']['name'] ?? null) : null,
            ],
            'crest' => $crest,
            'context' => $competition['label'].' · '.MedalCardText::date($date, $lang),
            'printed_url' => MedalCardText::printedUrl($this->publicSiteUrl, (string) $attribution['token']),
            'qr_file' => $format->hasQrCode() ? self::QR_FILE : null,
            'alt' => MedalCardText::alt(MedalCardText::names($medal, $lang)[0], $name, (string) $competition['label'], $date, $lang),
        ], $files);
    }

    /**
     * @param array<string, mixed>  $medal
     * @param array<string, mixed>  $variables
     * @param array<string, string> $files
     *
     * @return array{html: string, files: array<string, string>}
     */
    private function page(array $medal, MedalCardFormat $format, string $lang, array $variables, array $files = []): array
    {
        return [
            'html' => $this->twig->render(self::TEMPLATE, [
                'badge' => null,
                'holder' => null,
                'crest' => null,
                'context' => null,
                'printed_url' => null,
                'qr_file' => null,
                ...$variables,
                'format' => $format->value,
                'width' => $format->width(),
                'height' => $format->height(),
                'lang' => $lang,
                'medal' => $medal,
                'names' => MedalCardText::names($medal, $lang),
                'hashtags' => MedalCardText::hashtags($lang),
                'tokens_file' => PdfAssets::tokensFile(PdfTheme::Public),
                'logo_file' => PdfAssets::MEDAL_CARD_LOGO,
                'qr_logo_file' => PdfAssets::MEDAL_CARD_QR_LOGO,
            ]),
            'files' => [...$this->assets->medalCardFiles(), ...$files],
        ];
    }

    /** QR code of the short address, high correction (the pictogram covers its centre), in the charter navy. */
    private function qrCode(string $url): string
    {
        return (new Builder())->build(
            writer: new SvgWriter(),
            data: $url,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: self::QR_SIZE,
            margin: 0,
            foregroundColor: new Color(...self::QR_INK),
        )->getString();
    }
}
