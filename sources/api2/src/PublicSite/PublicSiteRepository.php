<?php

namespace App\PublicSite;

use App\PublicResults\CompetitionRules;
use App\PublicResults\SqlFilters;
use Doctrine\DBAL\Connection;

/**
 * Requêtes des endpoints publics transverses (API_PUBLIC_TRANSVERSE.md) : calendrier, historique, équipes,
 * clubs, recherche. Ne lit que le publié ; ne sélectionne jamais de colonne de donnée personnelle (licence,
 * sexe, date de naissance) : la minimisation commence ici, pas au moment de sérialiser.
 */
final class PublicSiteRepository
{
    /** Compétition terminée du tour final, publiée : celles du palmarès (kphistorique.php). */
    private const FINISHED_FINALS = SqlFilters::PUBLIC_COMPETITION . " AND c.Statut = 'END' AND c.Code_tour = " . CompetitionRules::FINAL_ROUND;

    /** Logo d'une compétition s'il est actif (`logo/{LogoLink}`), sinon NULL. */
    private const ACTIVE_LOGO = "CASE WHEN c.LogoLink != '' AND c.Logo_actif = 'O' THEN CONCAT('logo/', c.LogoLink) END";

    /** Type de classement des tournois à phases, présentés par groupe sur l'accueil du site. */
    private const PHASED_TYPE = PublicDisplayRules::PHASED_TYPE;
    /** Journées montrées comme rendez-vous (accueil, calendrier, ICS) : publiées et hors pauses. */
    private const RENDEZVOUS_GAMEDAYS = SqlFilters::PUBLISHED_GAMEDAYS . ' AND ' . SqlFilters::NO_BREAKS;
    private const PUBLIC_SECTIONS = 'g.section < ' . GroupSections::PUBLIC_MAX;
    /** Compétitions présentées par groupe sur le site : les CP, sauf en section « Divers » (rendez-vous sans match). */
    private const PHASED_OUTSIDE_MISC = "c.Code_typeclt = '" . self::PHASED_TYPE . "' AND " . self::PUBLIC_SECTIONS;

    private const COMPETITION_TITLE_COLUMNS = 'c.Code, c.Code_saison, c.Libelle, c.Soustitre, c.Soustitre2, c.Titre_actif';

    /** Premier événement publié de la journée `j` (alias `e`), s'il existe. */
    private const GAMEDAY_EVENT_JOIN = "LEFT JOIN kp_evenement e ON (e.Id = (
                SELECT MIN(pe.Id) FROM kp_evenement_journee ej
                INNER JOIN kp_evenement pe ON (pe.Id = ej.Id_evenement)
                WHERE ej.Id_journee = j.Id AND pe.Publication = 'O'
            ))";

    public function __construct(private readonly Connection $connection)
    {
    }

    public function findActiveSeason(): ?string
    {
        $season = $this->connection->fetchOne("SELECT Code FROM kp_saison WHERE Etat = 'A' ORDER BY Code DESC LIMIT 1");

        return $season === false ? null : (string) $season;
    }

    // ------------------------------------------------------------------ calendrier

    /**
     * Journées publiées (hors pauses) de compétitions publiées chevauchant la période, triées pour la fusion
     * des phases d'une coupe : date, section du groupe, ordre dans le groupe, tour, nom.
     *
     * @return list<array<string, mixed>>
     */
    public function findCalendarGamedays(string $start, string $end, ?int $section, ?string $group): array
    {
        $conditions = [self::RENDEZVOUS_GAMEDAYS, 'j.Date_debut <= ?', 'COALESCE(j.Date_fin, j.Date_debut) >= ?'];
        $parameters = [$end, $start];
        if ($section !== null) {
            $conditions[] = 'COALESCE(g.section, ' . PublicSiteRules::DEFAULT_SECTION . ') = ?';
            $parameters[] = $section;
        }
        if ($group !== null) {
            $conditions[] = 'c.Code_ref = ?';
            $parameters[] = $group;
        }

        return $this->connection->fetchAllAssociative(
            'SELECT j.Id, j.Code_competition, j.Code_saison, j.Nom, j.Lieu, j.Departement, j.Date_debut,
            COALESCE(j.Date_fin, j.Date_debut) Date_fin, ' . self::COMPETITION_TITLE_COLUMNS . ',
            c.Code_typeclt, c.Code_ref, COALESCE(g.section, ' . PublicSiteRules::DEFAULT_SECTION . ') section,
            e.Id event_id, e.Libelle event_libelle, ' . self::eventSingleGroupColumn() . '
            FROM kp_journee j
            INNER JOIN kp_competition c ON (j.Code_competition = c.Code AND j.Code_saison = c.Code_saison)
            LEFT JOIN kp_groupe g ON (g.Groupe = c.Code_ref)
            ' . self::GAMEDAY_EVENT_JOIN . '
            WHERE ' . implode(' AND ', $conditions) . "
            ORDER BY j.Date_debut, COALESCE(g.section, " . PublicSiteRules::DEFAULT_SECTION . ") , c.GroupOrder, c.Code_tour, j.Nom, j.Id",
            $parameters,
        );
    }

    // ------------------------------------------------------------------ rendez-vous de l'accueil

    /**
     * Événements datés retenus pour le scope, à venir (fin ≥ aujourd'hui, début croissant) ou récents (fin
     * décroissante), `limit` au plus.
     *
     * @return list<array<string, mixed>>
     */
    public function findFixtureEvents(FixtureScope $scope, string $today, bool $upcoming, int $limit): array
    {
        return $this->connection->fetchAllAssociative(
            "SELECT 'event' kind, Id, Libelle, Lieu, logo, app, COALESCE(Date_debut, Date_fin) start, COALESCE(Date_fin, Date_debut) end
            FROM kp_evenement
            WHERE {$scope->eventFlagColumn()} = 'O' AND COALESCE(Date_fin, Date_debut) " . ($upcoming ? '>=' : '<') . ' ?
            ORDER BY ' . ($upcoming ? 'start, Id' : 'end DESC, Id DESC') . '
            LIMIT ' . $limit,
            [$today],
        );
    }

    /**
     * Journées publiées (hors pauses) de compétitions publiées rattachées à aucun événement retenu pour le scope,
     * fusionnées par saison, groupe, dates et lieu : compétitions CP pour le site, toutes celles des sections
     * publiques pour app2 ; à venir ou récentes comme {@see findFixtureEvents()}.
     *
     * @return list<array<string, mixed>>
     */
    public function findFixtureGroups(FixtureScope $scope, string $today, bool $upcoming, int $limit): array
    {
        $filter = $scope->listsGamedaysByCompetition()
            ? self::PHASED_OUTSIDE_MISC
            : self::PUBLIC_SECTIONS;

        return $this->connection->fetchAllAssociative(
            "SELECT 'group' kind, c.Code_saison, g.Groupe, g.Libelle, g.Libelle_en, j.Lieu, MIN(j.Departement) Departement,
            MIN(" . self::ACTIVE_LOGO . ') logo, j.Date_debut start, COALESCE(j.Date_fin, j.Date_debut) end
            ' . self::fixtureGamedaysFrom($scope, $upcoming) . " AND {$filter}
            GROUP BY c.Code_saison, g.Groupe, g.Libelle, g.Libelle_en, g.section, g.ordre, j.Date_debut, COALESCE(j.Date_fin, j.Date_debut), j.Lieu
            ORDER BY " . ($upcoming ? 'start' : 'end DESC') . ', g.section, g.ordre
            LIMIT ' . $limit,
            [$today],
        );
    }

    /**
     * Mêmes journées, pour le site, des compétitions d'un autre type que CP (championnats) et de toutes celles de la
     * section « Divers » (stages, formations, plénières, même saisis en CP), fusionnées par saison, compétition, nom
     * de journée, dates et lieu ; aucune pour app2.
     *
     * @return list<array<string, mixed>>
     */
    public function findFixtureCompetitions(FixtureScope $scope, string $today, bool $upcoming, int $limit): array
    {
        if (!$scope->listsGamedaysByCompetition()) {
            return [];
        }

        return $this->connection->fetchAllAssociative(
            "SELECT 'competition' kind, " . self::COMPETITION_TITLE_COLUMNS . ', g.Groupe, j.Nom, g.section >= ' . GroupSections::PUBLIC_MAX . ' misc,
            j.Lieu, MIN(j.Departement) Departement, ' . self::ACTIVE_LOGO . ' logo, j.Date_debut start, COALESCE(j.Date_fin, j.Date_debut) end
            ' . self::fixtureGamedaysFrom($scope, $upcoming) . ' AND NOT (' . self::PHASED_OUTSIDE_MISC . ')
            GROUP BY ' . self::COMPETITION_TITLE_COLUMNS . ', g.Groupe, g.section, g.ordre, c.LogoLink, c.Logo_actif, c.GroupOrder, j.Nom, j.Date_debut, COALESCE(j.Date_fin, j.Date_debut), j.Lieu
            ORDER BY ' . ($upcoming ? 'start' : 'end DESC') . ', g.section, g.ordre, c.GroupOrder, c.Code
            LIMIT ' . $limit,
            [$today],
        );
    }

    /**
     * FROM … WHERE commun aux rendez-vous de journées : journées publiées (hors pauses) et datées de compétitions
     * publiées d'un groupe, rattachées à aucun événement retenu pour le scope, à venir ou récentes (paramètre : aujourd'hui).
     */
    private static function fixtureGamedaysFrom(FixtureScope $scope, bool $upcoming): string
    {
        return "FROM kp_journee j
            INNER JOIN kp_competition c ON (j.Code_competition = c.Code AND j.Code_saison = c.Code_saison)
            INNER JOIN kp_groupe g ON (g.Groupe = c.Code_ref)
            WHERE " . self::RENDEZVOUS_GAMEDAYS . " AND j.Date_debut IS NOT NULL
            AND NOT EXISTS (
                SELECT 1 FROM kp_evenement_journee ej INNER JOIN kp_evenement fe ON (fe.Id = ej.Id_evenement)
                WHERE ej.Id_journee = j.Id AND fe.{$scope->eventFlagColumn()} = 'O'
            )
            AND COALESCE(j.Date_fin, j.Date_debut) " . ($upcoming ? '>=' : '<') . ' ?';
    }

    /**
     * Journées publiées (hors pauses) d'une compétition publiée, pour son abonnement ICS.
     *
     * @return list<array<string, mixed>>
     */
    public function findIcsGamedays(string $season, string $code): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT j.Id, j.Code_competition, j.Nom, j.Lieu, j.Departement, j.Date_debut, COALESCE(j.Date_fin, j.Date_debut) Date_fin,
            ' . self::COMPETITION_TITLE_COLUMNS . ', c.Code_typeclt, e.Id event_id, ' . self::eventSingleGroupColumn() . '
            FROM kp_journee j
            INNER JOIN kp_competition c ON (j.Code_competition = c.Code AND j.Code_saison = c.Code_saison)
            ' . self::GAMEDAY_EVENT_JOIN . '
            WHERE j.Code_saison = ? AND j.Code_competition = ? AND j.Date_debut IS NOT NULL
            AND ' . self::RENDEZVOUS_GAMEDAYS . '
            ORDER BY j.Date_debut, j.Niveau, j.Id',
            [$season, $code],
        );
    }

    /**
     * Événement publié et ses journées publiées (hors pauses) de compétitions publiées, pour son abonnement ICS.
     *
     * @return array{event: array<string, mixed>, gamedays: list<array<string, mixed>>}|null
     */
    public function findEventIcs(int $eventId): ?array
    {
        $event = $this->connection->fetchAssociative("SELECT Id, Libelle FROM kp_evenement WHERE Id = ? AND Publication = 'O'", [$eventId]);
        if ($event === false) {
            return null;
        }
        $gamedays = $this->connection->fetchAllAssociative(
            'SELECT j.Id, j.Code_competition, j.Nom, j.Lieu, j.Departement, j.Date_debut, COALESCE(j.Date_fin, j.Date_debut) Date_fin,
            ' . self::COMPETITION_TITLE_COLUMNS . ', c.Code_typeclt, ej.Id_evenement event_id, ' . SqlFilters::singleGroupEvent('ej.Id_evenement') . ' event_single_group
            FROM kp_evenement_journee ej
            INNER JOIN kp_journee j ON (j.Id = ej.Id_journee)
            INNER JOIN kp_competition c ON (j.Code_competition = c.Code AND j.Code_saison = c.Code_saison)
            WHERE ej.Id_evenement = ? AND j.Date_debut IS NOT NULL
            AND ' . self::RENDEZVOUS_GAMEDAYS . '
            ORDER BY j.Date_debut, c.GroupOrder, c.Code_tour, j.Niveau, j.Id',
            [$eventId],
        );

        return ['event' => $event, 'gamedays' => $gamedays];
    }

    private static function eventSingleGroupColumn(): string
    {
        return 'CASE WHEN e.Id IS NULL THEN 0 ELSE ' . SqlFilters::singleGroupEvent('e.Id') . ' END event_single_group';
    }

    /** @return array<string, mixed>|null journée publiée (hors pause) d'une compétition publiée */
    public function findIcsGameday(int $id): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT j.Id, j.Nom, j.Lieu, j.Departement, j.Date_debut, COALESCE(j.Date_fin, j.Date_debut) Date_fin,
            ' . self::COMPETITION_TITLE_COLUMNS . ', c.Code_typeclt, e.Id event_id, ' . self::eventSingleGroupColumn() . '
            FROM kp_journee j
            INNER JOIN kp_competition c ON (j.Code_competition = c.Code AND j.Code_saison = c.Code_saison)
            ' . self::GAMEDAY_EVENT_JOIN . '
            WHERE j.Id = ? AND j.Date_debut IS NOT NULL
            AND ' . self::RENDEZVOUS_GAMEDAYS,
            [$id],
        );

        return $row === false ? null : $row;
    }

    /**
     * Groupes ayant au moins une compétition publiée (toutes saisons), « Divers » compris : filtre du calendrier.
     *
     * @return list<array{code: string, libelle: string, libelle_en: ?string, section: int|string}>
     */
    public function findCalendarGroups(): array
    {
        /** @var list<array{code: string, libelle: string, libelle_en: ?string, section: int|string}> */
        return $this->connection->fetchAllAssociative(
            'SELECT g.Groupe code, g.Libelle libelle, g.Libelle_en libelle_en, g.section
            FROM kp_groupe g
            WHERE EXISTS (SELECT 1 FROM kp_competition c WHERE c.Code_ref = g.Groupe AND ' . SqlFilters::PUBLIC_COMPETITION . ')
            ORDER BY g.section, g.ordre',
        );
    }

    // ------------------------------------------------------------------ historique

    /** @return list<array{code: string, libelle: string, libelle_en: ?string, section: int|string}> groupes ayant un palmarès */
    public function findHistoryGroups(): array
    {
        /** @var list<array{code: string, libelle: string, libelle_en: ?string, section: int|string}> */
        return $this->connection->fetchAllAssociative(
            'SELECT g.Groupe code, g.Libelle libelle, g.Libelle_en libelle_en, g.section
            FROM kp_groupe g
            WHERE g.section < ' . GroupSections::PUBLIC_MAX . '
            AND EXISTS (SELECT 1 FROM kp_competition c WHERE c.Code_ref = g.Groupe AND ' . self::FINISHED_FINALS . ')
            ORDER BY g.section, g.ordre',
        );
    }

    /** @return array{code: string, libelle: string, libelle_en: ?string}|null */
    public function findGroup(string $group): ?array
    {
        /** @var array{code: string, libelle: string, libelle_en: ?string}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT g.Groupe code, g.Libelle libelle, g.Libelle_en libelle_en FROM kp_groupe g WHERE g.Groupe = ?',
            [$group],
        );

        return $row === false ? null : $row;
    }

    /** @return list<array<string, mixed>> compétitions du palmarès d'un groupe, saisons décroissantes */
    public function findHistoryCompetitions(string $group): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT ' . self::COMPETITION_TITLE_COLUMNS . ', c.Code_typeclt, c.Statut, c.Code_tour
            FROM kp_competition c
            WHERE c.Code_ref = ? AND ' . self::FINISHED_FINALS . '
            ORDER BY c.Code_saison DESC, c.Code_niveau, c.GroupOrder, c.Code',
            [$group],
        );
    }

    /** @return list<array<string, mixed>> équipes des compétitions du palmarès d'un groupe */
    public function findHistoryTeams(string $group): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT ce.Code_compet, ce.Code_saison, ce.Numero, ce.Libelle, ce.logo, ce.Code_club, ce.Clt_publi, ce.CltNiveau_publi, ce.Diff_publi
            FROM kp_competition_equipe ce
            INNER JOIN kp_competition c ON (c.Code = ce.Code_compet AND c.Code_saison = ce.Code_saison)
            WHERE c.Code_ref = ? AND ' . self::FINISHED_FINALS,
            [$group],
        );
    }

    // ------------------------------------------------------------------ équipes

    /** @return list<array<string, mixed>> équipes dont le nom contient le terme, ou dont le club commence par lui */
    public function searchTeams(string $term, int $limit): array
    {
        [$contains, $dashed] = PublicSiteRules::containsPatterns($term);

        return $this->connection->fetchAllAssociative(
            'SELECT e.Numero, e.Libelle, e.Code_club, cl.Libelle club_label
            FROM kp_equipe e
            LEFT JOIN kp_club cl ON (cl.Code = e.Code_club)
            WHERE e.Libelle LIKE ? OR e.Libelle LIKE ? OR e.Code_club LIKE ?
            ORDER BY e.Libelle, e.Numero
            LIMIT ' . $limit,
            [$contains, $dashed, PublicSiteRules::prefixPattern($term)],
        );
    }

    /** @return array<string, mixed>|null */
    public function findTeam(int $number): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT e.Numero, e.Libelle, e.Code_club, cl.Libelle club_label
            FROM kp_equipe e
            LEFT JOIN kp_club cl ON (cl.Code = e.Code_club)
            WHERE e.Numero = ?',
            [$number],
        );

        return $row === false ? null : $row;
    }

    /** @return list<array<string, mixed>> classements de l'équipe dans les compétitions publiées terminées (kpequipes.php) */
    public function findTeamHonours(int $number): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT ' . self::COMPETITION_TITLE_COLUMNS . ', c.Code_typeclt, c.Statut, c.Code_tour, c.Code_ref,
            ce.Clt_publi, ce.CltNiveau_publi
            FROM kp_competition_equipe ce
            INNER JOIN kp_competition c ON (c.Code = ce.Code_compet AND c.Code_saison = ce.Code_saison)
            INNER JOIN kp_groupe g ON (g.Groupe = c.Code_ref)
            WHERE ce.Numero = ? AND ' . SqlFilters::PUBLIC_COMPETITION . ' AND c.Statut = \'END\'
            ORDER BY c.Code_saison DESC, g.id, c.Code_tour DESC, c.Code',
            [$number],
        );
    }

    /** @return list<array<string, mixed>> compétitions publiées où l'équipe est engagée, saisons décroissantes */
    public function findTeamCompetitions(int $number): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT DISTINCT ' . self::COMPETITION_TITLE_COLUMNS . ', c.Code_niveau, c.GroupOrder
            FROM kp_competition_equipe ce
            INNER JOIN kp_competition c ON (c.Code = ce.Code_compet AND c.Code_saison = ce.Code_saison)
            WHERE ce.Numero = ? AND ' . SqlFilters::PUBLIC_COMPETITION . '
            ORDER BY c.Code_saison DESC, c.Code_niveau, c.GroupOrder, c.Code',
            [$number],
        );
    }

    public function isTeamEngaged(int $number, string $season, string $code): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT 1 FROM kp_competition_equipe ce
            INNER JOIN kp_competition c ON (c.Code = ce.Code_compet AND c.Code_saison = ce.Code_saison)
            WHERE ce.Numero = ? AND ce.Code_saison = ? AND ce.Code_compet = ? AND ' . SqlFilters::PUBLIC_COMPETITION,
            [$number, $season, $code],
        );
    }

    /**
     * Composition d'une équipe dans une compétition, avec buts et cartons des matchs validés et publiés.
     * Joueurs « A » et « X » exclus ; joueurs, puis encadrement, numéro, nom (tri de kpequipes.php).
     * Contrairement à kpequipes.php, un joueur sans aucune statistique figure aussi dans la composition.
     *
     * @return list<array<string, mixed>>
     */
    public function findRoster(int $number, string $season, string $code): array
    {
        return $this->connection->fetchAllAssociative(
            "SELECT cej.Nom, cej.Prenom, cej.Numero, cej.Categ, cej.Capitaine,
            COALESCE(SUM(md.Id_evt_match = 'B'), 0) goals,
            COALESCE(SUM(md.Id_evt_match = 'V'), 0) green,
            COALESCE(SUM(md.Id_evt_match = 'J'), 0) yellow,
            COALESCE(SUM(md.Id_evt_match = 'R'), 0) red,
            COALESCE(SUM(md.Id_evt_match = 'D'), 0) red_final
            FROM kp_competition_equipe ce
            INNER JOIN kp_competition_equipe_joueur cej ON (cej.Id_equipe = ce.Id)
            LEFT JOIN (
                kp_match_detail md
                INNER JOIN kp_match m ON (m.Id = md.Id_match AND m.Validation = 'O' AND m.Publication = 'O')
                INNER JOIN kp_journee j ON (j.Id = m.Id_journee AND j.Publication = 'O')
            ) ON (md.Competiteur = cej.Matric AND j.Code_competition = ce.Code_compet AND j.Code_saison = ce.Code_saison)
            WHERE ce.Numero = ? AND ce.Code_saison = ? AND ce.Code_compet = ?
            AND COALESCE(cej.Capitaine, '-') NOT IN ('A', 'X')
            GROUP BY cej.Id_equipe, cej.Matric, cej.Nom, cej.Prenom, cej.Numero, cej.Categ, cej.Capitaine
            ORDER BY FIELD(IF(cej.Capitaine = 'E', 'E', '-'), '-', 'E'), cej.Numero, cej.Nom, cej.Prenom",
            [$number, $season, $code],
        );
    }

    // ------------------------------------------------------------------ clubs

    /** @return list<array<string, mixed>> clubs ayant au moins une équipe, filtrés par nom ou code */
    public function findClubs(?string $term, ?int $limit = null): array
    {
        $parameters = [];
        $filter = '';
        if ($term !== null) {
            [$contains, $dashed] = PublicSiteRules::containsPatterns($term);
            $filter = ' AND (cl.Code LIKE ? OR cl.Libelle LIKE ? OR cl.Libelle LIKE ?)';
            $parameters = [PublicSiteRules::prefixPattern($term), $contains, $dashed];
        }

        return $this->connection->fetchAllAssociative(
            'SELECT cl.Code, cl.Libelle, cl.Coord, cl.Code_comite_dep, cd.Libelle department_label
            FROM kp_club cl
            LEFT JOIN kp_cd cd ON (cd.Code = cl.Code_comite_dep)
            WHERE EXISTS (SELECT 1 FROM kp_equipe e WHERE e.Code_club = cl.Code)' . $filter . '
            ORDER BY cl.Libelle, cl.Code' . ($limit === null ? '' : ' LIMIT ' . $limit),
            $parameters,
        );
    }

    /** @return array<string, mixed>|null club ayant au moins une équipe */
    public function findClub(string $code): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT cl.Code, cl.Libelle, cl.Coord, cl.Code_comite_dep, cd.Libelle department_label,
            cd.Code_comite_reg, cr.Libelle region_label, cl.www, cl.email, cl.Postal
            FROM kp_club cl
            LEFT JOIN kp_cd cd ON (cd.Code = cl.Code_comite_dep)
            LEFT JOIN kp_cr cr ON (cr.Code = cd.Code_comite_reg)
            WHERE cl.Code = ? AND EXISTS (SELECT 1 FROM kp_equipe e WHERE e.Code_club = cl.Code)',
            [$code],
        );

        return $row === false ? null : $row;
    }

    /** @return list<array{Numero: int|string, Libelle: string}> */
    public function findClubTeams(string $code): array
    {
        /** @var list<array{Numero: int|string, Libelle: string}> */
        return $this->connection->fetchAllAssociative(
            'SELECT e.Numero, e.Libelle FROM kp_equipe e WHERE e.Code_club = ? ORDER BY e.Libelle, e.Numero',
            [$code],
        );
    }

    // ------------------------------------------------------------------ recherche globale

    /** @return list<array<string, mixed>> compétitions publiées : saison active d'abord, puis les plus récentes */
    public function searchCompetitions(string $term, ?string $activeSeason, int $limit): array
    {
        [$contains, $dashed] = PublicSiteRules::containsPatterns($term);

        return $this->connection->fetchAllAssociative(
            'SELECT ' . self::COMPETITION_TITLE_COLUMNS . ', c.Code_ref
            FROM kp_competition c
            WHERE ' . SqlFilters::PUBLIC_COMPETITION . '
            AND (c.Libelle LIKE ? OR c.Libelle LIKE ? OR c.Soustitre LIKE ? OR c.Soustitre2 LIKE ? OR c.Code LIKE ?)
            ORDER BY c.Code_saison = ? DESC, c.Code_saison DESC, c.Code_niveau, c.GroupOrder, c.Code
            LIMIT ' . $limit,
            [$contains, $dashed, $contains, $contains, PublicSiteRules::prefixPattern($term), (string) $activeSeason],
        );
    }

    /** @return list<array<string, mixed>> événements publiés, les plus récents d'abord */
    public function searchEvents(string $term, int $limit): array
    {
        [$contains, $dashed] = PublicSiteRules::containsPatterns($term);

        return $this->connection->fetchAllAssociative(
            "SELECT e.Id, e.Libelle, e.Lieu, e.Date_debut, e.Date_fin
            FROM kp_evenement e
            WHERE e.Publication = 'O' AND (e.Libelle LIKE ? OR e.Libelle LIKE ? OR e.Lieu LIKE ?)
            ORDER BY e.Date_debut DESC, e.Id DESC
            LIMIT " . $limit,
            [$contains, $dashed, $contains],
        );
    }
}
