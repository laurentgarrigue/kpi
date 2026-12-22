<?php

namespace App\Surclassement;

use App\Eligibility\SurclassementRules;

/**
 * Liste des surclassements d'une saison (PAGE_SURCLASSEMENTS.md § 3) : demandes en attente d'abord, puis les dates les
 * plus récentes ; les compteurs par état portent sur toute la saison, quels que soient les filtres.
 */
final class SurclassementList
{
    private const SEARCHED_COLUMNS = ['licence', 'nom', 'prenom', 'codeClub', 'club'];

    /**
     * @param list<array<string, mixed>> $rows every surclassement of the season
     *
     * @return array{surclassements: list<array<string, mixed>>, counts: array<string, int>}
     */
    public static function build(array $rows, string $statut = '', string $source = '', string $search = ''): array
    {
        $counts = array_fill_keys(SurclassementRules::STATUSES, 0);
        foreach ($rows as $row) {
            ++$counts[$row['statut']];
        }

        $needle = mb_strtolower(trim($search));
        $shown = array_values(array_filter($rows, static fn (array $row): bool => ($statut === '' || $row['statut'] === $statut)
            && ($source === '' || $row['source'] === $source)
            && ($needle === '' || self::matches($row, $needle))));
        usort($shown, self::compare(...));

        return ['surclassements' => $shown, 'counts' => $counts];
    }

    /** @param array<string, mixed> $row */
    private static function matches(array $row, string $needle): bool
    {
        foreach (self::SEARCHED_COLUMNS as $column) {
            if (str_contains(mb_strtolower((string) $row[$column]), $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private static function compare(array $a, array $b): int
    {
        $isDecided = static fn (array $row): int => (int) ($row['statut'] !== SurclassementRules::STATUS_REQUESTED);

        return [$isDecided($a), $b['date'], $a['nom'], $a['prenom']] <=> [$isDecided($b), $a['date'], $b['nom'], $b['prenom']];
    }
}
