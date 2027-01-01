# Journées : ordre d'affichage par date, puis Id — spec

> **Statut** : **livré (2026-12-19)** : deux tris changés (§ 2, lignes 3 et 5), les autres examinés sans effet ; l'inventaire initial
> surestimait le besoin (§ 2.1). Suite de [GAMEDAY_ID_GENERATOR.md](GAMEDAY_ID_GENERATOR.md) (risque R-a,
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
| 1 | `Service/CompetitionSchemaService.php:178` | classements par journée du schéma d'une compétition | `j.Id, Clt_publi…` | ~~date, Id~~ **sans effet** : le résultat est rangé par Id de journée (`$result[$jId][]`), seul l'ordre des équipes dans une journée compte |
| 2 | `Service/CompetitionSchemaService.php:244` | matchs du schéma | `j.Etape ASC, j.Niveau DESC, j.Id ASC` | **sans effet** : rangé par Id de journée, comme le 1 |
| 3 | `ClubRanking/SeasonDataLoader.php:189` | journées d'une saison pour le classement des clubs | `ORDER BY j.Id` | **date, Id — fait** : `OrganisedEvent::describe()` prend la 1ʳᵉ journée du groupe pour sa date de début et son lieu |
| 4 | `Controller/AdminCompetitionCopyController.php:183, 384` | ordre de copie des journées d'une compétition | `ORDER BY Id` | **à garder** : l'ordre de création est ce qu'on veut conserver ; les Id sont maintenant cohérents |
| 5 | `Controller/AdminScoringDisplayController.php:238` | première journée d'un événement (`LIMIT 1`) | `ORDER BY j.Id` | **date, Id — fait** : rattache l'action de journal d'une incrustation à la journée la plus ancienne |
| 6 | `Controller/EventController.php:151, 165` | une seule ligne (`WHERE … Id = ?`) | `ORDER BY Id DESC` / `j.Id DESC` | **sans effet** : le tri porte sur un seul enregistrement |
| 7 | legacy `admin/GestionCopieCompetition.php:288` | copie de compétition legacy | `ORDER BY Id` | **à garder** (même raison que 4) |
| 8 | `Designation/LegacyBackfillService.php:34` | rattrapage des désignations | `ORDER BY Id` | **à garder** (traitement, pas affichage) |

### 2.1 Bilan

Sur les huit lignes, **deux** changent le résultat (3 et 5), trois sont sans effet (1, 2, 6 : tri sur une seule ligne ou résultat
rangé par Id de journée) et trois restent par Id (4, 7, 8 : tris de traitement). Le helper `App\Gameday\GamedayOrder::byDate()`
porte la règle (« date, Id ; sans date en dernier »), à réutiliser pour tout nouvel affichage.

Déjà corrects (date puis Id) : `PublicCompetitionRepository.php:179`, `PublicSiteRepository.php:186`,
`Report/ReportPerimeters.php:31`, `Designation/Facts/FactsCollector.php:43`, `Designation/CoverageRepository.php:41`,
`EventController.php:98`.

Les lignes marquées « à garder » sont des **tris de traitement** (ordre de copie, rattrapage), pas d'affichage : leur
logique est l'ordre de création, que le générateur unique garantit désormais.

## 3. Critères d'acceptation (testables)

| Id | Critère | Test |
|---|---|---|
| ORD-1 | ~~Le schéma d'une compétition liste les journées par date puis Id.~~ **Sans objet** : résultat rangé par Id de journée (§ 2.1). | — |
| ORD-2 | Le classement des clubs lit les journées d'une saison par date puis Id. | Intégration api2 (`GamedayOrderingTest`) ; **fait : rouge puis vert** |
| ORD-3 | La première journée d'un événement pour le journal des incrustations est la plus ancienne **par date**, pas par Id. | Intégration api2 (`GamedayOrderingTest`) ; **fait : rouge puis vert** |
| ORD-4 | ~~Journées d'un événement (`EventController`) par date décroissante.~~ **Sans objet** : une seule ligne (§ 2.1). | — |
| ORD-5 | Une journée sans date (`NULL` ou `0000-00-00`) passe **après** les journées datées, dans l'ordre de ses Id, dans les deux tris modifiés. | Intégration api2 (`GamedayOrderingTest`) ; **fait** (`NULL` ; la date zéro est couverte par `< '1000-01-01'`) |
| ORD-6 | Les tris de traitement (copie de compétition, rattrapage) restent par Id : non-régression des tests existants. | Tests existants |
| ORD-7 | Des journées dont l'ordre des Id est l'inverse de l'ordre des dates. | **Faites dans les tests** (transaction annulée), pas dans `data.sql`, pour ne pas perturber les tests existants |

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
