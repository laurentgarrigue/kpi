<?php

namespace App\Tests\Integration;

/**
 * MATCH_ID_RENUMBERING.md § 4 : la feuille imprimée avant la renumérotation porte un ancien Id ; la page Scoring le
 * remplace par l'Id actuel (MID-6).
 */
final class RenumberedMatchEndpointTest extends ApiTestCase
{
    private const ADMIN = 'TADMIN';
    private const OLD_ID = 2000000001;
    private const CURRENT_ID = 9404;

    protected function setUp(): void
    {
        parent::setUp();
        $db = $this->beginWrites();
        $db->executeStatement('DELETE FROM kp_match_renumber');
        $db->insert('kp_match_renumber', ['old_id' => self::OLD_ID, 'new_id' => self::CURRENT_ID]);
    }

    public function testAnOldPrintedIdIsResolvedToTheCurrentOne(): void
    {
        self::assertSame(['id' => self::CURRENT_ID], $this->requestAs(self::ADMIN, 'GET', '/admin/games/' . self::OLD_ID . '/current'));
    }

    public function testACurrentIdIsResolvedToItself(): void
    {
        self::assertSame(['id' => self::CURRENT_ID], $this->requestAs(self::ADMIN, 'GET', '/admin/games/' . self::CURRENT_ID . '/current'));
    }

    public function testAnUnknownIdResolvesToNull(): void
    {
        self::assertSame(['id' => null], $this->requestAs(self::ADMIN, 'GET', '/admin/games/1999999999/current'));
    }

    public function testResolutionNeedsALogin(): void
    {
        $this->client->request('GET', '/admin/games/' . self::OLD_ID . '/current');

        self::assertSame(401, $this->client->getResponse()->getStatusCode());
    }
}
