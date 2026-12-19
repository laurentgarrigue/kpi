<?php

namespace App\MatchMedals\Card;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Disk cache of the medal cards (FEATURE_MEDAL_SHARING.md § 11.3): one file per token, format, language, origin and
 * computation of the season (a recalculation makes the older files useless), and the fallback images (§ 11.4). A
 * card in the cache never goes through Gotenberg. Reading a card touches it: the purge removes files not read for
 * 90 days.
 */
class MedalCardCache
{
    public const PURGE_AFTER_DAYS = 90;
    private const LOCK_FILE = '.render.lock';

    private readonly Filesystem $filesystem;

    public function __construct(
        #[Autowire('%kernel.project_dir%/var/medal-cards/%kernel.environment%')]
        private readonly string $directory,
    ) {
        $this->filesystem = new Filesystem();
    }

    public function directory(): string
    {
        return $this->directory;
    }

    public function renderLock(): MedalCardLock
    {
        return new MedalCardLock($this->directory.'/'.self::LOCK_FILE);
    }

    public function card(string $token, MedalCardFormat $format, string $lang, string $origin, string $stamp): ?string
    {
        return $this->read($this->cardPath($token, $format, $lang, $origin, $stamp));
    }

    public function putCard(string $token, MedalCardFormat $format, string $lang, string $origin, string $stamp, string $jpeg): void
    {
        $this->filesystem->dumpFile($this->cardPath($token, $format, $lang, $origin, $stamp), $jpeg);
    }

    public function fallback(string $code, string $format, string $lang): ?string
    {
        return $this->read($this->fallbackPath($code, $format, $lang));
    }

    public function putFallback(string $code, string $format, string $lang, string $jpeg): void
    {
        $this->filesystem->dumpFile($this->fallbackPath($code, $format, $lang), $jpeg);
    }

    /** @return int files removed: cards not read for 90 days (fallback images are kept) */
    public function purge(\DateTimeImmutable $now): int
    {
        $limit = $now->modify(sprintf('-%d days', self::PURGE_AFTER_DAYS))->getTimestamp();
        $removed = 0;
        foreach (glob($this->directory.'/cards/*/*.jpg') ?: [] as $file) {
            if ((int) filemtime($file) < $limit) {
                $this->filesystem->remove($file);
                ++$removed;
            }
        }

        return $removed;
    }

    /**
     * Anonymisation of a licensee (§ 10): every cached card of the attribution goes.
     *
     * @return int files removed
     */
    public function purgeToken(string $token): int
    {
        $files = glob($this->tokenDirectory($token).'/'.$token.'-*.jpg') ?: [];
        $this->filesystem->remove($files);

        return count($files);
    }

    private function read(string $path): ?string
    {
        if (!is_file($path)) {
            return null;
        }
        @touch($path);

        return (string) file_get_contents($path);
    }

    private function cardPath(string $token, MedalCardFormat $format, string $lang, string $origin, string $stamp): string
    {
        return sprintf('%s/%s-%s-%s-%s-%s.jpg', $this->tokenDirectory($token), $token, $format->value, $lang, $origin, $stamp);
    }

    private function tokenDirectory(string $token): string
    {
        return $this->directory.'/cards/'.substr($token, 0, 2);
    }

    private function fallbackPath(string $code, string $format, string $lang): string
    {
        return sprintf('%s/fallback/%s-%s-%s.jpg', $this->directory, basename($code), $format, $lang);
    }
}
