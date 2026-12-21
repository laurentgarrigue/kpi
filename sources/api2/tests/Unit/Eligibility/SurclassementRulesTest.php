<?php

namespace App\Tests\Unit\Eligibility;

use App\Eligibility\SurclassementRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Catalogue des surclassements (FEATURE_SURCLASSEMENTS_CNA.md § 2) : quand une demande à la CNA est nécessaire.
 * Les valeurs attendues viennent du tableau du règlement 2027-2030, pas du code.
 */
final class SurclassementRulesTest extends TestCase
{
    /** @return iterable<string, array{string, int, bool}> compétition, âge, demande nécessaire (saison 2027) */
    public static function rule2027(): iterable
    {
        // U18 : 14 et 15 ans
        yield 'N18 14 ans' => ['N18', 14, true];
        yield 'N18 15 ans' => ['N18', 15, true];
        yield 'N18 16 ans' => ['N18', 16, false];
        yield 'N18 18 ans' => ['N18', 18, false];
        // CFD : 15 et 16 ans
        yield 'CFD 14 ans' => ['CFD', 14, false];
        yield 'CFD 15 ans' => ['CFD', 15, true];
        yield 'CFD 16 ans' => ['CFD', 16, true];
        yield 'CFD 17 ans' => ['CFD', 17, false];
        // U21H, U21D : 16 ans, puis 17 à 21 sans démarche
        yield 'N21H 15 ans' => ['N21H', 15, false];
        yield 'N21H 16 ans' => ['N21H', 16, true];
        yield 'N21H 17 ans' => ['N21H', 17, false];
        yield 'N21H 21 ans' => ['N21H', 21, false];
        yield 'N21D 16 ans' => ['N21D', 16, true];
        yield 'N21D 17 ans' => ['N21D', 17, false];
        // Nationales seniors : 16 ans
        yield 'N1H 16 ans' => ['N1H', 16, true];
        yield 'N1H 17 ans' => ['N1H', 17, false];
        yield 'N1D 16 ans' => ['N1D', 16, true];
        yield 'N2 16 ans' => ['N2', 16, true];
        yield 'N2D 16 ans' => ['N2D', 16, true];
        yield 'N3 16 ans' => ['N3', 16, true];
        yield 'CFM 16 ans' => ['CFM', 16, true];
        yield 'CFM 17 ans' => ['CFM', 17, false];
        // Plus de demande pour les vétérans
        yield 'N2 45 ans' => ['N2', 45, false];
        yield 'N2 62 ans' => ['N2', 62, false];
        yield 'CFD 62 ans' => ['CFD', 62, false];
        // Jeunes : pas de surclassement dans ces compétitions
        yield 'N15 14 ans' => ['N15', 14, false];
        yield 'CF15 15 ans' => ['CF15', 15, false];
    }

    #[DataProvider('rule2027')]
    public function testRule2027(string $competition, int $age, bool $expected): void
    {
        self::assertSame($expected, SurclassementRules::requiresRequest('2027', $competition, $age, null));
    }

    public function testUnknownAgeInACoveredCompetitionStillRequiresARequest(): void
    {
        self::assertTrue(SurclassementRules::requiresRequest('2027', 'N1H', null, null));
        self::assertFalse(SurclassementRules::requiresRequest('2027', 'N15', null, null));
    }

    public function testRule2027AppliesFromLaterSeasons(): void
    {
        self::assertTrue(SurclassementRules::requiresRequest('2028', 'N18', 15, null));
    }

    public function testCfhIsNoLongerACoveredCodeFrom2027(): void
    {
        self::assertFalse(SurclassementRules::requiresRequest('2027', 'CFH', 16, null));
    }

    /** @return iterable<string, array{string, ?string, bool}> compétition, catégorie d'âge, demande nécessaire (saison 2026) */
    public static function ruleUntil2026(): iterable
    {
        yield 'N1H jeune' => ['N1H', 'CAD', true];
        yield 'N1H sénior' => ['N1H', 'SEN', false];
        yield 'N1H V4 exempté' => ['N1H', 'V4', false];
        yield 'N1H V5 concerné' => ['N1H', 'V5', true];
        yield 'CFH jeune' => ['CFH', 'CAD', true];
        yield 'compétition non listée' => ['N15', 'CAD', false];
        yield 'catégorie inconnue en compétition listée' => ['N1H', null, true];
    }

    #[DataProvider('ruleUntil2026')]
    public function testRuleUntil2026IsUnchanged(string $competition, ?string $categ, bool $expected): void
    {
        self::assertSame($expected, SurclassementRules::requiresRequest('2026', $competition, null, $categ));
    }
}
