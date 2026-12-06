<?php

namespace App\Event;

use App\ClubRanking\ClubRankingRepository;
use App\ClubRanking\Data\Competition;
use App\ClubRanking\Model\Scale;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Nature confirmée, proposée et effective des événements (FEATURE_EVENT_NATURE.md N3, N5) : la proposition lit les
 * journées de l'événement, leur compétition (section du groupe) et l'échelle du classement des clubs de la saison
 * (périmètre national, compétitions finales des catégories), puis applique EventNatureRules de cette saison.
 */
final class EventNatures
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ClubRankingRepository $clubRanking,
    ) {
    }

    /**
     * @param list<int> $eventIds
     *
     * @return array<int, EventNatureView> par id d'événement, pour chaque id demandé
     */
    public function of(array $eventIds): array
    {
        if ($eventIds === []) {
            return [];
        }
        $confirmed = $this->connection->fetchAllKeyValue(
            'SELECT Id, nature FROM kp_evenement WHERE Id IN (?)',
            [$eventIds],
            [ArrayParameterType::INTEGER],
        );
        $competitions = $this->competitionsByEvent($eventIds);
        $scales = [];

        $views = [];
        foreach ($eventIds as $id) {
            $proposed = null;
            if (isset($competitions[$id])) {
                $season = max(array_keys($competitions[$id]));
                $proposed = EventNatureRules::forSeason((string) $season)->propose($this->eventCompetitions($competitions[$id], $scales));
            }
            $views[$id] = new EventNatureView(EventNature::tryFrom((string) ($confirmed[$id] ?? '')), $proposed);
        }

        return $views;
    }

    public function ofEvent(int $eventId): EventNatureView
    {
        return $this->of([$eventId])[$eventId];
    }

    /**
     * @param list<int> $eventIds
     *
     * @return array<int, array<string, array<string, int>>> section du groupe par code de compétition, par saison, par événement
     */
    private function competitionsByEvent(array $eventIds): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT DISTINCT ej.Id_evenement, j.Code_saison, j.Code_competition, g.section
             FROM kp_evenement_journee ej
             JOIN kp_journee j ON j.Id = ej.Id_journee
             LEFT JOIN kp_competition c ON c.Code = j.Code_competition AND c.Code_saison = j.Code_saison
             LEFT JOIN kp_groupe g ON g.Groupe = c.Code_ref
             WHERE ej.Id_evenement IN (?)',
            [$eventIds],
            [ArrayParameterType::INTEGER],
        );
        $competitions = [];
        foreach ($rows as $row) {
            $competitions[(int) $row['Id_evenement']][(string) $row['Code_saison']][(string) $row['Code_competition']] = (int) ($row['section'] ?? Competition::SECTION_NATIONAL);
        }

        return $competitions;
    }

    /**
     * @param array<string, array<string, int>> $bySeason
     * @param array<string, Scale>              $scales   échelles déjà lues pendant la requête
     *
     * @return list<EventCompetition>
     */
    private function eventCompetitions(array $bySeason, array &$scales): array
    {
        $competitions = [];
        foreach ($bySeason as $season => $sections) {
            $scale = $scales[$season] ??= $this->clubRanking->scale((string) $season);
            foreach ($sections as $code => $section) {
                $code = (string) $code;
                $national = $scale->isNational($code);
                $competitions[] = new EventCompetition(
                    $code,
                    international: $section === Competition::SECTION_INTERNATIONAL && !$national,
                    national: $national,
                    finalCategory: $scale->finalCategoryOf($code)?->code,
                    division: $scale->categoryOf($code)->code ?? $code,
                );
            }
        }

        return $competitions;
    }
}
