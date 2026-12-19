# Journées : ordre d'affichage par date, puis Id — spec

> **Statut** : **spec, v1 (2026-12-19), aucun code.** Suite de [GAMEDAY_ID_GENERATOR.md](GAMEDAY_ID_GENERATOR.md) (risque R-a,
> décision D5 du propriétaire : « oui, prépare la spec »).
>
> **Règle du dépôt** : spec avant code, tests écrits d'abord d'après les critères ci-dessous.

---

## 1. Problème

Plusieurs lectures trient les journées par `Id` en supposant « Id croissant = ordre de création = ordre chronologique ».
C'était faux dès qu'une copie de saison a numéroté en dehors de la plage locale (R6 : N3A, N3C, NPOH 2027) ; la migration
de l'option B et le générateur unique rétablissent l'ordre **aujourd'hui**, mais l'ordre de création n'a jamais été
l'ordre de jeu : une journée ajoutée après coup, ou une copie d'une saison passée, reçoit un Id plus grand sans passer
plus tard dans le calendrier.

**Règle proposée** : tout ordre d'affichage entre journées est **`Date_debut`, puis `Id`** (l'Id ne sert qu'à départager,
il ne porte plus de sens). `Date_debut` peut être `NULL` ou `0000-00-00` (relevé en prod pour d'anciennes journées) : ces
journées passent **en dernier**, dans l'ordre de leurs Id.

## 2. Inventaire des tris par Id sur `kp_journee` (api2 et legacy)

| # | Fichier | Usage | Tri actuel | Décision proposée |
|---|---|---|---|---|
| 1 | `Service/CompetitionSchemaService.php:178` | classements par journée du schéma d'une compétition | `j.Id, Clt_publi…` | **date, Id** |
| 2 | `Service/CompetitionSchemaService.php:244` | matchs du schéma | `j.Etape ASC, j.Niveau DESC, j.Id ASC` | **à garder** : Id départage deux journées de même étape et niveau ; ajouter `Date_debut` avant |
| 3 | `ClubRanking/SeasonDataLoader.php:189` | journées d'une saison pour le classement des clubs | `ORDER BY j.Id` | **date, Id** (à vérifier : le calcul dépend-il de l'ordre ?) |
| 4 | `Controller/AdminCompetitionCopyController.php:183, 384` | ordre de copie des journées d'une compétition | `ORDER BY Id` | **à garder** : l'ordre de création est ce qu'on veut conserver ; les Id sont maintenant cohérents |
| 5 | `Controller/AdminScoringDisplayController.php:238` | première journée d'un événement (`LIMIT 1`) | `ORDER BY j.Id` | **date, Id** |
| 6 | `Controller/EventController.php:151, 165` | journées d'un événement (`DESC`) | `ORDER BY Id DESC` / `j.Id DESC` | **date DESC, Id DESC** |
| 7 | legacy `admin/GestionCopieCompetition.php:288` | copie de compétition legacy | `ORDER BY Id` | **à garder** (même raison que 4) |
| 8 | `Designation/LegacyBackfillService.php:34` | rattrapage des désignations | `ORDER BY Id` | **à garder** (traitement, pas affichage) |

Déjà corrects (date puis Id) : `PublicCompetitionRepository.php:179`, `PublicSiteRepository.php:186`,
`Report/ReportPerimeters.php:31`, `Designation/Facts/FactsCollector.php:43`, `Designation/CoverageRepository.php:41`,
`EventController.php:98`.

Les lignes marquées « à garder » sont des **tris de traitement** (ordre de copie, rattrapage), pas d'affichage : leur
logique est l'ordre de création, que le générateur unique garantit désormais.

## 3. Critères d'acceptation (testables)

| Id | Critère | Test |
|---|---|---|
| ORD-1 | Le schéma d'une compétition (`CompetitionSchemaService`, ligne 178) liste les journées par date puis Id, même si l'Id d'une journée plus tardive est plus petit. | Intégration api2 ; rouge aujourd'hui |
| ORD-2 | Le classement des clubs lit les journées d'une saison par date puis Id. | Intégration api2 (si le résultat en dépend, sinon test de la requête) |
| ORD-3 | La première journée d'un événement pour l'affichage de scoring est la plus ancienne **par date**, pas par Id. | Intégration api2 ; rouge aujourd'hui |
| ORD-4 | Les journées d'un événement (`EventController`, `DESC`) sont de la plus récente à la plus ancienne **par date**, puis Id décroissant. | Intégration api2 |
| ORD-5 | Une journée sans date (`NULL` ou `0000-00-00`) passe **après** les journées datées, dans l'ordre de ses Id, dans tous les tris ci-dessus. | Intégration api2 |
| ORD-6 | Les tris de traitement (copie de compétition, rattrapage) restent par Id : non-régression des tests existants. | Tests existants |
| ORD-7 | Les fixtures contiennent deux journées d'une même compétition dont l'ordre des Id est l'inverse de l'ordre des dates. | Fixture `SQL/fixtures/data.sql` |

## 4. Questions pour le propriétaire

| # | Question | Proposition |
|---|---|---|
| Q1 | Pour **deux journées le même jour**, l'Id départage : acceptable ? | Oui (ordre de création). |
| Q2 | Les tris de traitement (lignes 4, 7, 8) restent par Id : confirmé ? | Oui : y mettre la date n'aurait pas de sens (copie, rattrapage). |
| Q3 | Une fonction SQL commune évite-t-elle de répéter l'expression « dates nulles en dernier » ? | Un fragment partagé côté PHP (`SqlFilters`-style) plutôt qu'une vue SQL. |

## 5. Hors périmètre

- Le tri des **matchs** (par date, heure, numéro d'ordre : déjà indépendant des Id de journée).
- Les écrans app3, app2, app4 : ils affichent l'ordre reçu d'api2 ou trient eux-mêmes par date (à vérifier au moment de
  coder, pas d'inventaire front dans cette v1).
