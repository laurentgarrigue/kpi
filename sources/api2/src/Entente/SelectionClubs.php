<?php

namespace App\Entente;

use Doctrine\DBAL\Connection;

/**
 * Pseudo-clubs of the regional (CR) and departmental (CD) selections: a structure code, or a club named after one.
 * Their teams gather players of several clubs by nature.
 */
final class SelectionClubs
{
    private const CODE_PATTERN = '/^CR\d|CD$/';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function contains(string $clubCode): bool
    {
        return self::isSelection($clubCode, $this->structureCodes());
    }

    /** @return array<string|int, int> codes of the CR and CD, as keys */
    public function structureCodes(): array
    {
        return array_flip($this->connection->fetchFirstColumn('SELECT Code FROM kp_cr UNION SELECT Code FROM kp_cd'));
    }

    /** @param array<string|int, int> $structureCodes see {@see structureCodes()}, read once for many clubs */
    public static function isSelection(string $clubCode, array $structureCodes): bool
    {
        return isset($structureCodes[$clubCode]) || preg_match(self::CODE_PATTERN, $clubCode) === 1;
    }
}
