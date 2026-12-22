<?php

namespace App\Tests\Unit\Surclassement;

use App\Surclassement\SurclassementList;
use PHPUnit\Framework\TestCase;

/** PAGE_SURCLASSEMENTS.md § 3 et § 4, critères 1 à 3 : tri, filtres et compteurs de la liste d'une saison. */
final class SurclassementListTest extends TestCase
{
    /** @return list<array<string, mixed>> */
    private static function rows(): array
    {
        $row = static fn (int $licence, string $nom, string $club, string $source, string $statut, string $date): array => [
            'licence' => $licence, 'nom' => $nom, 'prenom' => 'Test', 'codeClub' => '7500', 'club' => $club,
            'source' => $source, 'statut' => $statut, 'date' => $date,
        ];

        return [
            $row(101, 'MARTIN', 'Paris Kayak', 'PCE', 'VAL', '2027-03-01'),
            $row(102, 'DURAND', 'Lyon Kayak', 'KPI', 'DEM', '2027-01-10'),
            $row(103, 'PETIT', 'Paris Kayak', 'KPI', 'REF', '2027-02-01'),
            $row(104, 'LEROY', 'Brest Kayak', 'KPI', 'DEM', '2027-02-15'),
            $row(105, 'MOREAU', 'Lyon Kayak', 'KPI', 'VAL', '2027-04-01'),
        ];
    }

    /** @param list<array<string, mixed>> $rows */
    private static function licences(array $rows): array
    {
        return array_column($rows, 'licence');
    }

    public function testPendingRequestsComeFirstThenTheMostRecentDates(): void
    {
        $list = SurclassementList::build(self::rows());

        self::assertSame([104, 102, 105, 101, 103], self::licences($list['surclassements']));
    }

    public function testStateAndSourceFiltersNarrowTheListButNotTheCounts(): void
    {
        $list = SurclassementList::build(self::rows(), statut: 'VAL', source: 'KPI');

        self::assertSame([105], self::licences($list['surclassements']));
        self::assertSame(['DEM' => 2, 'VAL' => 2, 'REF' => 1], $list['counts']);
    }

    public function testSearchMatchesNameLicenceOrClubWhateverTheCase(): void
    {
        self::assertSame([102], self::licences(SurclassementList::build(self::rows(), search: 'dura')['surclassements']));
        self::assertSame([103], self::licences(SurclassementList::build(self::rows(), search: '103')['surclassements']));
        self::assertSame([102, 105], self::licences(SurclassementList::build(self::rows(), search: ' LYON ')['surclassements']));
    }

    public function testAnEmptyFilterKeepsEverything(): void
    {
        self::assertCount(5, SurclassementList::build(self::rows(), statut: '', source: '', search: '')['surclassements']);
    }
}
