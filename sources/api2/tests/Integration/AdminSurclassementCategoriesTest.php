<?php

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;

/**
 * Liste administrable des catégories de surclassement et choix d'une catégorie sur une demande
 * (PAGE_SURCLASSEMENTS.md § 6, critères 11 à 15). La catégorie est informative.
 */
final class AdminSurclassementCategoriesTest extends ApiTestCase
{
    private const LIST_URI = '/admin/surclassements/categories';
    private const ATHLETE_URI = '/admin/athletes/8921/surclassement';
    private const SEASON = '2999';

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->beginWrites();
        $this->connection->executeStatement('DELETE FROM kp_surclassement_categorie');
        $this->connection->insert('kp_licence', ['Matric' => 8921, 'Origine' => self::SEASON, 'Nom' => 'CATEG', 'Prenom' => 'Test', 'Sexe' => 'F', 'Naissance' => '2984-05-01']);
    }

    private function category(string $label, string $from = '2027', int $active = 1): int
    {
        $this->connection->insert('kp_surclassement_categorie', ['Libelle' => $label, 'Saison_debut' => $from, 'Active' => $active]);

        return (int) $this->connection->lastInsertId();
    }

    public function testASeasonOffersTheActiveCategoriesAlreadyStarted(): void
    {
        $this->category('U15 → U18');
        $this->category('Ancienne', '2027', 0);
        $this->category('Future', '3000');

        $offered = $this->requestAs('TADMIN', 'GET', self::LIST_URI . '?saison=' . self::SEASON);
        $all = $this->requestAs('TSUPER', 'GET', self::LIST_URI);

        self::assertSame(['U15 → U18'], self::column($offered['categories'], 'libelle'));
        self::assertCount(3, $all['categories']);
        self::assertSame([], $this->requestAs('TADMIN', 'GET', self::LIST_URI . '?saison=2026')['categories']);
    }

    public function testACategoryIsRequiredAndCheckedWhenTheSeasonOffersSome(): void
    {
        $inactive = $this->category('Ancienne', '2027', 0);
        $this->category('U15 → U18');

        $missing = $this->requestAs('TADMIN', 'POST', self::ATHLETE_URI, ['saison' => self::SEASON, 'statut' => 'DEM'], 400);
        $wrong = $this->requestAs('TADMIN', 'POST', self::ATHLETE_URI, ['saison' => self::SEASON, 'statut' => 'DEM', 'categorieId' => $inactive], 400);

        self::assertSame('INVALID_CATEGORY', $missing['code']);
        self::assertSame('INVALID_CATEGORY', $wrong['code']);
    }

    public function testTheCategoryIsStoredShownCanChangeAndIsKeptWhenNotSent(): void
    {
        $u18 = $this->category('U15 → U18');
        $senior = $this->category('U15 → SeniorD');

        $created = $this->requestAs('TADMIN', 'POST', self::ATHLETE_URI, ['saison' => self::SEASON, 'statut' => 'DEM', 'categorieId' => $u18], 201);
        self::assertSame([$u18, 'U15 → U18'], [$created['surclassement']['categorieId'], $created['surclassement']['categorie']]);

        $this->requestAs('TADMIN', 'PUT', self::ATHLETE_URI, ['saison' => self::SEASON, 'statut' => 'DEM', 'categorieId' => $senior]);
        $validated = $this->requestAs('TADMIN', 'PUT', self::ATHLETE_URI, ['saison' => self::SEASON, 'statut' => 'VAL']);

        self::assertSame('U15 → SeniorD', $validated['surclassement']['categorie'], 'kept when not sent');
        $listed = $this->requestAs('TADMIN', 'GET', '/admin/surclassements?saison=' . self::SEASON . '&q=categ')['surclassements'][0];
        self::assertSame([$senior, 'U15 → SeniorD'], [$listed['categorieId'], $listed['categorieSurclassement']]);
        $athlete = $this->requestAs('TADMIN', 'GET', '/admin/athletes/8921');
        self::assertSame('U15 → SeniorD', $athlete['surclassements'][0]['categorie']);
    }

    public function testProfile1AddsRenamesDisablesAndDeletesACategory(): void
    {
        $created = $this->requestAs('TSUPER', 'POST', self::LIST_URI, ['libelle' => 'U16 → U21', 'saisonDebut' => '2028'], 201);
        $uri = self::LIST_URI . '/' . $created['id'];

        $this->requestAs('TSUPER', 'PUT', $uri, ['libelle' => 'U16 → U21H', 'saisonDebut' => '2027', 'active' => false]);
        self::assertSame(
            ['U16 → U21H', '2027', 0],
            array_values($this->connection->fetchNumeric('SELECT Libelle, Saison_debut, Active FROM kp_surclassement_categorie WHERE Id = ?', [$created['id']])),
        );

        $this->requestAs('TSUPER', 'DELETE', $uri);
        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM kp_surclassement_categorie WHERE Id = ?', [$created['id']]));
    }

    public function testInvalidDuplicateOrUsedCategoriesAreRefused(): void
    {
        $used = $this->category('U15 → U18');
        $this->connection->insert('kp_surclassement', ['Matric' => 8921, 'Saison' => self::SEASON, 'Cat' => 'CAD', 'Date' => '2999-01-01', 'Categorie_id' => $used]);

        self::assertSame('INVALID_CATEGORY', $this->requestAs('TSUPER', 'POST', self::LIST_URI, ['libelle' => ' ', 'saisonDebut' => '2027'], 400)['code']);
        self::assertSame('ALREADY_EXISTS', $this->requestAs('TSUPER', 'POST', self::LIST_URI, ['libelle' => 'U15 → U18', 'saisonDebut' => '2027'], 400)['code']);
        self::assertSame('CATEGORY_IN_USE', $this->requestAs('TSUPER', 'DELETE', self::LIST_URI . '/' . $used, null, 409)['code']);
        $this->requestAs('TSUPER', 'PUT', self::LIST_URI . '/999999', ['libelle' => 'X', 'saisonDebut' => '2027'], 404);
        $this->requestAs('TSUPER', 'DELETE', self::LIST_URI . '/999999', null, 404);
    }

    public function testOnlyProfile1AdministersTheList(): void
    {
        $id = $this->category('U15 → U18');

        $this->requestAs('TADMIN', 'POST', self::LIST_URI, ['libelle' => 'X', 'saisonDebut' => '2027'], 403);
        $this->requestAs('TADMIN', 'PUT', self::LIST_URI . '/' . $id, ['libelle' => 'X', 'saisonDebut' => '2027'], 403);
        $this->requestAs('TADMIN', 'DELETE', self::LIST_URI . '/' . $id, null, 403);
        $this->requestAs('TSCORE', 'GET', self::LIST_URI, expectedStatus: 403);
    }
}
