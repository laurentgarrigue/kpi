# Identifiants de journée (`kp_journee.Id`) — diagnostic et correctif proposé

> **Statut** : **diagnostic + spec, en attente des décisions du propriétaire** (v1, 2026-12-19). Aucune ligne de code
> ni aucune donnée modifiée. Branche `fix/gameday-id-generator`.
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

## 5. Renumérotation des journées hautes : options

| Option | Contenu | Pour | Contre |
|---|---|---|---|
| **A. Ne rien renuméroter** | Corriger le générateur seulement (§ 3.1). | Aucun lien cassé ; risque nul pour les données. | La plage haute garde ses ~320 journées ; le tri par Id reste faux dans les compétitions mélangées (R6). |
| **B. Renuméroter les seuls blocs créés par la copie api2** | Migration Doctrine : déplace les blocs identifiés par R3 vers `MAX(local) + 1 …`, en réécrivant toutes les colonnes du § 2.4. | Rétablit la convention et l'ordre par Id ; touche des journées récentes (saison 2027), donc peu de liens publiés. | Casse les liens déjà diffusés de ces journées (`.ics`, app2, app3, OBS) ; migration délicate (FK sans cascade, filtres en texte). |
| C. Tout renuméroter | B + les vraies journées fédérales. | Plage haute vidée. | Contredit la raison d'être de la plage (Id fédéraux) et casse des liens anciens ; pas de bénéfice tant que l'import fédéral garde ses Id. |

**Recommandation : A tout de suite (correctif § 3.1), puis B si R6 montre des compétitions mélangées ou si R7 montre
peu de références publiques**, de préférence **avant** que la saison 2027 ne démarre vraiment (moins de liens diffusés).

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

## 6. Décisions attendues du propriétaire

| # | Question | Proposition |
|---|---|---|
| D1 | L'import du calendrier fédéral (`calendrier.csv`, page legacy *Opérations*) sert-il encore ? | S'il est abandonné, la plage haute reste réservée par prudence (journées existantes) mais plus rien ne doit y écrire ; supprimer l'import est un autre chantier. |
| D2 | Renuméroter : option A, B ou C (§ 5) ? | A maintenant, B selon R6 / R7. |
| D3 | Si B : faut-il rediriger les anciens liens (`.ics`, app2, app3) via la table de correspondance ? | Oui pour `.ics` (abonnements), à voir pour le reste. |
| D4 | Traiter dans la foulée R-c (import d'événement qui écrase une journée de même Id) et R-d (course) ? | Non : à part, après ce correctif. |
| D5 | Trier les journées par date (puis Id) plutôt que par Id dans les lectures du risque R-a ? | Oui, indépendamment de D2 ; à spécifier à part. |
