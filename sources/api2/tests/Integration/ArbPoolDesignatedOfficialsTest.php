<?php

namespace App\Tests\Integration;

/**
 * Officiels d'arbitrage désignés dans le groupe « Pool Arbitres » de l'autocomplétion des arbitres (PAGE_MATCHS.md
 * § 7.2, ARB-POOL-01 à 04). Fixtures « désignations » : NDES 2998 (nationale), journées 9801 et 9802 dans
 * l'événement 9801 ; licenciés 9812 DESIGNE Arbitre (C002), 9813 DESIGNE Sansclub (sans club),
 * 9814 DESIGNE Profilsept (C003) ; 9514 SCRUT Arbitre (C001, NAT-B), membre actif du groupe POOL « France ».
 */
final class ArbPoolDesignatedOfficialsTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->beginWrites();
    }

    public function testArbPool01DesignatedRefereeOfficialsOfTheGamedayAreInThePool(): void
    {
        $this->designate('JUGE_ARBITRE', 'JOURNEE', '9801', 9812);
        $this->designate('CHEF_CONTROLE', 'JOURNEE', '9801', 9813);
        $this->designate('ARBITRE_NJ', 'JOURNEE', '9801', 9814);

        $pool = $this->pool(9801, 'DESIGNE');

        self::assertSame(['9812', '9813', '9814'], array_column($pool, 'matric'));
        self::assertSame(['pool'], array_values(array_unique(array_column($pool, 'type'))));
        self::assertSame(['Pool'], array_values(array_unique(array_column($pool, 'libelle'))));
        self::assertSame('DESIGNE Arbitre (Pool)', $pool[0]['value']);
        self::assertSame('DESIGNE Sansclub (Pool)', $pool[1]['value']);
    }

    public function testArbPool01TheSearchFiltersDesignatedOfficialsByLicence(): void
    {
        $this->designate('JUGE_ARBITRE', 'JOURNEE', '9801', 9812);
        $this->designate('ARBITRE_NJ', 'JOURNEE', '9801', 9814);

        self::assertSame(['9814'], array_column($this->pool(9801, '9814'), 'matric'));
    }

    public function testArbPool02TheLabelShowsEveryRoleOfAPersonListedOnce(): void
    {
        $this->designate('JUGE_ARBITRE', 'JOURNEE', '9801', 9812);
        $this->designate('ARBITRE_NJ', 'JOURNEE', '9801', 9812);

        $pool = $this->pool(9801, 'DESIGNE');

        self::assertCount(1, $pool);
        self::assertSame('DESIGNE Arbitre (Pool) — Juge arbitre / Arbitre non-joueur', $pool[0]['label']);
        self::assertSame('DESIGNE Arbitre (Pool) — Referee Manager / Non-playing Referee', $this->pool(9801, 'DESIGNE', 'en')[0]['label']);
    }

    public function testArbPool03AnEventDesignationCoversEachOfItsGamedaysOnly(): void
    {
        $this->designate('JUGE_ARBITRE', 'EVENEMENT', '9801', 9812);
        $this->designate('ARBITRE_NJ', 'JOURNEE', '9802', 9814);

        self::assertSame(['9812'], array_column($this->pool(9801, 'DESIGNE'), 'matric'));
        self::assertSame(['9812', '9814'], array_column($this->pool(9802, 'DESIGNE'), 'matric'));
    }

    public function testArbPool03OtherRolesAddNobody(): void
    {
        $this->designate('R1', 'JOURNEE', '9801', 9812);

        // 9811 est délégué CNA de l'événement 9801 (fixtures) : rôle hors pool lui aussi.
        self::assertSame([], $this->pool(9801, 'DESIGNE'));
    }

    public function testArbPool04ADesignatedPoolMemberIsListedOnceAsADesignatedOfficial(): void
    {
        $this->designate('ARBITRE_NJ', 'JOURNEE', '9801', 9514);

        $pool = array_values(array_filter($this->pool(9801, 'SCRUT'), static fn (array $item): bool => $item['matric'] === '9514'));

        self::assertCount(1, $pool);
        self::assertSame('SCRUT Arbitre (Pool) NAT-B — Arbitre non-joueur', $pool[0]['label']);
        self::assertSame('SCRUT Arbitre (Pool) NAT-B', $pool[0]['value']);
    }

    private function designate(string $role, string $scopeType, string $scopeId, int $matric): void
    {
        $this->requestAs('TADMIN', 'POST', '/admin/designations', [
            'season' => '2998', 'role' => $role, 'scopeType' => $scopeType, 'scopeId' => $scopeId, 'matric' => $matric,
        ], 201);
    }

    /**
     * Entrées du groupe « Pool Arbitres », entre son séparateur et le suivant.
     *
     * @return list<array<string, mixed>>
     */
    private function pool(int $gamedayId, string $query, string $lang = 'fr'): array
    {
        $results = $this->requestAs('TADMIN', 'GET', '/admin/games/autocomplete/referees?' . http_build_query(['q' => $query, 'journeeId' => $gamedayId, 'lang' => $lang]));

        $pool = [];
        $separators = 0;
        foreach ($results as $item) {
            if ($item['type'] === 'separator') {
                ++$separators;
                continue;
            }
            if ($separators === 3) {
                $pool[] = $item;
            }
        }

        return $pool;
    }
}
