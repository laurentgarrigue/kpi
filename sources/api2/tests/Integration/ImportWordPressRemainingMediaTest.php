<?php

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * WORDPRESS_RETIREMENT.md lot W1 (WPR-01 à WPR-10) : `app:import-wordpress --remaining-media` verse dans la médiathèque
 * les pièces jointes et documents WordPress restants, et redirige leurs anciennes adresses.
 *
 * Tables « wptest_* » des fixtures (pièce jointe 201 = 2024/06/photo.jpg) complétées ici par les pièces jointes
 * 202 à 207 ; dossier uploads temporaire.
 */
final class ImportWordPressRemainingMediaTest extends ApiTestCase
{
    private const UPLOADS_URL = 'https://www.kayak-polo.info/wordpress/wp-content/uploads/';
    private const UPLOADS_PATH = '/wordpress/wp-content/uploads/';

    private Connection $connection;
    private string $root;
    private string $uploads;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/kpi-import-media-' . bin2hex(random_bytes(4));
        $this->uploads = $this->root . '/uploads';
        foreach (['2024/06', '2023/05', 'ninja-forms'] as $directory) {
            mkdir($this->uploads . '/' . $directory, 0777, true);
        }
        imagejpeg(imagecreatetruecolor(1000, 500), $this->uploads . '/2024/06/photo.jpg');
        imagejpeg(imagecreatetruecolor(300, 200), $this->uploads . '/2024/06/photo-300x200.jpg');
        file_put_contents($this->uploads . '/2024/06/reglement.pdf', "%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n");
        imagepng(imagecreatetruecolor(400, 300), $this->uploads . '/2023/05/affiche.png');
        file_put_contents($this->uploads . '/2023/05/calendrier.csv', "date;lieu\n2023-05-01;Acigné\n");
        imagegif(imagecreatetruecolor(10, 10), $this->uploads . '/2023/05/anim.gif');
        file_put_contents($this->uploads . '/2023/05/video.mpeg', "\x00\x00\x01\xba" . str_repeat("\x00", 64));
        $big = fopen($this->uploads . '/2023/05/gros.pdf', 'w');
        fwrite($big, "%PDF-1.4\n");
        ftruncate($big, 21 * 1024 * 1024);
        fclose($big);
        file_put_contents($this->uploads . '/2023/05/compte-rendu.csv', "point;vote\n1;pour\n");
        touch($this->uploads . '/2023/05/vide.pdf');
        file_put_contents($this->uploads . '/2023/05/faux.pdf', 'pas un PDF');
        file_put_contents($this->uploads . '/ninja-forms/export.csv', "nom;email\nA;a@example.org\n");
        $_SERVER['CMS_MEDIA_ROOT'] = $_ENV['CMS_MEDIA_ROOT'] = $this->root . '/content';
        parent::setUp();
        $this->connection = $this->beginWrites();
        $this->addAttachments();
    }

    protected function tearDown(): void
    {
        unset($_SERVER['CMS_MEDIA_ROOT'], $_ENV['CMS_MEDIA_ROOT']);
        exec('rm -rf ' . escapeshellarg($this->root));
        parent::tearDown();
    }

    public function testWpr01AttachmentsGoToTheWordPressArchivesAlbum(): void
    {
        $this->importRemainingMedia();

        $albums = $this->albumsByLegacyFile();
        self::assertSame('archives-wordpress', $albums['2023/05/affiche.png'] ?? null);
        self::assertSame('archives-wordpress', $albums['2023/05/calendrier.csv'] ?? null);
        self::assertSame('archives-wordpress', $albums['2024/06/photo.jpg'] ?? null);
        self::assertSame('Archives WordPress', $this->connection->fetchOne("SELECT title_fr FROM kp_cms_album WHERE slug = 'archives-wordpress'"));
    }

    public function testWpr02AThumbnailIsNeverImportedOnlyItsOriginal(): void
    {
        $this->importRemainingMedia();

        $files = array_keys($this->albumsByLegacyFile());
        self::assertContains('2024/06/photo.jpg', $files);
        self::assertNotContains('2024/06/photo-300x200.jpg', $files);
    }

    public function testWpr03OrphanDocumentsOfYearMonthFoldersAreImportedButNotPluginFiles(): void
    {
        $this->importRemainingMedia();

        $files = array_keys($this->albumsByLegacyFile());
        self::assertContains('2023/05/compte-rendu.csv', $files, 'document orphelin');
        self::assertContains('2024/06/reglement.pdf', $files, 'document orphelin');
        self::assertNotContains('ninja-forms/export.csv', $files, 'dossier de plugin');
    }

    public function testWpr04RefusedFilesAreListedByNameWithTheirReason(): void
    {
        $output = $this->importRemainingMedia();

        self::assertMatchesRegularExpression('~Non versé : 2023/05/anim\.gif .*type gif~', $output);
        self::assertMatchesRegularExpression('~Non versé : 2023/05/video\.mpeg .*type mpeg~', $output);
        self::assertMatchesRegularExpression('~Non versé : 2023/05/gros\.pdf .*plus de 20 Mo \(21,0 Mo\)~', $output);
        self::assertMatchesRegularExpression('~Non versé : 2023/05/absent\.pdf .*introuvable~', $output);
        self::assertMatchesRegularExpression('~Non versé : 2023/05/vide\.pdf .*fichier vide~', $output);
        self::assertMatchesRegularExpression('~Non versé : 2023/05/faux\.pdf .*contenu non reconnu~', $output);
        $files = array_keys($this->albumsByLegacyFile());
        foreach (['2023/05/anim.gif', '2023/05/video.mpeg', '2023/05/gros.pdf', '2023/05/absent.pdf', '2023/05/vide.pdf', '2023/05/faux.pdf'] as $refused) {
            self::assertNotContains($refused, $files);
        }
    }

    public function testWpr05AnAlreadyImportedMediaIsNeitherDuplicatedNorMovedNorChanged(): void
    {
        $this->importContent();
        $this->connection->executeStatement("UPDATE kp_cms_media SET alt_fr = 'Podium revu' WHERE legacy_url = ?", [self::UPLOADS_URL . '2024/06/photo.jpg']);
        $before = $this->connection->fetchAssociative('SELECT * FROM kp_cms_media WHERE legacy_url = ?', [self::UPLOADS_URL . '2024/06/photo.jpg']);

        $output = $this->importRemainingMedia();

        self::assertSame(1, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM kp_cms_media WHERE legacy_url LIKE '%/2024/06/photo.jpg'"));
        self::assertSame($before, $this->connection->fetchAssociative('SELECT * FROM kp_cms_media WHERE id = ?', [$before['id']]));
        self::assertSame('articles', $this->albumsByLegacyFile()['2024/06/photo.jpg']);
        self::assertSame('pages', $this->albumsByLegacyFile()['2024/06/reglement.pdf']);
        self::assertStringContainsString('déjà présents: 2', $output);
    }

    public function testWpr06EveryWordPressMediaGetsARedirectIncludingThoseImportedBefore(): void
    {
        $this->importContent();
        $this->importRemainingMedia();

        $media = $this->connection->fetchAllKeyValue("SELECT legacy_url, path FROM kp_cms_media WHERE legacy_url LIKE '%/wp-content/uploads/%'");
        self::assertCount(5, $media);
        foreach ($media as $legacyUrl => $path) {
            $redirect = $this->connection->fetchAssociative('SELECT to_path, code FROM kp_cms_redirect WHERE from_path = ?', [(string) parse_url($legacyUrl, PHP_URL_PATH)]);
            self::assertSame(['to_path' => '/media/content/' . $path, 'code' => 301], ['to_path' => $redirect['to_path'] ?? null, 'code' => (int) ($redirect['code'] ?? 0)], $legacyUrl);
        }
        self::assertFalse($this->connection->fetchOne("SELECT 1 FROM kp_cms_redirect WHERE from_path LIKE '%photo-300x200%'"), 'pas de ligne pour une vignette');
    }

    public function testWpr07AltTextCreditAndKeywordsComeFromWordPress(): void
    {
        $this->importRemainingMedia();

        $poster = $this->mediaOf('2023/05/affiche.png');
        self::assertSame(['Affiche de la finale N1', '© Studio Pagaie'], [$poster['alt_fr'], $poster['credit']], 'texte alternatif WordPress prioritaire, légende = crédit');
        self::assertSame(['2023', 'wordpress'], $this->keywordsOf((int) $poster['id']));

        $calendar = $this->mediaOf('2023/05/calendrier.csv');
        self::assertSame(['Calendrier 2023', ''], [$calendar['alt_fr'], $calendar['credit']], 'titre de la pièce jointe ; légende ordinaire ignorée');

        $orphan = $this->mediaOf('2023/05/compte-rendu.csv');
        self::assertSame(['2023', 'wordpress'], $this->keywordsOf((int) $orphan['id']));
    }

    public function testWpr08DryRunReportsTheSameWithoutWritingAnything(): void
    {
        $simulation = $this->importRemainingMedia(['--dry-run' => true]);

        self::assertStringContainsString('Simulation', $simulation);
        self::assertFalse($this->connection->fetchOne("SELECT 1 FROM kp_cms_media WHERE legacy_url IS NOT NULL"));
        self::assertFalse($this->connection->fetchOne("SELECT 1 FROM kp_cms_album WHERE slug = 'archives-wordpress'"));
        self::assertFalse($this->connection->fetchOne("SELECT 1 FROM kp_cms_redirect WHERE from_path LIKE '/wordpress/wp-content/%'"));
        self::assertDirectoryDoesNotExist($this->root . '/content');

        $real = $this->importRemainingMedia();
        self::assertSame($this->summaryOf($real), $this->summaryOf($simulation));
        self::assertSame($this->notImportedLines($real), $this->notImportedLines($simulation));
    }

    public function testWpr09RunAgainItCreatesNothingAndSaysSo(): void
    {
        $this->importRemainingMedia();
        $mediaCount = $this->connection->fetchOne('SELECT COUNT(*) FROM kp_cms_media');
        $redirectCount = $this->connection->fetchOne('SELECT COUNT(*) FROM kp_cms_redirect');

        $output = $this->importRemainingMedia();

        self::assertSame($mediaCount, $this->connection->fetchOne('SELECT COUNT(*) FROM kp_cms_media'));
        self::assertSame($redirectCount, $this->connection->fetchOne('SELECT COUNT(*) FROM kp_cms_redirect'));
        self::assertStringContainsString('déjà présents: 5', $output);
        self::assertStringContainsString('redirections déjà présentes: 5', $output);
        self::assertDoesNotMatchRegularExpression('/(?<!non )versés: /', $output);
        self::assertStringContainsString('Rien de nouveau', $output);
    }

    public function testWpr10NoArticlePageFormOrPermalinkRedirectIsTouched(): void
    {
        $this->importRemainingMedia();

        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM kp_cms_article WHERE legacy_wp_id IS NOT NULL'));
        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM kp_cms_page WHERE legacy_wp_id IS NOT NULL'));
        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM kp_form WHERE legacy_nf_id IS NOT NULL'));
        self::assertSame(
            ['/2020/06/finale/'],
            $this->connection->fetchFirstColumn("SELECT from_path FROM kp_cms_redirect WHERE from_path NOT LIKE '/wordpress/wp-content/uploads/%'"),
            'seule la redirection des fixtures, inchangée',
        );
    }

    public function testRemainingMediaNeedsAnExistingLocalUploadsDirectory(): void
    {
        $tester = new CommandTester((new Application(static::$kernel))->find('app:import-wordpress'));
        $tester->execute(['--same-database' => true, '--prefix' => 'wptest_', '--remaining-media' => true, '--uploads-dir' => $this->root . '/absent']);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
        self::assertStringContainsString('--uploads-dir', $tester->getDisplay());
    }

    private function addAttachments(): void
    {
        $attachments = [
            202 => ['affiche', 'Affiche', '© Studio Pagaie', '2023/05/affiche.png'],
            203 => ['calendrier', '[:fr]Calendrier 2023[:en]2023 calendar[:]', 'Une légende', '2023/05/calendrier.csv'],
            204 => ['anim', 'Animation', '', '2023/05/anim.gif'],
            205 => ['video', 'Vidéo', '', '2023/05/video.mpeg'],
            206 => ['gros', 'Gros document', '', '2023/05/gros.pdf'],
            207 => ['absent', 'Absent', '', '2023/05/absent.pdf'],
        ];
        foreach ($attachments as $id => [$name, $title, $caption, $file]) {
            $this->connection->insert('wptest_posts', [
                'ID' => $id, 'post_date' => '2023-05-10 10:00:00', 'post_content' => '', 'post_title' => $title,
                'post_excerpt' => $caption, 'post_status' => 'inherit', 'post_name' => $name,
                'post_modified' => '2023-05-10 10:00:00', 'post_parent' => 0, 'post_type' => 'attachment',
            ]);
            $this->connection->insert('wptest_postmeta', ['post_id' => $id, 'meta_key' => '_wp_attached_file', 'meta_value' => $file]);
        }
        $this->connection->insert('wptest_postmeta', ['post_id' => 202, 'meta_key' => '_wp_attachment_image_alt', 'meta_value' => 'Affiche de la finale N1']);
    }

    /** @param array<string, mixed> $options */
    private function importRemainingMedia(array $options = []): string
    {
        return $this->runImport($options + ['--remaining-media' => true]);
    }

    /** Reprise du contenu (CMS-09) : photo.jpg et reglement.pdf déjà dans la médiathèque. */
    private function importContent(): void
    {
        $this->runImport(['--articles' => '1', '--pages' => '301', '--draft-pages' => '', '--ninja-form' => '0']);
    }

    /** @param array<string, mixed> $options */
    private function runImport(array $options): string
    {
        $tester = new CommandTester((new Application(static::$kernel))->find('app:import-wordpress'));
        $tester->execute($options + ['--same-database' => true, '--prefix' => 'wptest_', '--uploads-dir' => $this->uploads]);
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());

        return $tester->getDisplay();
    }

    /** @return array<string, ?string> fichier WordPress (relatif à uploads) → slug de l'album */
    private function albumsByLegacyFile(): array
    {
        $rows = $this->connection->fetchAllKeyValue(
            'SELECT m.legacy_url, a.slug FROM kp_cms_media m LEFT JOIN kp_cms_album a ON (a.id = m.album_id) WHERE m.legacy_url IS NOT NULL',
        );
        $albums = [];
        foreach ($rows as $legacyUrl => $slug) {
            $albums[substr((string) $legacyUrl, strlen(self::UPLOADS_URL))] = $slug;
        }

        return $albums;
    }

    /** @return array<string, mixed> */
    private function mediaOf(string $file): array
    {
        $media = $this->connection->fetchAssociative('SELECT * FROM kp_cms_media WHERE legacy_url = ?', [self::UPLOADS_URL . $file]);
        self::assertIsArray($media, "$file versé");

        return $media;
    }

    /** @return list<string> */
    private function keywordsOf(int $mediaId): array
    {
        return $this->connection->fetchFirstColumn('SELECT keyword FROM kp_cms_media_keyword WHERE media_id = ? ORDER BY keyword', [$mediaId]);
    }

    private function summaryOf(string $output): string
    {
        $lines = array_values(array_filter(explode("\n", trim($output))));

        return (string) preg_replace('/^Simulation \(rien n\'est écrit\) — /', '', end($lines) ?: '');
    }

    /** @return list<string> */
    private function notImportedLines(string $output): array
    {
        return array_values(array_filter(explode("\n", $output), static fn (string $line): bool => str_contains($line, 'Non versé')));
    }
}
