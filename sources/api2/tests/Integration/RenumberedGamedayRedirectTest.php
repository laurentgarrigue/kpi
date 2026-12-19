<?php

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;

/**
 * Anciens Id de journée après la renumérotation de l'option B (GAMEDAY_ID_GENERATOR.md § 5.1) : l'ancien abonnement
 * iCalendar est redirigé en 301 et app3 peut retrouver le nouvel Id. L'ancien Id 2100000001 devient 9201 (publiée).
 */
final class RenumberedGamedayRedirectTest extends ApiTestCase
{
    private const OLD_ID = 2100000001;
    private const NEW_ID = 9201;

    private Connection $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = static::getContainer()->get(Connection::class);
        $this->db->executeStatement('DELETE FROM kp_journee_renumber');
        $this->db->insert('kp_journee_renumber', ['old_id' => self::OLD_ID, 'new_id' => self::NEW_ID]);
    }

    protected function tearDown(): void
    {
        $this->db->executeStatement('DELETE FROM kp_journee_renumber');
        parent::tearDown();
    }

    public function testOldGamedayIcsSubscriptionIsRedirectedPermanentlyToTheNewId(): void
    {
        $this->client->request('GET', '/gameday/' . self::OLD_ID . '.ics');

        $response = $this->client->getResponse();
        self::assertSame(301, $response->getStatusCode());
        self::assertStringEndsWith('/gameday/' . self::NEW_ID . '.ics', (string) $response->headers->get('Location'));
    }

    public function testCurrentGamedayIdOfARenumberedGameday(): void
    {
        self::assertSame(['id' => self::NEW_ID], $this->getJson('/gameday/' . self::OLD_ID . '/current'));
    }

    public function testCurrentGamedayIdIsNotFoundForAnIdThatWasNeverRenumbered(): void
    {
        $this->getJson('/gameday/9201/current', 404);
        $this->getJson('/gameday/999999999/current', 404);
    }

    public function testRegularGamedayIcsIsStillServed(): void
    {
        $this->client->request('GET', '/gameday/' . self::NEW_ID . '.ics');

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
    }
}
