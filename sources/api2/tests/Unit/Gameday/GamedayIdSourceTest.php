<?php

namespace App\Tests\Unit\Gameday;

use PHPUnit\Framework\TestCase;

/** GID-4 : aucune requête MAX(Id) sur kp_journee hors du générateur (GAMEDAY_ID_GENERATOR.md § 3.2). */
final class GamedayIdSourceTest extends TestCase
{
    public function testOnlyTheGeneratorComputesTheNextGamedayId(): void
    {
        $offenders = [];
        $sources = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/src'));
        foreach ($sources as $file) {
            if ($file->getExtension() !== 'php' || $file->getFilename() === 'GamedayIdGenerator.php') {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            if (preg_match('/MAX\(\s*(?:j\.)?Id\s*\)[^;]{0,80}FROM\s+kp_journee\b/i', $code)) {
                $offenders[] = $file->getFilename();
            }
        }

        self::assertSame([], $offenders, 'Utiliser App\Gameday\GamedayIdGenerator::next() pour numéroter une journée.');
    }

    /** EIS-8 : seul le dossier Gameday connaît le générateur ; les autres créent leurs journées par GamedayCreator. */
    public function testOnlyTheGamedayFolderUsesTheIdGenerator(): void
    {
        $offenders = [];
        $sources = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/src'));
        foreach ($sources as $file) {
            if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), '/src/Gameday/')) {
                continue;
            }
            if (str_contains((string) file_get_contents($file->getPathname()), 'GamedayIdGenerator')) {
                $offenders[] = $file->getFilename();
            }
        }

        self::assertSame([], $offenders, 'Créer une journée avec App\Gameday\GamedayCreator::insertWithNextId().');
    }
}
