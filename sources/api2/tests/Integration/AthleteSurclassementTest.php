<?php

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;

/**
 * Gestion des surclassements dans KPI (FEATURE_SURCLASSEMENTS_CNA.md § 4, stories 1 à 6) :
 * profils 1 et 2 sur les lignes KPI, profil 1 seul (avec alerte) sur les lignes PCE, profil 3 en consultation.
 * Comptes des fixtures : TSUPER (profil 1), TADMIN (profil 2), TDIV (profil 3).
 */
final class AthleteSurclassementTest extends ApiTestCase
{
    private const MATRIC = 8901;
    private const ENDPOINT = '/admin/athletes/8901/surclassement';
    private const SEASON = '2999';

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->beginWrites();
        // Saison sans catégorie de surclassement proposée : la catégorie est testée par AdminSurclassementCategoriesTest.
        $this->connection->executeStatement('DELETE FROM kp_surclassement_categorie');
        $this->connection->insert('kp_licence', ['Matric' => self::MATRIC, 'Origine' => self::SEASON, 'Nom' => 'SURCL', 'Prenom' => 'Test', 'Sexe' => 'M', 'Naissance' => '2983-05-01']);
    }

    public function testProfile2CreatesAKpiSurclassementWithItsTraceability(): void
    {
        $response = $this->requestAs('TADMIN', 'POST', self::ENDPOINT, ['saison' => self::SEASON, 'statut' => 'DEM'], 201);

        self::assertSame('KPI', $response['surclassement']['source']);
        self::assertSame(
            ['Source' => 'KPI', 'Statut' => 'DEM', 'Cat' => 'CAD', 'Modifie_par' => 'TADMIN', 'Date_decision' => null],
            $this->row(['Source', 'Statut', 'Cat', 'Modifie_par', 'Date_decision']),
            'Cat = catégorie d\'âge du joueur pour la saison (2999 - 2983 = 16 ans)',
        );
        self::assertNotNull($this->connection->fetchOne('SELECT Date_modif FROM kp_surclassement WHERE Matric = ?', [self::MATRIC]));
    }

    public function testASecondSurclassementForTheSamePlayerAndSeasonIsRefusedNamingTheExistingOne(): void
    {
        $this->seed('PCE');

        $response = $this->requestAs('TADMIN', 'POST', self::ENDPOINT, ['saison' => self::SEASON, 'statut' => 'DEM'], 400);

        self::assertSame('ALREADY_EXISTS', $response['code']);
        self::assertStringContainsString('PCE', $response['message']);
    }

    public function testProfile2ChangesTheStateOfAKpiSurclassementAndTheDecisionDateFollows(): void
    {
        $this->seed('KPI', 'DEM');

        $this->requestAs('TADMIN', 'PUT', self::ENDPOINT, ['saison' => self::SEASON, 'statut' => 'VAL']);
        self::assertSame('VAL', $this->row(['Statut'])['Statut']);
        self::assertNotNull($this->row(['Date_decision'])['Date_decision']);

        $this->requestAs('TADMIN', 'PUT', self::ENDPOINT, ['saison' => self::SEASON, 'statut' => 'DEM']);
        self::assertNull($this->row(['Date_decision'])['Date_decision'], 'back to « demandé »: no decision date');
    }

    public function testProfile2DeletesAKpiSurclassement(): void
    {
        $this->seed('KPI');

        $this->requestAs('TADMIN', 'DELETE', self::ENDPOINT . '?saison=' . self::SEASON);

        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM kp_surclassement WHERE Matric = ?', [self::MATRIC]));
    }

    public function testProfile2CannotTouchAPceSurclassement(): void
    {
        $this->seed('PCE');

        $update = $this->requestAs('TADMIN', 'PUT', self::ENDPOINT, ['saison' => self::SEASON, 'statut' => 'REF'], 403);
        $delete = $this->requestAs('TADMIN', 'DELETE', self::ENDPOINT . '?saison=' . self::SEASON, null, 403);

        self::assertSame('PCE_READ_ONLY', $update['code']);
        self::assertSame('PCE_READ_ONLY', $delete['code']);
        self::assertSame(['Statut' => 'VAL', 'Source' => 'PCE'], $this->row(['Statut', 'Source']));
    }

    public function testProfile1MustConfirmTheOverwriteRiskBeforeEditingAPceSurclassement(): void
    {
        $this->seed('PCE');

        $refused = $this->requestAs('TSUPER', 'PUT', self::ENDPOINT, ['saison' => self::SEASON, 'statut' => 'REF'], 409);
        self::assertSame('PCE_OVERWRITE_RISK', $refused['code']);
        self::assertStringContainsString('prochain import', $refused['message']);
        self::assertSame('VAL', $this->row(['Statut'])['Statut']);

        $this->requestAs('TSUPER', 'PUT', self::ENDPOINT, ['saison' => self::SEASON, 'statut' => 'REF', 'confirmOverwriteRisk' => true]);
        self::assertSame(['Statut' => 'REF', 'Source' => 'PCE'], $this->row(['Statut', 'Source']), 'the row stays PCE');
    }

    public function testProfile1MustConfirmTheOverwriteRiskBeforeDeletingAPceSurclassement(): void
    {
        $this->seed('PCE');

        $refused = $this->requestAs('TSUPER', 'DELETE', self::ENDPOINT . '?saison=' . self::SEASON, null, 409);
        self::assertSame('PCE_OVERWRITE_RISK', $refused['code']);

        $this->requestAs('TSUPER', 'DELETE', self::ENDPOINT . '?saison=' . self::SEASON . '&confirmOverwriteRisk=1');
        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM kp_surclassement WHERE Matric = ?', [self::MATRIC]));
    }

    public function testProfile1EditsAKpiSurclassementWithoutAnyAlert(): void
    {
        $this->seed('KPI', 'DEM');

        $this->requestAs('TSUPER', 'PUT', self::ENDPOINT, ['saison' => self::SEASON, 'statut' => 'VAL']);

        self::assertSame('VAL', $this->row(['Statut'])['Statut']);
    }

    public function testProfile3ConsultsButNeverWrites(): void
    {
        $this->seed('KPI');

        $this->requestAs('TDIV', 'POST', '/admin/athletes/8901/surclassement', ['saison' => '2998', 'statut' => 'DEM'], 403);
        $this->requestAs('TDIV', 'PUT', self::ENDPOINT, ['saison' => self::SEASON, 'statut' => 'REF'], 403);
        $this->requestAs('TDIV', 'DELETE', self::ENDPOINT . '?saison=' . self::SEASON, null, 403);

        $detail = $this->requestAs('TDIV', 'GET', '/admin/athletes/8901');
        self::assertSame('KPI', $detail['surclassements'][0]['source']);
        self::assertSame('VAL', $detail['surclassements'][0]['statut']);
        self::assertSame(self::SEASON, $detail['surclassements'][0]['saison']);
    }

    public function testAnInvalidStateOrSeasonIsRefused(): void
    {
        $this->requestAs('TADMIN', 'POST', self::ENDPOINT, ['saison' => self::SEASON, 'statut' => 'XXX'], 400);
        $this->requestAs('TADMIN', 'POST', self::ENDPOINT, ['saison' => 'abc', 'statut' => 'DEM'], 400);
        $this->requestAs('TADMIN', 'POST', '/admin/athletes/9999999/surclassement', ['saison' => self::SEASON, 'statut' => 'DEM'], 404);
    }

    private function seed(string $source, string $status = 'VAL'): void
    {
        $this->connection->insert('kp_surclassement', [
            'Matric' => self::MATRIC, 'Saison' => self::SEASON, 'Cat' => 'CAD', 'Date' => '2999-01-01', 'Source' => $source, 'Statut' => $status,
        ]);
    }

    /**
     * @param list<string> $columns
     *
     * @return array<string, mixed>
     */
    private function row(array $columns): array
    {
        return (array) $this->connection->fetchAssociative(
            sprintf('SELECT %s FROM kp_surclassement WHERE Matric = ? AND Saison = ?', implode(', ', $columns)),
            [self::MATRIC, self::SEASON]
        );
    }
}
