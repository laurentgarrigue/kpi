<?php

namespace App\Tests\Integration;

/**
 * Liste des surclassements d'une saison (PAGE_SURCLASSEMENTS.md § 4) : consultation pour les profils 1 à 8, aucun accès
 * pour les profils 9 et 10. L'écriture est couverte par AthleteSurclassementTest.
 */
final class AdminSurclassementsTest extends ApiTestCase
{
    private const SEASON = '2999';

    protected function setUp(): void
    {
        parent::setUp();
        $connection = $this->beginWrites();
        $connection->executeStatement('DELETE FROM kp_surclassement WHERE Saison IN (?, ?)', [self::SEASON, '2998']);
        foreach ([[8911, 'PCE', 'VAL', self::SEASON], [8912, 'KPI', 'DEM', self::SEASON], [8913, 'KPI', 'VAL', '2998']] as [$matric, $source, $statut, $season]) {
            $connection->insert('kp_licence', ['Matric' => $matric, 'Origine' => self::SEASON, 'Nom' => 'LISTE' . $matric, 'Prenom' => 'Test', 'Sexe' => 'F', 'Naissance' => '2983-05-01']);
            $connection->insert('kp_surclassement', ['Matric' => $matric, 'Saison' => $season, 'Cat' => 'CAD', 'Date' => '2999-01-15', 'Source' => $source, 'Statut' => $statut]);
        }
    }

    public function testListsEverySurclassementOfTheSeasonOnlyPendingFirstWithCounts(): void
    {
        $response = $this->requestAs('TADMIN', 'GET', '/admin/surclassements?saison=' . self::SEASON);

        self::assertSame([8912, 8911], self::column($response['surclassements'], 'licence'));
        self::assertSame(['DEM' => 1, 'VAL' => 1, 'REF' => 0], $response['counts']);
        $first = $response['surclassements'][0];
        self::assertSame(
            ['LISTE8912', 'F', 'KPI', 'DEM', 'CAD', 'CAD', null],
            [$first['nom'], $first['sexe'], $first['source'], $first['statut'], $first['categorieSaison'], $first['categorieSurclassement'], $first['dateDecision']],
        );
    }

    public function testFiltersByStateAndSource(): void
    {
        $response = $this->requestAs('TADMIN', 'GET', '/admin/surclassements?saison=' . self::SEASON . '&statut=VAL&source=PCE');

        self::assertSame([8911], self::column($response['surclassements'], 'licence'));
    }

    public function testASeasonIsRequired(): void
    {
        self::assertSame('INVALID_SEASON', $this->requestAs('TADMIN', 'GET', '/admin/surclassements', expectedStatus: 400)['code']);
    }

    public function testTheScrutineerProfileHasNoAccess(): void
    {
        $this->requestAs('TSCRUT', 'GET', '/admin/surclassements?saison=' . self::SEASON, expectedStatus: 403);
    }

    public function testTheSurclassementStatisticNoLongerExists(): void
    {
        $filters = $this->requestAs('TADMIN', 'GET', '/admin/stats/filters');

        self::assertStringNotContainsString('ListeSurclassements', json_encode($filters, JSON_THROW_ON_ERROR));
    }
}
