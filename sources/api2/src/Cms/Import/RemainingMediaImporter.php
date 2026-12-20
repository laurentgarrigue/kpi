<?php

namespace App\Cms\Import;

use App\Cms\ContentAlbums;
use App\Cms\MediaLibrary;
use App\Cms\MediaRepository;
use App\Cms\MediaUrls;
use App\Cms\SiteRepository;
use App\Cms\ValidationErrors;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Lot W1 du retrait de WordPress (WORDPRESS_RETIREMENT.md § 4) : verse dans la médiathèque les pièces jointes et les
 * documents orphelins restés dans WordPress, puis redirige l'ancienne adresse de chaque média repris (301).
 * Ne touche ni aux articles, ni aux pages, ni aux formulaires (WPR-10).
 */
final class RemainingMediaImporter
{
    private const IMPORT_USER = 'wpimport';
    private const UPLOADS_FRAGMENT = '/wp-content/uploads/';
    /** Seuls les dossiers `{année}/{mois}/` de WordPress sont parcourus : pas les dossiers de plugins. */
    private const YEAR_MONTH_FILE = '~^(\d{4})/\d{2}/[^/]+$~';
    /** Vignette générée par WordPress (`photo-300x200.jpg`) : jamais versée, son original l'est. */
    private const THUMBNAIL = '~-\d+x\d+\.[a-z0-9]+$~i';
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];
    private const DOCUMENT_EXTENSIONS = ['pdf', 'doc', 'docx', 'odt', 'xls', 'xlsx', 'ods', 'csv', 'ppt', 'pptx', 'odp', 'pps'];
    /** Extension sous laquelle la médiathèque connaît le format (diaporama PowerPoint = ppt). */
    private const RENAMED_EXTENSIONS = ['pps' => 'ppt', 'jpeg' => 'jpg'];
    /** Légende WordPress reprise comme crédit (sinon ignorée). */
    private const CREDIT = '/^(©|cr[ée]dit)/iu';
    private const BYTES_PER_MEGABYTE = 1024 * 1024;
    private const MAX_PATH_LENGTH = 255;

    private ImportOptions $options;
    private ImportReport $report;
    private string $uploadsUrl;
    private ?int $albumId = null;
    private int $importedBytes = 0;
    /** @var array<string, int> fichiers versés par extension */
    private array $importedTypes = [];
    /** @var list<string> adresses d'origine des médias versés par la simulation (redirections à créer) */
    private array $simulated = [];

    public function __construct(
        private readonly ContentAlbums $albums,
        private readonly MediaLibrary $media,
        private readonly MediaRepository $mediaRepository,
        private readonly SiteRepository $site,
    ) {
    }

    public function run(Connection $wordpress, ImportOptions $options, ImportReport $report): void
    {
        if ($options->uploadsDir === null) {
            throw new \InvalidArgumentException('Dossier uploads local requis');
        }
        $this->options = $options;
        $this->report = $report;
        $this->albumId = null;
        $this->importedBytes = 0;
        $this->importedTypes = [];
        $this->simulated = [];
        $prefix = str_replace('`', '', $options->prefix);
        $this->uploadsUrl = WordPressContent::uploadsUrl($wordpress->fetchAllKeyValue(
            "SELECT option_name, option_value FROM `{$prefix}options` WHERE option_name IN (?)",
            [WordPressContent::UPLOADS_SETTINGS],
            [ArrayParameterType::STRING],
        ), $options->siteUrl);

        $attachments = $this->attachments($wordpress, $prefix);
        foreach ($attachments + $this->orphanDocuments(array_keys($attachments)) as $relative => $texts) {
            $this->importFile((string) $relative, $texts);
        }
        $this->redirectWordPressMedia();
        $this->summarize();
    }

    /**
     * Pièces jointes WordPress (originales), par fichier relatif à uploads.
     *
     * @return array<string, array{title: string, caption: string, alt: string}>
     */
    private function attachments(Connection $wordpress, string $prefix): array
    {
        $rows = $wordpress->fetchAllAssociative(
            "SELECT p.post_title, p.post_excerpt, f.meta_value AS file, a.meta_value AS alt
            FROM `{$prefix}posts` p
            INNER JOIN `{$prefix}postmeta` f ON (f.post_id = p.ID AND f.meta_key = '_wp_attached_file')
            LEFT JOIN `{$prefix}postmeta` a ON (a.post_id = p.ID AND a.meta_key = '_wp_attachment_image_alt')
            WHERE p.post_type = 'attachment'
            ORDER BY f.meta_value",
        );
        $attachments = [];
        foreach ($rows as $row) {
            $attachments[ltrim((string) $row['file'], '/')] = [
                'title' => (string) $row['post_title'],
                'caption' => trim((string) $row['post_excerpt']),
                'alt' => trim((string) $row['alt']),
            ];
        }

        return $attachments;
    }

    /**
     * Documents des dossiers `{année}/{mois}/` qui ne sont pas des pièces jointes (déposés par FTP ou un plugin).
     *
     * @param list<string> $attachments
     *
     * @return array<string, null>
     */
    private function orphanDocuments(array $attachments): array
    {
        $root = rtrim((string) $this->options->uploadsDir, '/') . '/';
        $orphans = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $relative = substr((string) $file, strlen($root));
            if (
                $file instanceof \SplFileInfo && $file->isFile()
                && preg_match(self::YEAR_MONTH_FILE, $relative) === 1
                && preg_match(self::THUMBNAIL, $relative) !== 1
                && in_array(self::extensionOf($relative), self::DOCUMENT_EXTENSIONS, true)
                && !in_array($relative, $attachments, true)
            ) {
                $orphans[$relative] = null;
            }
        }
        ksort($orphans);

        return $orphans;
    }

    /** @param array{title: string, caption: string, alt: string}|null $texts textes de la pièce jointe, null pour un orphelin */
    private function importFile(string $relative, ?array $texts): void
    {
        $legacyUrl = $this->uploadsUrl . $relative;
        if ($this->mediaRepository->findByLegacyUrl($legacyUrl) !== null) {
            $this->report->count('déjà présents');

            return;
        }
        $extension = self::extensionOf($relative);
        $local = rtrim((string) $this->options->uploadsDir, '/') . '/' . $relative;
        $size = is_file($local) ? (int) filesize($local) : null;
        $refusal = match (true) {
            !in_array($extension, [...self::IMAGE_EXTENSIONS, ...self::DOCUMENT_EXTENSIONS], true) => sprintf('type %s non accepté par la médiathèque (%s)', $extension, self::sizeLabel((int) $size)),
            $size === null => 'fichier introuvable',
            $size === 0 => 'fichier vide',
            $size > MediaLibrary::MAX_BYTES => sprintf('plus de %d Mo (%s)', intdiv(MediaLibrary::MAX_BYTES, self::BYTES_PER_MEGABYTE), self::sizeLabel($size)),
            MediaLibrary::acceptedExtension($local, self::mediaLibraryName($relative)) === null => 'contenu non reconnu par la médiathèque (pas un vrai ' . $extension . ')',
            default => null,
        };
        if ($refusal === null && !$this->options->dryRun) {
            $refusal = $this->store($local, $relative, $legacyUrl, $texts);
        }
        if ($refusal !== null) {
            $this->report->info("Non versé : $relative : $refusal");
            $this->report->count('non versés');

            return;
        }
        if ($this->options->dryRun) {
            $this->simulated[] = $legacyUrl;
        }
        $this->importedBytes += (int) $size;
        $type = self::RENAMED_EXTENSIONS[$extension] ?? $extension;
        $this->importedTypes[$type] = ($this->importedTypes[$type] ?? 0) + 1;
        $this->report->count('versés');
    }

    /**
     * @param array{title: string, caption: string, alt: string}|null $texts
     *
     * @return string|null raison du refus de la médiathèque, null si versé
     */
    private function store(string $local, string $relative, string $legacyUrl, ?array $texts): ?string
    {
        try {
            $this->media->importFile($local, self::mediaLibraryName($relative), $legacyUrl, $this->metadata($relative, $texts), self::IMPORT_USER);

            return null;
        } catch (ValidationErrors $errors) {
            return sprintf('refusé par la médiathèque (%s)', implode(', ', $errors->all()));
        }
    }

    /**
     * Textes repris de WordPress (§ 4.3) : texte alternatif, crédit, mots clés `wordpress` et l'année.
     *
     * @param array{title: string, caption: string, alt: string}|null $texts
     *
     * @return array<string, mixed>
     */
    private function metadata(string $relative, ?array $texts): array
    {
        $title = WordPressContent::splitLanguages($texts['title'] ?? '');
        $isImage = in_array(self::extensionOf($relative), self::IMAGE_EXTENSIONS, true);
        $caption = $texts['caption'] ?? '';
        preg_match(self::YEAR_MONTH_FILE, $relative, $folder);
        $this->albumId ??= $this->albums->idOf(ContentAlbums::WORDPRESS_ARCHIVES);

        return [
            'alt_fr' => mb_substr($isImage && ($texts['alt'] ?? '') !== '' ? $texts['alt'] : $title['fr'], 0, 255),
            'alt_en' => mb_substr($title['en'], 0, 255),
            'credit' => preg_match(self::CREDIT, $caption) === 1 ? mb_substr($caption, 0, 255) : '',
            'album_id' => $this->albumId,
            'keywords' => array_filter(['wordpress', $folder[1] ?? '']),
        ];
    }

    /** Une redirection 301 par média repris de WordPress, y compris ceux versés avant ce lot (§ 4.4, WPR-06). */
    private function redirectWordPressMedia(): void
    {
        $targets = [];
        foreach ($this->mediaRepository->legacyMediaUnder(self::UPLOADS_FRAGMENT) as $media) {
            $targets[$media['legacy_url']] = MediaUrls::url($media['path']);
        }
        foreach ($this->simulated as $legacyUrl) {
            $targets[$legacyUrl] = null;
        }
        foreach ($targets as $legacyUrl => $target) {
            $from = (string) parse_url((string) $legacyUrl, PHP_URL_PATH);
            if (strlen($from) > self::MAX_PATH_LENGTH) {
                $this->report->info("Non redirigé (adresse de plus de " . self::MAX_PATH_LENGTH . " caractères) : $from");
                continue;
            }
            $existing = $target === null ? null : $this->site->redirectFor($from);
            if ($existing !== null && $existing['to_path'] === $target) {
                $this->report->count('redirections déjà présentes');
                continue;
            }
            if ($target !== null && !$this->options->dryRun) {
                $this->site->saveRedirect($from, $target);
            }
            $this->report->count('redirections créées');
        }
    }

    private function summarize(): void
    {
        arsort($this->importedTypes);
        $types = array_map(static fn (string $type, int $count): string => "$type $count", array_keys($this->importedTypes), $this->importedTypes);
        $this->report->info('Versés par type : ' . ($types === [] ? 'aucun' : implode(', ', $types)));
        $this->report->info('Taille totale versée : ' . self::sizeLabel($this->importedBytes));
        if ($this->report->counter('versés') === 0 && $this->report->counter('redirections créées') === 0) {
            $this->report->info('Rien de nouveau : tout est déjà dans la médiathèque et redirigé.');
        }
    }

    /** Nom du fichier donné à la médiathèque, avec l'extension qu'elle connaît (pps → ppt). */
    private static function mediaLibraryName(string $relative): string
    {
        $extension = self::extensionOf($relative);
        $name = basename($relative);

        return isset(self::RENAMED_EXTENSIONS[$extension]) ? substr($name, 0, -strlen($extension)) . self::RENAMED_EXTENSIONS[$extension] : $name;
    }

    private static function extensionOf(string $relative): string
    {
        return strtolower(pathinfo($relative, PATHINFO_EXTENSION));
    }

    private static function sizeLabel(int $bytes): string
    {
        return $bytes >= self::BYTES_PER_MEGABYTE
            ? number_format($bytes / self::BYTES_PER_MEGABYTE, 1, ',', ' ') . ' Mo'
            : (int) ceil($bytes / 1024) . ' Ko';
    }
}
