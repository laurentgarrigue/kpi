<?php

namespace App\MatchMedals\Card;

/**
 * « One card rendering at a time » (FEATURE_MEDAL_SHARING.md § 11.3): an exclusive lock on a file, shared by the
 * FrankenPHP threads and the console commands; Gotenberg keeps the rest of its queue for the PDFs.
 */
final class MedalCardLock
{
    private const POLL_MICROSECONDS = 50_000;

    /** @var resource|null */
    private $handle;

    public function __construct(private readonly string $file)
    {
    }

    /** Waits for the lock at most this long; false when another rendering still holds it. */
    public function acquire(float $waitSeconds): bool
    {
        $directory = dirname($this->file);
        if (!is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }
        $handle = fopen($this->file, 'c');
        if ($handle === false) {
            return false;
        }
        $deadline = microtime(true) + $waitSeconds;
        do {
            if (flock($handle, LOCK_EX | LOCK_NB)) {
                $this->handle = $handle;

                return true;
            }
            usleep(self::POLL_MICROSECONDS);
        } while (microtime(true) < $deadline);
        fclose($handle);

        return false;
    }

    public function release(): void
    {
        if ($this->handle !== null) {
            flock($this->handle, LOCK_UN);
            fclose($this->handle);
            $this->handle = null;
        }
    }
}
