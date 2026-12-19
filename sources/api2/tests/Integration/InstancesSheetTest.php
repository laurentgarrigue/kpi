<?php

namespace App\Tests\Integration;

use App\Tests\Support\FakeGotenbergClient;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Feuille d'instances (`instances`, PDF_GOTENBERG.md § 7.2, INST-01 à 04). Fixtures : journée 9271 (SCA 2997) avec
 * colonnes legacy saisies (R1 « ORGA Test », délégué « DELEGUE Test (9514) », chef arbitre « CHEF Arbitre ») et sans
 * Désignation ; journée 9801 (NDES 2998) dont le délégué CNA 9811 DESIGNE Délégué est désigné sur l'événement 9801.
 * Le jury suit AppealJuryRules (FEATURE_EVENT_NATURE.md NAT-08, NAT-09) : SCA est régionale, NDES nationale.
 */
final class InstancesSheetTest extends ApiTestCase
{
    private const SHEET_9271 = '/admin/pdf/instances?season=2997&competition=SCA&gameday=9271';
    private const JURY_9801 = '/admin/pdf/instances/appeal-jury?season=2998&competition=NDES&gameday=9801';

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->beginWrites();
    }

    public function testInst01TheCompetitionCommitteeHasAJugeArbitre(): void
    {
        $this->get('TADMIN', self::SHEET_9271);
        self::assertStringContainsString('<th>Juge arbitre</th><td>CHEF Arbitre</td>', $this->html());
        self::assertStringNotContainsString('Chef des arbitres', $this->html());

        $this->get('TADMIN', self::SHEET_9271 . '&lang=en');
        self::assertStringContainsString('<th>Referee manager</th>', $this->html());
    }

    public function testInst02WithoutDesignationsTheJuryComesFromTheLegacyColumns(): void
    {
        $this->connection->executeStatement("UPDATE kp_journee SET Rep_athletes = 'REP Saisi' WHERE Id = 9271");

        $jury = $this->get('TADMIN', '/admin/pdf/instances/appeal-jury?season=2997&competition=SCA&gameday=9271')['jury'];

        self::assertSame([
            ['role' => "Président de la Commission régionale de l'activité ou son représentant", 'name' => 'DELEGUE Test'],
            ['role' => "Responsable de l'organisation ou son représentant (non compétiteur)", 'name' => 'ORGA Test'],
            ['role' => "Représentant des chefs d'équipe, entraîneurs ou compétiteurs", 'name' => 'REP Saisi'],
            ['role' => "Membre du jury d'appel", 'name' => ''],
        ], $jury);
    }

    public function testInst02TheDesignationsComeFirst(): void
    {
        $this->connection->executeStatement("UPDATE kp_journee SET Rep_athletes = 'ANCIEN Rep' WHERE Id = 9801");
        $this->designate(['role' => 'REP_EQUIPES', 'scopeType' => 'JOURNEE', 'scopeId' => '9801', 'matric' => 9813]);
        $this->designate(['role' => 'R1', 'scopeType' => 'EVENEMENT', 'scopeId' => '9801', 'matric' => 9812]);
        $this->designate(['role' => 'JURY_APPEL', 'scopeType' => 'JOURNEE', 'scopeId' => '9801', 'matric' => 9814, 'quality' => 'Représentant FFCK']);

        self::assertSame([
            ['role' => "Président de la Commission nationale d'activité ou son représentant", 'name' => 'DESIGNE Délégué'],
            ['role' => "Responsable de l'organisation ou son représentant (non compétiteur)", 'name' => 'DESIGNE Arbitre'],
            ['role' => "Représentant des chefs d'équipe, entraîneurs ou compétiteurs", 'name' => 'DESIGNE Sansclub'],
            ['role' => 'Représentant FFCK', 'name' => 'DESIGNE Profilsept'],
        ], $this->get('TADMIN', self::JURY_9801)['jury']);

        $this->get('TADMIN', '/admin/pdf/instances?season=2998&competition=NDES&gameday=9801');
        self::assertStringContainsString("<th>Représentant des chefs d'équipe, entraîneurs ou compétiteurs</th><td>DESIGNE Sansclub</td>", $this->html());
        self::assertStringContainsString('<th>Représentant FFCK</th><td>DESIGNE Profilsept</td>', $this->html());
    }

    public function testNat08AtTheFrenchChampionshipsTheJuryHasFourMembersFromTheAppealJuryDesignations(): void
    {
        $this->connection->executeStatement("UPDATE kp_evenement SET nature = 'FRENCH_CHAMPIONSHIP' WHERE Id = 9801");
        $this->designate(['role' => 'JURY_APPEL', 'scopeType' => 'JOURNEE', 'scopeId' => '9801', 'matric' => 9814, 'quality' => 'Représentant FFCK']);
        $this->designate(['role' => 'JURY_APPEL', 'scopeType' => 'JOURNEE', 'scopeId' => '9801', 'matric' => 9813]);

        self::assertSame([
            ['role' => 'Membre du Bureau exécutif ou son représentant', 'name' => 'DESIGNE Profilsept'],
            ['role' => "Président du comité régional d'accueil ou son représentant", 'name' => 'DESIGNE Sansclub'],
            ['role' => 'Membre du Conseil fédéral ou son représentant nommé par le Président du Conseil fédéral', 'name' => ''],
            ['role' => "Président de la Commission nationale d'activité ou son représentant", 'name' => ''],
        ], $this->get('TADMIN', self::JURY_9801)['jury']);
        self::assertSame('Executive Board member or representative', $this->get('TADMIN', self::JURY_9801 . '&lang=en')['jury'][0]['role']);
    }

    public function testNat09AnotherNationalFinalKeepsTheJuryOfItsLevel(): void
    {
        $this->connection->executeStatement("UPDATE kp_evenement SET nature = 'FINAL_MULTI' WHERE Id = 9801");

        $jury = $this->get('TADMIN', self::JURY_9801)['jury'];

        self::assertSame("Président de la Commission nationale d'activité ou son représentant", $jury[0]['role']);
        self::assertSame('DESIGNE Délégué', $jury[0]['name']);
    }

    public function testInst03TheJuryHasTheRightsOfTheDocument(): void
    {
        $this->get('TDIV', '/admin/pdf/instances/appeal-jury?season=2997&competition=SCA&gameday=9271');
        $this->get('TDIV', '/admin/pdf/instances/appeal-jury?season=2997&competition=SCA&gameday=9271', Response::HTTP_FORBIDDEN, mandate: 9702);
        $this->get('TSCRUTA', '/admin/pdf/instances/appeal-jury?season=2997&competition=SCA&gameday=9271', Response::HTTP_FORBIDDEN);
        $this->get('TADMIN', '/admin/pdf/instances/appeal-jury?season=2997&competition=SCA&gameday=9272', Response::HTTP_NOT_FOUND);
        $this->get('TADMIN', '/admin/pdf/instances/appeal-jury?season=2997&competition=SCA', Response::HTTP_BAD_REQUEST);
        self::assertSame('Representative of team leaders, coaches or competitors', $this->get('TADMIN', self::JURY_9801 . '&lang=en')['jury'][2]['role']);
    }

    public function testInst04TheJuryGivenInTheQueryReplacesTheProposedOne(): void
    {
        $this->get('TADMIN', self::SHEET_9271 . '&' . http_build_query([
            'jury1_role' => 'Membre du Bureau exécutif', 'jury1_name' => 'MARTIN Élodie',
            'jury2_role' => 'Président du CRCK d\'accueil', 'jury2_name' => '',
            'jury3_role' => '', 'jury3_name' => '',
            'jury4_role' => 'Président de la CNA', 'jury4_name' => 'DURAND Paul',
        ]));

        $html = $this->html();
        self::assertStringContainsString('<th>Membre du Bureau exécutif</th><td>MARTIN Élodie</td>', $html);
        self::assertStringContainsString("<th>Président du CRCK d'accueil</th><td></td>", $html, 'a role without a name is filled on site');
        self::assertStringContainsString('<th>Président de la CNA</th><td>DURAND Paul</td>', $html);
        self::assertStringNotContainsString('Commission régionale', $html, 'the proposed jury is replaced');
        self::assertSame(3, substr_count(explode("Jury d'appel", $html)[1], '<tr>'), 'the empty line is not printed');
    }

    public function testInst04AMalformedJuryValueIsRefused(): void
    {
        $this->get('TADMIN', self::SHEET_9271 . '&jury1_name=' . str_repeat('x', 81), Response::HTTP_BAD_REQUEST);
        $this->get('TADMIN', self::SHEET_9271 . '&jury1_name=' . rawurlencode("A\nB"), Response::HTTP_BAD_REQUEST);
        $this->get('TADMIN', self::SHEET_9271 . '&jury5_name=X', Response::HTTP_BAD_REQUEST);
    }

    public function testInst04TheJuryTravelsThroughTheSignedLink(): void
    {
        $link = $this->requestAs('TADMIN', 'POST', '/admin/pdf/instances/link', [
            'season' => '2997', 'competition' => 'SCA', 'gameday' => '9271', 'jury1_role' => 'Président', 'jury1_name' => 'MARTIN Élodie',
        ]);
        $url = (string) parse_url($link['url'], PHP_URL_PATH) . '?' . parse_url($link['url'], PHP_URL_QUERY);
        $this->client->request('GET', (string) preg_replace('#^/api2#', '', $url));

        self::assertSame(Response::HTTP_OK, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
        self::assertStringContainsString('<th>Président</th><td>MARTIN Élodie</td>', $this->html());
    }

    /** @param array<string, mixed> $body */
    private function designate(array $body): void
    {
        $this->requestAs('TADMIN', 'POST', '/admin/designations', $body + ['season' => '2998'], 201);
    }

    /** @return array<mixed> decoded JSON, or an empty array for a PDF */
    private function get(string $userCode, string $uri, int $expectedStatus = Response::HTTP_OK, ?int $mandate = null): array
    {
        $server = ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenFor($userCode)];
        if ($mandate !== null) {
            $server['HTTP_X_ACTIVE_MANDATE'] = (string) $mandate;
        }
        $this->client->request('GET', $uri, server: $server);
        $response = $this->client->getResponse();
        self::assertSame($expectedStatus, $response->getStatusCode(), $uri . ' ' . substr((string) $response->getContent(), 0, 300));

        return str_contains((string) $response->headers->get('Content-Type'), 'json') ? (array) json_decode((string) $response->getContent(), true) : [];
    }

    /** HTML sent to Gotenberg, entities decoded. */
    private function html(): string
    {
        return html_entity_decode((string) static::getContainer()->get(FakeGotenbergClient::class)->html, ENT_QUOTES);
    }
}
