<?php

namespace App\Designation;

/**
 * Officiels d'arbitrage désignés sur une journée (PAGE_MATCHS.md § 7.2, ARB-POOL-01 à 04) : les titulaires effectifs
 * (D9) des rôles qui rejoignent le « Pool Arbitres » de l'autocomplétion des arbitres de ses matchs.
 */
final class GamedayRefereeOfficials
{
    /** Rôles proposés dans le pool, dans leur ordre d'affichage. */
    public const ROLES = ['JUGE_ARBITRE', 'CHEF_CONTROLE', 'ARBITRE_NJ'];

    public function __construct(private readonly DesignationRepository $repository)
    {
    }

    /**
     * Licences désignées, sans doublon, par ordre de rôle puis de Désignation ; vide si la journée n'existe pas.
     *
     * @return list<int>
     */
    public function of(int $gamedayId): array
    {
        $gameday = $this->repository->gameday($gamedayId);
        if ($gameday === null) {
            return [];
        }

        $effective = EffectiveDesignations::of($gameday, $this->repository->ofSeason($gameday->season));
        $matrics = [];
        foreach (self::ROLES as $role) {
            foreach ($effective->holders($role) as $holder) {
                $matrics[] = $holder->matric;
            }
        }

        return array_values(array_unique($matrics));
    }
}
