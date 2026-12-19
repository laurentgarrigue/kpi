<?php

namespace App\Designation;

/**
 * Libellés « NOM Prénom (licence) » de tous les titulaires effectifs (D9) d'un rôle sur une liste de journées
 * (PAGE_JOURNEES_PHASES.md § 3.3 bis, GDY-OFF-01) : la colonne legacy n'en recopie que le premier.
 */
final class GamedayRoleLabels
{
    public function __construct(private readonly DesignationRepository $repository)
    {
    }

    /**
     * @param list<array{id: int, season: string, competition: string}> $gamedays
     *
     * @return array<int, list<string>> par journée, dans l'ordre de Désignation ; journées sans titulaire absentes
     */
    public function of(string $role, array $gamedays): array
    {
        if ($gamedays === []) {
            return [];
        }

        $eventIds = $this->repository->eventIdsOfGamedays(array_column($gamedays, 'id'));
        $designationsBySeason = [];
        $matricsByGameday = [];
        foreach ($gamedays as $gameday) {
            $designationsBySeason[$gameday['season']] ??= $this->repository->ofSeason($gameday['season'], $role);
            $scope = new GamedayScope($gameday['id'], $gameday['season'], $gameday['competition'], $eventIds[$gameday['id']] ?? []);
            $holders = EffectiveDesignations::of($scope, $designationsBySeason[$gameday['season']])->holders($role);
            if ($holders !== []) {
                $matricsByGameday[$gameday['id']] = array_map(static fn (Designation $holder): int => $holder->matric, $holders);
            }
        }
        if ($matricsByGameday === []) {
            return [];
        }

        $labels = $this->repository->personLabels(array_values(array_unique(array_merge(...array_values($matricsByGameday)))));

        return array_map(
            static fn (array $matrics): array => array_map(
                static fn (int $matric): string => $labels[$matric] ?? LegacyGamedayColumns::personLabel($matric, null, null),
                $matrics,
            ),
            $matricsByGameday,
        );
    }
}
