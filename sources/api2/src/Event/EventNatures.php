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
     * Nature des journées (N5, NAT-13) : la première nature effective de leurs événements, sinon la proposition pour
     * leur seule compétition ; une journée introuvable est absente du résultat.
     *
     * @param list<int> $gamedayIds
     *
     * @return array<int, GamedayNature> par id de journée
     */
    public function ofGamedays(array $gamedayIds): array
    {
        if ($gamedayIds === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT j.Id, j.Code_saison, j.Code_competition, MAX(g.section) AS section, GROUP_CONCAT(DISTINCT ej.Id_evenement) AS events
             FROM kp_journee j
             LEFT JOIN kp_competition c ON c.Code = j.Code_competition AND c.Code_saison = j.Code_saison
             LEFT JOIN kp_groupe g ON g.Groupe = c.Code_ref
             LEFT JOIN kp_evenement_journee ej ON ej.Id_journee = j.Id
             WHERE j.Id IN (?)
             GROUP BY j.Id, j.Code_saison, j.Code_competition',
            [$gamedayIds],
            [ArrayParameterType::INTEGER],
        );
        $eventsOf = static fn (array $row): array => $row['events'] === null ? [] : array_map('intval', explode(',', (string) $row['events']));
        $events = $this->of(array_values(array_unique(array_merge([], ...array_map($eventsOf, $rows)))));
        $scales = [];

        $natures = [];
        foreach ($rows as $row) {
            $season = (string) $row['Code_saison'];
            $scale = $scales[$season] ??= $this->clubRanking->scale($season);
            $competition = self::competition((string) $row['Code_competition'], (int) ($row['section'] ?? Competition::SECTION_NATIONAL), $scale);
            $eventNatures = array_values(array_filter(array_map(static fn (int $id): ?EventNature => $events[$id]->effective(), $eventsOf($row))));
            $natures[(int) $row['Id']] = new GamedayNature(
                $season,
                EventNatureRules::forSeason($season)->ofGameday($eventNatures, $competition),
                $competition->national,
            );
        }

        return $natures;
    }

    public function ofGameday(int $gamedayId): ?GamedayNature
    {
        return $this->ofGamedays([$gamedayId])[$gamedayId] ?? null;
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
                $competitions[] = self::competition((string) $code, $section, $scale);
            }
        }

        return $competitions;
    }

    /** Une compétition vue par la proposition : section du groupe, périmètre national et catégories de la saison. */
    private static function competition(string $code, int $section, Scale $scale): EventCompetition
    {
        $national = $scale->isNational($code);

        return new EventCompetition(
            $code,
            international: $section === Competition::SECTION_INTERNATIONAL && !$national,
            national: $national,
            finalCategory: $scale->finalCategoryOf($code)?->code,
            division: $scale->categoryOf($code)->code ?? $code,
        );
    }
}
