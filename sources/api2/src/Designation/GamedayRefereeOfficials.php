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
     * Libellés des rôles de chaque licence désignée, par ordre de rôle puis de Désignation ; vide si la journée
     * n'existe pas.
     *
     * @return array<int, list<string>> matric => libellés des rôles (niveau de la compétition, langue demandée)
     */
    public function of(int $gamedayId, string $locale): array
    {
        $gameday = $this->repository->gameday($gamedayId);
        if ($gameday === null) {
            return [];
        }

        $effective = EffectiveDesignations::of($gameday, $this->repository->ofSeason($gameday->season));
        $officials = [];
        foreach (self::ROLES as $role) {
            $label = RoleCatalog::get($role)->labelFor($gameday->isNational(), $locale);
            foreach ($effective->holders($role) as $holder) {
                $officials[$holder->matric][] = $label;
            }
        }

        return array_map(static fn (array $labels): array => array_values(array_unique($labels)), $officials);
    }
}
