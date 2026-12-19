# Journées : import d'événement sûr et création sans collision — spec

> **Statut** : **spec v1 (2026-12-19) ; EIS-1 à EIS-4 livrés**, import legacy fermé, EIS-5 (app4) livré, EIS-6 à EIS-8 livrés : **la spec D4 est entièrement livrée**. Suite de [GAMEDAY_ID_GENERATOR.md](GAMEDAY_ID_GENERATOR.md) (§ 2.3, risques
> R-c et R-d ; décision D4 du propriétaire : « oui, prépare la spec »).
>
> **Règle du dépôt** : spec avant code, tests écrits d'abord d'après les critères ci-dessous.

---

## 1. Problèmes

### 1.1 R-c : l'import d'événement écrase des données sans vérifier l'identité

`EventExportImportService::importEvent` (api2, `POST /admin/operations/events/{id}/import`, profil 1) rejoue dans une
transaction (clés étrangères désactivées) le fichier d'un export, en gardant **les Id de la base source** :

| Étape | Comportement actuel | Conséquence si l'Id désigne autre chose en base |
|---|---|---|
| `importJournees` | `INSERT … ON DUPLICATE KEY UPDATE` sur `kp_journee.Id`, y compris `Code_competition` et `Code_saison` | **la journée de prod est remplacée** par celle du fichier (autre compétition, autre saison) |
| `importMatches` | `DELETE FROM kp_match WHERE Id_journee IN (…)` puis `INSERT` avec l'Id source | tous les matchs de la journée écrasée sont **supprimés** |
| `importCompetitionTeams` | `DELETE FROM kp_competition_equipe WHERE Code_compet IN (codes du fichier)` | **sans filtre de saison** : les équipes d'une compétition de même code **dans toutes les saisons** sont supprimées **confirmé par le test EIS-4 (2026-12-19), corrigé** : la suppression est bornée aux couples `(code, saison)` du fichier |
| `importCompetitionTeams`, `importMatches`, … | `INSERT` avec l'Id source | collision de clé primaire : l'import échoue et est annulé (fail-safe) |

Un même Id désigne deux journées différentes dès que l'instance locale d'un tournoi (qui numérote en `MAX + 1` de sa
propre base) et la prod ont créé chacune une journée entre deux synchronisations : le cas n'est pas théorique, il se
produira à chaque tournoi dont la base locale a vécu seule. L'import legacy `GestionOperations::ImportEvt` a le même
principe.

### 1.2 R-d : course à la création

`GamedayIdGenerator::next()` lit `MAX(Id)` sans verrou, puis l'appelant fait l'`INSERT`. Deux créations simultanées
(deux administrateurs, ou une copie de saison en parallèle d'une création) obtiennent le même Id : la seconde échoue en
clé dupliquée (HTTP 500). Rare, mais déjà possible avec les copies en lot de la saison (plusieurs dizaines d'Id d'affilée).

## 2. Proposition

### 2.1 Import : refuser plutôt qu'écraser (v1)

1. **Contrôle d'identité avant toute écriture** : pour chaque journée du fichier dont l'Id existe déjà en base, elle est
   « la même » si et seulement si `Code_competition` **et** `Code_saison` sont identiques à ceux de la base, ou si elle est
   déjà rattachée à l'événement importé (`kp_evenement_journee`). Sinon c'est un **conflit**.
2. **S'il y a un conflit, rien n'est écrit** : réponse HTTP **409** avec la liste des conflits (Id, compétition et saison en
   base, compétition et saison du fichier). L'écran Opérations l'affiche telle quelle.
3. **Le ré-import d'un même événement** (cas normal : retour du tournoi après saisie en local) continue de fonctionner
   (upsert).
4. **Suppression des équipes bornée** aux couples `(Code_compet, Code_saison)` du fichier, jamais au seul code.
5. **Import legacy `ImportEvt`** : même contrôle, ou fermeture de l'action (question Q2).

### 2.2 Création : réessayer en cas de doublon (v1)

Un service `App\Gameday\GamedayCreator::insertWithNextId(callable $insert): int` (le rappel fait l'`INSERT` avec l'Id reçu, quel que soit le style : `Connection::insert` ou SQL préparé) remplace le couple « `next()` puis `INSERT` » des
quatre appelants : il attribue l'Id, insère, et **recalcule l'Id puis réessaie (3 essais)** si l'insertion échoue en clé
primaire dupliquée. `GamedayIdGenerator::next()` reste le seul calcul d'Id. Pas de verrou global : une collision est
rare, le réessai la rend invisible, et une transaction de copie en cours n'est pas bloquée (une clé dupliquée n'annule
pas la transaction MariaDB).

## 3. Critères d'acceptation (testables)

| Id | Critère | Test |
|---|---|---|
| EIS-1 | Importer un fichier dont une journée a l'Id d'une journée **d'une autre compétition ou saison** déjà en base répond **409**, liste le conflit, et **ne modifie rien** (journée, matchs, équipes inchangés). | Intégration api2 (`EventImportSafetyTest`, service et endpoint HTTP) ; **fait : rouge puis vert** |
| EIS-2 | **Ré-importer l'export d'un événement déjà en base** (mêmes identités) réussit et met à jour (non-régression). | Intégration api2 ; **fait** (vert dès l'écriture) |
| EIS-3 | Une journée du fichier absente de la base (Id libre) est créée normalement. | Intégration api2 ; **fait** |
| EIS-4 | Importer un événement dont la compétition a le même code qu'une compétition d'**une autre saison** ne supprime **pas** les équipes de l'autre saison. | Intégration api2 (`EventImportSafetyTest`) ; **fait : rouge puis vert** |
| EIS-5 | Le 409 est rendu par l'écran d'import d'app4 avec la liste des conflits (message lisible, pas une erreur générique). | Test de composant app4 (`operations-import-conflicts.spec.ts`) ; **fait : rouge puis vert** |
| EIS-6 | `GamedayCreator::insertWithNextId()` attribue `next()`, insère et renvoie l'Id. | Intégration api2 (`GamedayCreatorTest`) ; **fait** |
| EIS-7 | Si l'Id calculé est pris entre le calcul et l'insertion (simulé : une journée insérée avec cet Id par un second accès), `insertWithNextId()` réessaie et renvoie l'Id suivant ; après 3 échecs elle lève une exception explicite. | Intégration api2 (`GamedayCreatorTest`) ; **fait** |
| EIS-8 | Plus aucun appelant n'enchaîne `next()` puis `INSERT INTO kp_journee` : création, duplication, copie de structure et copie de saison passent par `insertWithNextId()`. | Test d'architecture (comme GID-4) (`GamedayIdSourceTest`) ; **fait** |

## 4. Décisions du propriétaire (2026-12-19)

| # | Question | Décision |
|---|---|---|
| Q1 | Conflit d'Id à l'import : refuser ou renuméroter ? | **Refuser d'abord** (v1). La renumérotation à l'import reste une v2 si des conflits se produisent réellement. |
| Q2 | L'import legacy `GestionOperations::ImportEvt` sert-il encore ? | **Non, il ne sert plus** : le fermer au lieu de lui recopier le contrôle. **Fait (2026-12-19)** : action `ImportEvt`, formulaire et script retirés de la page legacy *Opérations* (ce n'est pas un point d'entrée HTTP, la réponse 410 de `LEGACY_ARCHIVED_ENDPOINTS.md` ne s'applique pas) ; l'export legacy reste. |
| Q3 | Identifiant d'instance dans l'export ? | Non en v1. |

## 5. Hors périmètre

- Le tri des journées (spec [GAMEDAY_ORDERING.md](GAMEDAY_ORDERING.md)).
- Les Id de **matchs** et d'**équipes** à l'import : une collision y fait échouer l'import (fail-safe, transaction annulée),
  sans écraser. À reprendre avec Q1 si on passe en v2.
- Un `AUTO_INCREMENT` sur `kp_journee.Id` : exigerait de toucher la clé primaire utilisée par tous les imports.
