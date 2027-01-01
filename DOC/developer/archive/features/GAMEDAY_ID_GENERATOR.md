# Identifiants de journée (`kp_journee.Id`) — diagnostic et correctif proposé

> **Archivé le 2027-01-01** : livré, la migration a été jouée par le déploiement en production. Les mentions
> « pas encore jouée » ou « pas encore déployés » ci-dessous sont périmées.

> **Statut** : **correctif § 3.1 livré** (2026-12-19, branche `fix/gameday-id-generator`) : `GamedayIdGenerator` est
> l'unique générateur api2 (GID-1 à GID-5 verts) et `MyBdd::DupliJournee()` est supprimée. **Option B écrite avec ses
> redirections, pas encore jouée en prod** : migration `Version20261219110000` (§ 5.2). **Reste** : la décision de la
> jouer (D2), puis D1, D4, D5.
>
> **Origine** : relevé fait pendant l'étude `EVENT_OPTIONAL_FEASIBILITY.md` § 3.1
> (branche `claude/event-optional-feasibility`, pas encore fusionnée), complété par les chiffres de prod fournis par le propriétaire.

---

## 1. Constat

`kp_journee.Id` est un `int(11)` signé **sans `AUTO_INCREMENT`** (plafond 2 147 483 647). Chaque écran qui crée une
journée calcule lui-même `MAX(Id) + 1`.

Chiffres de prod (propriétaire, 2026-12-19) :

| Plage | Contenu relevé |
|---|---|
| `Id ≤ 3000` | journées jusqu'à la saison 2017 |
| `3001 … 10211` | `MAX(Id) WHERE Id < 20085061` = **10211** : journées créées par KPI |
| trou `10212 … 20085060` | aucune journée |
| `≥ 19000001` | **322 journées**, `MIN` = **20085061**, `MAX` = **1 809 654 949** (84 % du plafond de l'`int`) |

## 2. Diagnostic

### 2.1 À quoi sert la plage ≥ 19000001

L'historique git (complet depuis le 1ᵉʳ commit, `bebc52db`, 2016-01-26) le montre ainsi :

1. **Dès 2016**, les pages d'administration (`admin/AdmCompetition.php`, `GestionCalendrier.php`,
   `GestionCompetition.php`, `GestionCopieCompetition.php`, `GestionParamJournee.php`) avaient chacune leur propre
   `GetNextIdJournee()` : `max(Id) … Where Id < 19000001`. Le seuil **19000001 réserve la plage haute aux Id
   fédéraux** ; le commentaire d'api2 le confirme (`AdminGamedaysController.php:333` : « avoid conflicts with
   existing federal IDs > 19000000 »).
2. **Import du calendrier fédéral** : `MyBdd::ImportCalendrier()` (`sources/commun/MyBdd.php`, l. 935), lancé depuis
   la page legacy *Opérations* (« Importation Calendrier (calendrier.csv) », profil ≤ 2), insère chaque journée avec
   **l'Id lu dans la 1ʳᵉ colonne du CSV fédéral** (`$id = trim($arrayToken[0])`). D'où des Id comme `20085061`
   (forme vraisemblable « année 2008 + numéro 5061 »).
3. Une variante de `MyBdd::GetNextIdJournee()` renvoyait `MIN(Id) - 1` sur les Id **négatifs** (encore présente avant
   `e14b457b`) ; aucune journée négative n'est relevée en prod (à confirmer par R1). La réécriture PDO
   (`e14b457b`, 2020-04-01, puis `744f5e97`) a regroupé les générateurs legacy dans `MyBdd::GetNextIdJournee()`,
   avec le filtre `< 19000001`, toujours en place.

### 2.2 D'où viennent les 322 journées hautes : deux sources, une seule fautive

| Source | Code | Id produit |
|---|---|---|
| Import du calendrier fédéral (legacy) | `MyBdd::ImportCalendrier` | Id fédéral du CSV : **voulu** |
| **Copie de compétitions vers une nouvelle saison (api2, app4 › Opérations › Saisons)** | `SeasonOperationsService::getNextJourneeId()` (l. 552) : `SELECT MAX(Id) + 1 FROM kp_journee` **sans filtre** | **`MAX` global + 1, donc juste au-dessus de la plus haute journée fédérale** |
| Import d'un événement (JSON) | `EventExportImportService::importJournees`, legacy `GestionOperations::ImportEvt` | Id de la base source, gardé tel quel |

Le générateur non filtré est là **depuis la création du service** (`8b0e7025`, 2026-01-29, « WIP: Operations ») : le
portage api2 de la copie de saison legacy (`GestionOperations.php` l. 2422, qui appelait `GetNextIdJournee()`,
filtrée) a perdu le filtre. **Toute copie de saison faite depuis app4 a donc numéroté ses journées en continu au-dessus
du `MAX` global.** Hypothèse à confirmer en prod (§ 4, requêtes R3 et R4) : une journée isolée vers 1 809 654 6xx
(import fédéral ou import d'événement) a servi de « graine », puis une ou plusieurs copies de saison ont ajouté des
blocs contigus jusqu'à 1 809 654 949. La copie api2 n'écrit **rien dans `kp_journal`** et met `Id_dupli` à `NULL` :
seuls la contiguïté des Id et les saisons permettent de l'identifier.

Les autres générateurs sont tous filtrés et donnent aujourd'hui `10212` :

| Générateur | Fichier |
|---|---|
| legacy `GetNextIdJournee()` | `sources/commun/MyBdd.php:1535` (appelée par `GestionCalendrier`, `GestionCompetition`, `GestionCopieCompetition`, `GestionParamJournee`, `GestionOperations`) |
| api2 création / duplication d'une journée | `AdminGamedaysController.php:334` et `:674` |
| api2 copie de structure d'une compétition | `AdminCompetitionCopyController.php:438` |
| **api2 copie de saison** | **`SeasonOperationsService.php:554`, sans filtre** |

### 2.3 Risques concrets

| # | Risque | Gravité aujourd'hui |
|---|---|---|
| R-a | **Ordre des journées faux** : plusieurs lectures trient par `j.Id` en supposant « Id croissant = ordre de création » : `CompetitionSchemaService.php:178` (schéma de compétition), `ClubRanking/SeasonDataLoader.php:189` (classement des clubs), `AdminCompetitionCopyController.php:181/382` (ordre de copie), `AdminScoringDisplayController.php:238`, `EventController.php:165`, legacy `GestionCopieCompetition.php:288`. Dans une compétition copiée par app4 (Id ~1,8 milliard), une journée ajoutée ensuite reçoit `10212`, donc **passe avant** les journées copiées. | **Réelle** dès qu'une compétition copiée en 2027 reçoit une journée de plus (requête R6) |
| R-b | **Dépassement de l'`int`** : chaque copie de saison ajoute ~300 Id au-dessus de 1 809 654 949. Il reste 337 M d'Id : pas de dépassement par la copie seule. Le vrai danger est **une autre graine** (Id fédéral ou importé plus haut) : la copie suivante partirait de là. Au plafond, MariaDB en mode strict refuse l'`INSERT` (erreur 1264) ; hors mode strict il écrête à 2 147 483 647 et l'insertion suivante échoue en doublon. | Faible tant que le générateur est corrigé ; latente sinon |
| R-c | **Collision silencieuse à l'import d'un événement** : `EventExportImportService::importJournees` et `ImportEvt` font `INSERT … ON DUPLICATE KEY UPDATE` avec l'Id source. Si la base source (instance locale du tournoi) a créé des journées par `MAX + 1` pendant que la prod en créait aussi, un même Id désigne deux journées différentes et l'import **écrase la journée de prod** (y compris `Code_competition`, `Code_saison`). | Préexistant, indépendant du bug ; à traiter à part (§ 6, D4) |
| R-d | **Course à la création** : `MAX(Id) + 1` lu sans verrou ; deux créations simultanées obtiennent le même Id, la seconde échoue en clé dupliquée (500). | Faible (rare), préexistant |
| R-e | **Convention app2 « Id ≥ 3000 = journée »** (`EventScopeFactory::FIRST_GAMEDAY_ID`, `EventController.php:146`, `PublicController.php:84`, legacy `api/controllers/publicControllers.php`) : un Id de journée sous 3000 est lu comme un **événement**. Les journées `≤ 3000` (saisons ≤ 2017) ne sont donc pas adressables comme journée dans app2. Les Id hauts n'ont pas ce problème. **Toute renumérotation doit cibler des Id ≥ 3000.** | Préexistant, à respecter |
| R-f | Code mort et bogué : `MyBdd::DupliJournee()` calcule `$nextIdJournee - abs(Id)` (Id faibles qui peuvent heurter d'anciennes journées, Id **négatifs** si la source est haute). Aucun appelant dans le dépôt. | Nul (non appelé) ; à supprimer |

Pas de risque côté format : les routes acceptent `\d+`, les fronts manipulent des `number` (< 2⁵³), les colonnes qui
stockent un Id de journée sont des `int(11)` ou du texte.

### 2.4 Où un Id de journée est stocké (inventaire pour une éventuelle renumérotation)

| Table | Colonne | Type | Remarque |
|---|---|---|---|
| `kp_journee` | `Id` (PK) | `int(11)` | |
| `kp_journee` | `Id_dupli` | `int(11)` | source d'une duplication legacy |
| `kp_match` | `Id_journee` | `int(11)` | FK `fk_matchs_journee` (sans `ON UPDATE CASCADE`) |
| `kp_evenement_journee` | `Id_journee` | `int(11)` | FK `fk_evenements_journee`, fait partie de la PK |
| `kp_competition_equipe_journee` | `Id_journee` | `int(11)` | FK `fk_equipes_journee`, fait partie de la PK |
| `kp_card_suspension` | `journee_id` | `int(11)` | |
| `kp_journal` | `Journees` | `int(11)` | historique : à renuméroter aussi pour garder la traçabilité |
| `kp_designation` | `perimetre_id` quand `perimetre_type = 'JOURNEE'` | `varchar(20)` | |
| `kp_report` | `perimetre_id` quand `perimetre_type = 'JOURNEE'` | `varchar(20)` | |
| `kp_user` | `Filtre_journee` | `mediumtext` | liste séparée par des virgules |
| `kp_user_mandat` | `filtre_journee` | `mediumtext` | idem (`MandatePerimeter.php:50`) |
| `kp_tv` | `Url` | `varchar(1024)` | URL d'incrustation pouvant porter un Id de journée |

Hors base, une renumérotation casse aussi : les abonnements iCalendar `/api2/gameday/{id}.ics`, les liens app2 et
app3 contenant l'Id (`?gameday=`, URL de journée partagées), les favoris des utilisateurs, les URL configurées dans
OBS, et les fichiers de `sources/live/cache/` nommés par Id.

## 3. Correctif proposé

### 3.1 Un seul générateur api2 (sans renumérotation)

- Créer `App\Gameday\GamedayIdGenerator` (service api2), seule source des nouveaux Id de journée côté api2 :
  `next(): int` renvoie `COALESCE(MAX(Id), 0) + 1` sur `Id >= FIRST_LOCAL_ID AND Id < FIRST_FEDERAL_ID`, avec des
  constantes nommées (`FIRST_FEDERAL_ID = 19000001`, et `FIRST_LOCAL_ID = EventScopeFactory::FIRST_GAMEDAY_ID`
  pour ne jamais produire un Id lu comme un événement par app2 ; sans effet aujourd'hui puisque `MAX` = 10211).
- L'utiliser dans `SeasonOperationsService`, `AdminGamedaysController` (×2) et `AdminCompetitionCopyController` ;
  supprimer `getNextJourneeId()` et les trois requêtes recopiées.
- Si la plage locale est pleine (`next() >= FIRST_FEDERAL_ID`), lever une exception explicite au lieu d'empiéter
  sur la plage fédérale.
- Legacy : `GetNextIdJournee()` reste filtrée (déjà correcte) ; supprimer `DupliJournee()` (code mort, R-f).
- Hors périmètre de ce correctif (à décider, § 6) : verrou contre la course (R-d), garde-fou de l'import
  d'événement (R-c), tri des journées par date plutôt que par Id (R-a).

### 3.2 Critères d'acceptation (testables)

| Id | Critère | Test (écrit d'abord, rouge avant le correctif) |
|---|---|---|
| GID-1 | Avec une journée fédérale d'Id ≥ 19000001 en base, **copier une compétition vers une nouvelle saison** (`POST /admin/operations/seasons/copy-competitions`) crée des journées d'Id **< 19000001**, consécutifs au plus grand Id local. | Intégration api2 ; **rouge aujourd'hui** (l'Id créé vaut `MAX` global + 1) |
| GID-2 | Même règle pour la création (`POST /admin/gamedays`), la duplication (`POST /admin/gamedays/{id}/duplicate`) et la copie de structure (copie de compétition). | Intégration api2 (non-régression : vert aujourd'hui) |
| GID-3 | `GamedayIdGenerator::next()` renvoie `FIRST_LOCAL_ID` sur une table vide, ignore les Id ≥ 19000001 et lève une exception quand la plage locale est pleine. | Unitaire / intégration sur la table de test |
| GID-4 | Aucune requête `MAX(Id)` sur `kp_journee` ne subsiste dans `sources/api2/src` hors `GamedayIdGenerator`. | Test d'architecture (grep des sources) ou revue |
| GID-5 | Les fixtures de test contiennent au moins une journée « fédérale » d'Id ≥ 19000001 (ex. `20085061`) pour que GID-1 et GID-2 aient du sens. | Fixture `SQL/fixtures/` |

## 4. Requêtes de lecture à lancer en prod (lecture seule)

```sql
-- R1. Répartition des plages (et Id ≤ 0 éventuels)
SELECT CASE
         WHEN Id <= 0 THEN '1. <= 0'
         WHEN Id <= 3000 THEN '2. 1-3000'
         WHEN Id < 19000001 THEN '3. 3001-19000000 (local)'
         WHEN Id < 1000000000 THEN '4. 19000001-999999999'
         ELSE '5. >= 1e9'
       END AS plage,
       COUNT(*) AS nb, MIN(Id), MAX(Id), MIN(Code_saison), MAX(Code_saison)
FROM kp_journee GROUP BY plage ORDER BY plage;

-- R2. Journées hautes par saison et compétition
SELECT Code_saison, Code_competition, COUNT(*) AS nb, MIN(Id), MAX(Id), MIN(Date_debut), MAX(Publication)
FROM kp_journee WHERE Id >= 19000001
GROUP BY Code_saison, Code_competition ORDER BY MIN(Id);

-- R3. Blocs d'Id contigus dans la plage haute (une copie de saison api2 = un bloc contigu)
SELECT MIN(Id) AS debut, MAX(Id) AS fin, COUNT(*) AS nb,
       GROUP_CONCAT(DISTINCT Code_saison) AS saisons, COUNT(DISTINCT Code_competition) AS nb_compets
FROM (SELECT Id, Code_saison, Code_competition, Id - ROW_NUMBER() OVER (ORDER BY Id) AS grp
      FROM kp_journee WHERE Id >= 19000001) t
GROUP BY grp ORDER BY debut;

-- R4. Les 20 premières journées hautes (la « graine » de chaque bloc)
SELECT Id, Code_saison, Code_competition, Date_debut, Nom, Lieu, Id_dupli, Code_uti, Publication
FROM kp_journee WHERE Id >= 19000001 ORDER BY Id LIMIT 20;

-- R5. Traces dans le journal (création legacy, import d'événement…)
SELECT k.Actions, COUNT(*) AS nb, MIN(k.Dates), MAX(k.Dates), GROUP_CONCAT(DISTINCT k.Users) AS users
FROM kp_journal k WHERE k.Journees >= 19000001 GROUP BY k.Actions ORDER BY MIN(k.Dates);
SELECT Dates, Users, Actions, Saisons, Competitions, Journal
FROM kp_journal WHERE Actions LIKE '%alendrier%' OR Actions LIKE '%mport%' ORDER BY Dates DESC LIMIT 30;

-- R6. Compétitions mélangeant les deux plages (risque R-a : ordre faux)
SELECT Code_saison, Code_competition,
       SUM(Id < 19000001) AS bas, SUM(Id >= 19000001) AS hauts
FROM kp_journee GROUP BY Code_saison, Code_competition
HAVING bas > 0 AND hauts > 0 ORDER BY Code_saison DESC;

-- R7. Volume des références aux journées hautes (coût d'une renumérotation)
SELECT 'kp_match' AS t, COUNT(*) FROM kp_match WHERE Id_journee >= 19000001
UNION ALL SELECT 'kp_evenement_journee', COUNT(*) FROM kp_evenement_journee WHERE Id_journee >= 19000001
UNION ALL SELECT 'kp_competition_equipe_journee', COUNT(*) FROM kp_competition_equipe_journee WHERE Id_journee >= 19000001
UNION ALL SELECT 'kp_card_suspension', COUNT(*) FROM kp_card_suspension WHERE journee_id >= 19000001
UNION ALL SELECT 'kp_journal', COUNT(*) FROM kp_journal WHERE Journees >= 19000001
UNION ALL SELECT 'kp_designation', COUNT(*) FROM kp_designation WHERE perimetre_type = 'JOURNEE' AND CAST(perimetre_id AS UNSIGNED) >= 19000001
UNION ALL SELECT 'kp_report', COUNT(*) FROM kp_report WHERE perimetre_type = 'JOURNEE' AND CAST(perimetre_id AS UNSIGNED) >= 19000001
UNION ALL SELECT 'kp_journee.Id_dupli', COUNT(*) FROM kp_journee WHERE Id_dupli >= 19000001
UNION ALL SELECT 'kp_user.Filtre_journee', COUNT(*) FROM kp_user WHERE Filtre_journee REGEXP '[0-9]{8,}'
UNION ALL SELECT 'kp_user_mandat.filtre_journee', COUNT(*) FROM kp_user_mandat WHERE filtre_journee REGEXP '[0-9]{8,}'
UNION ALL SELECT 'kp_tv.Url', COUNT(*) FROM kp_tv WHERE Url REGEXP '[0-9]{8,}';

-- R8. Contraintes réellement en place sur kp_journee en prod
SELECT TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE REFERENCED_TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'kp_journee';
SELECT RC.CONSTRAINT_NAME, RC.UPDATE_RULE, RC.DELETE_RULE
FROM information_schema.REFERENTIAL_CONSTRAINTS RC
WHERE RC.CONSTRAINT_SCHEMA = DATABASE() AND RC.REFERENCED_TABLE_NAME = 'kp_journee';

-- R9. Mode SQL (comportement au plafond de l'int, risque R-b)
SELECT @@GLOBAL.sql_mode;
```

Lecture attendue si l'hypothèse du § 2.2 est juste : R3 montre un ou quelques Id isolés (fédéraux, `2008…`) puis un ou
plusieurs **blocs contigus** se terminant à 1 809 654 949, de la ou des saisons copiées depuis app4 (2027 au moins) ;
R5 ne montre aucune action de création pour ces blocs.

### 4.1 Résultats (R1 à R9 rejouées le 2026-12-19 sur la base dev, copie de la prod synchronisée le jour même)

**Verdict : l'hypothèse du § 2.2 est confirmée.**

| Requête | Résultat |
|---|---|
| R1 | `1-3000` : 2 297 journées (saisons 2008-2017) ; local `3001-10211` : 5 554 (2015-2027) ; `19000001-999999999` : 251 (20085061 → 402146269, saisons 2008-2015) ; `≥ 1e9` : 71 (1206441760 → 1809654949, saisons 2013-2028). **Aucun Id ≤ 0.** |
| R2 / R3 | Les 251 journées de la plage `19000001-999999999` sont des Id fédéraux (`2008xxxx` à `2010xxxx`, quelques `4021…`, `2010717…`, `4021462…`), isolés ou en petits groupes, `Code_uti` NULL. Le dernier bloc commence à **1809654885**, une journée **isolée de 2013 (MCP)** : c'est la graine. Au-dessus : **62 journées quasi contiguës** de 2027 (ECM, ECU21M, N2, N3x, T-…, NPOH…) et 2028 (N15, N18), deux trous, `1809654907` et `1809654938` (suppressions : R5 compte 2 « Suppression journee »). Deux autres graines hautes isolées : `1206441760` (2015, MCP2) et `1608587790-96` (2015, MCP, 7 journées), probablement des imports d'événement (non vérifié). |
| R4 | Les 20 premières journées hautes sont fédérales (2008, `Code_uti` NULL, `Id_dupli` NULL). |
| R5 | **Aucune action de création** pour les Id ≥ 19000001 (seulement modifications, publications, matchs, 2 suppressions). Les « Copie officiels+calendrier » de 2026 portent sur des Id locaux (sources 9xxx-10xxx). Conforme : la copie api2 n'écrit rien dans `kp_journal`. |
| R6 | Compétitions mélangeant les deux plages **en 2027 : `N3A` (1 bas / 2 hauts), `N3C` (1 / 2), `NPOH` (9 / 1)**. Les autres lignes (2008 à 2014) sont de l'historique fédéral. Le risque R-a (ordre faux) est donc **déjà réel** pour trois compétitions de 2027. |
| R7 | Références aux Id ≥ 19000001, **toute la plage haute confondue** : `kp_match` 1 311, `kp_competition_equipe_journee` 551, `kp_journal` 300, `kp_evenement_journee` 34, `kp_tv.Url` 5, `kp_designation` 4, `kp_user_mandat.filtre_journee` 4, `kp_journee.Id_dupli` 2 ; `kp_card_suspension`, `kp_report`, `kp_user.Filtre_journee` : 0. Restreinte au bloc `Id >= 1809654885` (le seul concerné par l'option B) : `kp_match` **67**, `kp_competition_equipe_journee` 4, `kp_evenement_journee` 1, `kp_designation` 4, `kp_user_mandat.filtre_journee` 4, `kp_journee.Id_dupli` 2, `kp_journal` 300 (**tout** le journal de la plage haute), `kp_tv.Url` 0, les autres 0. Les 5 URL `kp_tv`, les 1 244 autres matchs et les 547 autres équipes-journées sont donc sur des journées fédérales, hors option B. |
| R8 | 3 FK vers `kp_journee` : `fk_matchs_journee`, `fk_equipes_journee`, `fk_evenements_journee`, toutes en `RESTRICT` (update et delete) : pas de cascade, `FOREIGN_KEY_CHECKS = 0` nécessaire pour une renumérotation. |
| R9 | `sql_mode` **vide** (mode non strict) : au plafond de l'`int`, MariaDB écrête à 2 147 483 647 puis la deuxième insertion échoue en doublon (risque R-b). Vide aussi en prod (vérifié par le propriétaire le 2026-12-19). |

Conséquences pour les décisions du § 6 : le correctif du générateur (§ 3.1) est justifié ; l'option B ne concerne que
**63 journées** (67 matchs, 4 équipes-journées, 1 lien événement, 4 désignations, 4 mandats : migration modeste) (graine 2013 + 62 copiées pour 2027 et 2028), récentes, donc peu de liens diffusés ; elle supprimerait
les trois compétitions mélangées de R6. Les journées des saisons 2015 isolées (`1206441760`, `1608587790-96`) restent
à examiner à part (origine à confirmer).

## 5. Renumérotation des journées hautes : options

| Option | Contenu | Pour | Contre |
|---|---|---|---|
| **A. Ne rien renuméroter** | Corriger le générateur seulement (§ 3.1). | Aucun lien cassé ; risque nul pour les données. | La plage haute garde ses ~320 journées ; le tri par Id reste faux dans les compétitions mélangées (R6). |
| **B. Renuméroter les seuls blocs créés par la copie api2** | Migration Doctrine : déplace les blocs identifiés par R3 vers `MAX(local) + 1 …`, en réécrivant toutes les colonnes du § 2.4. | Rétablit la convention et l'ordre par Id ; touche des journées récentes (saison 2027), donc peu de liens publiés. | Casse les liens déjà diffusés de ces journées (`.ics`, app2, app3, OBS) ; migration délicate (FK sans cascade, filtres en texte). |
| C. Tout renuméroter | B + les vraies journées fédérales. | Plage haute vidée. | Contredit la raison d'être de la plage (Id fédéraux) et casse des liens anciens ; pas de bénéfice tant que l'import fédéral garde ses Id. |

**Recommandation : A tout de suite (correctif § 3.1), puis B si R6 montre des compétitions mélangées ou si R7 montre
peu de références publiques**, de préférence **avant** que la saison 2027 ne démarre vraiment (moins de liens diffusés).

### 5.1 Évaluation de l'option B : bloc `Id >= 1809654885` (2026-12-19)

**Périmètre** : 63 journées (la graine 2013 + 62 copiées pour 2027 et 2028), dont 49 publiées (2027) et 14 non
publiées. 4 seulement ont des matchs (67 au total) ; 1 est rattachée à un événement (44 ← 1809654885).

**Références internes** (réécrites par la migration, sans redirection) : `kp_match` 67, `kp_competition_equipe_journee` 4,
`kp_evenement_journee` 1, `kp_designation` 4 et `kp_user_mandat.filtre_journee` 4 (toutes sur la journée 1809654897, N2),
`kp_journee.Id_dupli` 2 (journées 10196 et 10197, copiées de 1809654911 et 1809654917), `kp_journal` 300. Les `match.Id`
ne changent pas : aucun lien de match ne casse.

**Liens externes**, mesurés dans les logs d'accès Traefik du VPS (`/var/log/traefik/`, du 2025-01-13 au 2026-12-19). Les
journées du bloc n'apparaissent dans les logs qu'à partir du 2026-11-15 ; 3 728 requêtes en tout, 629 IP, **aucune avant
la copie**. Chiffres sans les appels d'admin :

| Lien portant l'Id | Requêtes / IP distinctes | Origine | À rediriger ? |
|---|---|---|---|
| `/api2/gameday/{id}.ics` | 346 / **196** (50 Id distincts, 119 par des applications de calendrier) | abonnements enregistrés dans des agendas tiers : **le plus exposé** | **Oui, obligatoire** : 301 `ancien → nouveau` (D3) ; sans cela l'abonnement reçoit une 404 en silence |
| app3 `/competitions/{saison}/{code}/games?gameday={id}` (+ `/en/…`) | 400 / 277 sans referer (liens partagés, favoris, moteurs) ; ~2 000 autres requêtes sont des navigations internes depuis `/calendar` | app3, **l'Id est dans l'URL** (correction du § « app3 non concerné » de la 1ʳᵉ évaluation) | **Oui** : l'api2 public doit traduire l'ancien Id, sinon la page s'affiche sans filtre de journée ou vide (comportement exact à vérifier) |
| legacy `/kpdetails.php?…&J={id}` (puis 301 d'app3) | 82 / 33+ | anciens liens `kp*.php` | Oui, via la même traduction que app3 |
| legacy `/upload_ics.php?J={id}` | 14 / 8 | page legacy d'export | Oui, même traduction |
| app4 / legacy admin (`journee=`, `journeeId=`, `Autocompl_session_journee.php`) | 333 / 4 | administrateurs seulement | Non : l'Id est relu à chaque page |
| fichiers `sources/live/cache/` | — | nommés par Id de match | Non |
| app2 `/event/{id}` | non observé pour le bloc | | Facultatif |

**Mécanisme livré** : une seule table de correspondance `kp_journee_renumber(old_id, new_id)`, lue par :
1. api2 `GET /gameday/{old}.ics` : **301** vers `/gameday/{new}.ics` (`PublicSiteController::gamedayIcs`) ;
2. api2 `GET /gameday/{old}/current` → `{"id": new}` (404 si l'Id n'a jamais été renuméroté) ;
3. app3 : la page `competitions/{saison}/{code}/games` (championnat) appelle ce endpoint **seulement** quand le
   `?gameday=` ne correspond à aucun match chargé, puis redirige en **301** en gardant les autres filtres
   (`useRenumberedGamedayRedirect`). Le filtre est côté client : ce n'est donc pas api2 qui traduit le paramètre.
   `kpdetails.php?J=` passe déjà par app3 (`gameday=`), il est couvert ;
4. `upload_ics.php?J=` (legacy) traduit l'Id à la lecture.

**Conclusion** : B reste réalisable (≈ 400 lignes à réécrire), mais il y a **trois points d'entrée publics** à traduire
(`.ics`, `gameday=` d'app3/api2, `upload_ics.php`) au lieu d'un seul. Le trafic est récent et concentré sur 2027 :
**plus B est faite tôt, moins il y a de liens à conserver**. D3 : redirection **oui pour `.ics` et `gameday=`**.

### 5.2 Migration de l'option B (écrite le 2026-12-19, répétée sur une copie de la base dev)

`sources/api2/migrations/Version20261219110000.php` crée `kp_journee_renumber` puis appelle
`App\Gameday\GamedayRenumberer::renumberFrom(1809654885)`. Tests : `GamedayRenumberTest` (renumérotation, correspondance,
rejeu sans effet, aucun orphelin).

**Répétition sur la copie de prod de la base dev** (base temporaire, supprimée ensuite) : 63 journées renumérotées
`1809654885…949 → 10212…10274` dans l'ordre des Id, plus aucune journée ≥ 1809654885, 67 matchs, 4 équipes-journées, 1
rattachement d'événement, 4 désignations, 4 mandats (`10206,1809654897` → `10206,10224`) et 2 `Id_dupli` suivis, aucun
orphelin avec les vraies clés étrangères ; N3A, N3C et NPOH 2027 ont retrouvé un ordre cohérent ; 2ᵉ passage : « already
at the latest version ».

Choix et limites :
- Seuil **codé en dur** (`FIRST_BLOCK_ID`) : fait de prod établi par R3, pas une règle générale. Les journées ≥ 19000001
  sous ce seuil (fédérales 2008-2015, dont `1206441760` et `1608587790-96`) ne bougent pas.
- **7 lignes de `kp_journal` restent sur l'ancien Id** : elles concernent les deux journées supprimées (`1809654907`,
  `1809654938`), absentes de la correspondance. Historique, sans effet.
- Non transactionnelle (le DDL valide implicitement), le renuméroteur ouvre sa propre transaction SQL avec
  `FOREIGN_KEY_CHECKS = 0` ; irréversible (`down()` renvoie vers la restauration de la base).
- **Redirections livrées** (§ 5.1) : `.ics`, `gameday=` d'app3 (et `kpdetails.php`), `upload_ics.php`. À déployer **avec** la
  migration. Non couvert : app2 `/event/{id}` (facultatif, non observé dans les logs) ; l'écart `?gameday=` d'une journée
  non publiée reste vide, comme avant.

Si B est retenue, exigences de la migration (`sources/api2/migrations/Version<…>.php`) :

- **Idempotente** : table de correspondance `kp_journee_renumber(old_id, new_id)` remplie une seule fois
  (`CREATE TABLE IF NOT EXISTS`, `INSERT … SELECT` seulement si vide), puis des `UPDATE … JOIN` qui ne touchent
  que les lignes portant encore `old_id`. Rejouée, elle ne fait rien.
- Plage cible calculée à partir de `MAX(Id) WHERE Id < 19000001` au moment du remplissage, en gardant l'ordre des Id
  d'origine.
- Mise à jour de toutes les colonnes du § 2.4, filtres texte compris (remplacement d'éléments d'une liste séparée par
  des virgules, sans toucher aux sous-chaînes).
- FK sans `ON UPDATE CASCADE` : `SET FOREIGN_KEY_CHECKS = 0` le temps de la migration, puis contrôle d'absence
  d'orphelins.
- Garder la table de correspondance : elle permet une redirection 301 `/gameday/{ancien}.ics` → nouvel Id, et la
  traduction des liens app2 / app3 si on le décide.
- Test : la migration appliquée à une fixture contenant un bloc haut et ses références ne laisse aucun Id ≥ 19000001
  pour ce bloc, aucune référence orpheline, et rejouée ne change rien.

## 6. Décisions du propriétaire (2026-12-19)

| # | Question | Décision |
|---|---|---|
| D1 | L'import du calendrier fédéral (`calendrier.csv`, page legacy *Opérations*) sert-il encore ? | **Conservé.** Il a très peu servi et pas depuis longtemps, mais il sera peut-être ré-étudié courant ou fin 2027. La plage ≥ 19000001 reste donc réservée aux Id fédéraux ; rien n'est supprimé. |
| D2 | Renuméroter : option A, B ou C (§ 5) ? | **Option B confirmée.** A (générateur) est livrée ; B est écrite (§ 5.2). Reste à la jouer en prod, avec ses redirections, avant que la saison 2027 démarre vraiment. |
| D3 | Rediriger les anciens liens ? | **`.ics`, `gameday=` d'app3, `kpdetails.php` et `upload_ics.php`** : livré (§ 5.1). **Pas d'app2 `/event/{id}`** : aucun trafic observé, pas de nécessité. |
| D4 | Traiter l'import d'événement qui écrase une journée de même Id (R-c) et la course à la création (R-d) ? | **Oui, livré** : [GAMEDAY_IMPORT_AND_CREATION_SAFETY.md](GAMEDAY_IMPORT_AND_CREATION_SAFETY.md). |
| D5 | Trier les journées par date (puis Id) plutôt que par Id (R-a) ? | **Oui, livré** : [GAMEDAY_ORDERING.md](GAMEDAY_ORDERING.md) (2 tris changés, les autres sans effet ou conservés). |
