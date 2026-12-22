# Spécification - Surclassements : demande à la CNA, gestion dans KPI (profils 1 et 2)

## Statut : ✅ SPEC VALIDÉE (2026-12-21) · implémentée en TDD, à recetter en dev · règle applicable dès la saison 2027

Décisions du propriétaire déjà prises (2026-12-21) : une ligne par joueur et par saison, `Cat` informatif, profil 1 acceptant le risque d'écrasement sur une ligne PCE, **PCE maître de ses surclassements**, **suivi de l'état de la demande dans KPI**, formulaire de demande **plus tard**.

Vocabulaire : [GLOSSARY.md](../../GLOSSARY.md) (catégorie d'âge). Règles d'éligibilité actuelles :
[PLAYER_ELIGIBILITY_RULES.md](../developer/reference/PLAYER_ELIGIBILITY_RULES.md). Catégorie d'âge :
[CATEGORIE_AGE.md](CATEGORIE_AGE.md) (ses « surclassements inchangés » deviennent caducs pour ce qui suit, voir § 7).
Communication : case 24 de l'[avent du règlement](../communication/avent-reglement-2027/TEXTES.md).

## 1. Problème

Aujourd'hui, `kp_surclassement` est **alimentée uniquement par l'import du fichier PCE** (un surclassement = décision
médicale déclarée dans PCE) et **en lecture seule dans KPI**. Les règles d'éligibilité l'exigent pour les compétitions
nationales hors catégories `JUN, SEN, V1 à V4` (donc aussi pour les vétérans V5 et plus).

Le règlement 2027-2030 change deux choses :

1. Le surclassement n'est plus décidé par la voie médicale : c'est une **demande à la CNA kayak-polo**, que la commission
   d'activité valide pour la saison.
2. Les âges concernés sont fixés **par compétition** (tableau du § 2). Les vétérans (+40 ans, +60 ans) ne sont plus concernés.

KPI doit donc permettre aux **profils 1 et 2** de saisir les surclassements validés par la CNA, **sans qu'un import PCE
ne les écrase**, et le contrôle de la feuille de présence doit appliquer le nouveau tableau dès 2027.

## 2. Règle 2027 : âges qui nécessitent une demande

Âge = saison de la compétition − année de naissance (module catégorie d'âge, CATEGORIE_AGE.md). Une croix rouge du
règlement = demande nécessaire pour jouer dans cette compétition.

| Compétition (règlement) · code KPI | Âges nécessitant une demande | Âges sans démarche |
|---|---|---|
| Ch. des équipes de Région U13 | — | 12, 13 |
| U15, CF15 | — | 14, 15 |
| U18 · `N18` | **14, 15** | 16, 17, 18 |
| U21H, U21D · `N21H`, `N21D` | **16** | 17 à 21 |
| N1H, N1D, N2, N2D, N3 · `CFM` (CF Mixte) | **16** | 17 et plus |
| CFD · `CFD` | **15, 16** | 17 et plus |

Le tableau initialement fourni indiquait « 17 et plus » pour U21H / U21D : c'était une erreur, la bonne plage est 17 à 21.

Une case vide du tableau (ex. 13 ans en U18, 12 ou 13 ans en U15, 22 ans et plus en U21) = participation non prévue : ce n'est pas un
surclassement, le contrôle de bornes d'âge de la compétition (`Age_min` / `Age_max`) reste inchangé.

Jusqu'à la saison 2026 incluse, la règle actuelle (`SURCLASSEMENT_COMPETITIONS` / `SURCLASSEMENT_EXEMPT_CATEGORIES`)
s'applique sans changement : les saisons passées et leurs compétitions verrouillées ne bougent pas.

## 3. Données

`kp_surclassement` garde sa clé `(Matric, Saison)` : **au plus un surclassement par joueur et par saison**, venu de PCE
**ou** de KPI. Une migration Doctrine ajoute :

| Colonne | Type | Rôle |
|---|---|---|
| `Source` | `VARCHAR(3) NOT NULL DEFAULT 'PCE'` | `PCE` (import, lecture seule) ou `KPI` (saisi dans KPI). Les lignes existantes deviennent `PCE`. |
| `Statut` | `VARCHAR(3) NOT NULL DEFAULT 'VAL'` | État de la demande : `DEM` (demandé), `VAL` (validé), `REF` (refusé). Les lignes PCE et existantes sont `VAL`. **Seul `VAL` compte pour l'éligibilité.** |
| `Date_decision` | `DATE NULL` | Date de la décision de la CNA (`VAL` ou `REF`). `Date` reste la date du surclassement (PCE) ou de la demande (KPI). |
| `Date_modif` | `DATETIME NULL` | Dernière modification dans KPI. |
| `Modifie_par` | `VARCHAR(20) NULL` | Utilisateur KPI de la dernière modification (traçabilité de la décision CNA). |

`Cat` : catégorie d'âge du joueur pour la saison, à titre d'information. La catégorie de surclassement demandée (« U15 → U18 »…),
choisie dans une liste administrée et elle aussi informative, est décrite dans
[PAGE_SURCLASSEMENTS.md](PAGE_SURCLASSEMENTS.md) § 6.

L'import PCE (`PceImportService::insertSurclassementsBatch`) est adapté :
- il écrit explicitement `Source = 'PCE'` (liste de colonnes explicite) ;
- sur clé existante, il **ne modifie que les lignes `Source = 'PCE'`** ; une ligne `KPI` est conservée telle quelle et
  comptée dans le compte rendu d'import (« n surclassements KPI conservés ») ;
- **PCE reste maître de ses surclassements** : après l'import, les lignes `Source = 'PCE'` de la saison **absentes du
  fichier sont supprimées** (nouveau comportement : l'import ne supprimait rien jusqu'ici). Garde-fou : la suppression
  n'a lieu que si la section « surclassements » du fichier a été lue sans erreur ; les lignes `KPI` ne sont jamais supprimées.

## 4. Droits

| Profil | Ligne `KPI` | Ligne `PCE` |
|---|---|---|
| 1 (webmaster) | Créer, modifier, supprimer | Modifier, supprimer **avec alerte** : « Ce surclassement vient de PCE : le prochain import peut écraser votre modification. » |
| 2 (administrateur national) | Créer, modifier, supprimer | Lecture seule |
| 3 et plus | Lecture seule (comme aujourd'hui) | Lecture seule |

Le changement d'état (`DEM` → `VAL` / `REF`) suit les mêmes droits que la modification : profils 1 et 2 sur une ligne `KPI`,
profil 1 seul (avec alerte) sur une ligne `PCE`. Une modification faite par le profil 1 sur une ligne `PCE` **reste `PCE`**
(elle sera donc écrasée si PCE renvoie la ligne) ; une suppression sera recréée par le prochain import si PCE la renvoie. Si une ligne `PCE` existe déjà pour le joueur et la
saison, aucune ligne `KPI` ne peut être créée (clé unique) : le message indique la ligne PCE existante.

## 5. User stories et critères d'acceptation

### Saisie dans KPI (profils 1 et 2)

1. En tant que profil 2, je veux enregistrer le surclassement validé par la CNA pour un joueur et une saison, afin que
   le contrôle de composition l'accepte sans attendre PCE.
   - *Critère* : `POST` crée une ligne `Source = 'KPI'` avec `Statut`, `Date_modif` et `Modifie_par` renseignés ; la ligne apparaît sur la fiche athlète.
2. En tant que profil 2, je veux modifier ou supprimer un surclassement KPI.
   - *Critère* : `PUT` / `DELETE` acceptés sur une ligne `KPI`, refusés (403) sur une ligne `PCE`.
3. En tant que profil 1, je veux corriger un surclassement venu de PCE malgré le risque d'écrasement.
   - *Critère* : `PUT` / `DELETE` sur une ligne `PCE` refusés (409) sans confirmation explicite (champ `confirmOverwriteRisk`), puis acceptés et la ligne reste `PCE`.
4. En tant que profil 3 et plus, je ne vois pas les boutons d'édition ; l'API refuse (403).
5. En tant que gestionnaire, je veux voir l'origine (PCE / KPI) de chaque surclassement sur la fiche athlète et dans la feuille de présence, afin de savoir s'il est modifiable.
5 bis. En tant que profil 2, je veux suivre l'état d'une demande (demandé, validé, refusé) et le faire évoluer à la décision de la CNA, afin de savoir quels joueurs attendent une réponse.
   - *Critères* : création directe en `DEM` ou `VAL` ; passage `DEM` → `VAL` ou `REF` renseigne `Date_decision` ; la liste des surclassements se filtre par état ([PAGE_SURCLASSEMENTS.md](PAGE_SURCLASSEMENTS.md)).
6. En tant que gestionnaire, je veux refuser un second surclassement pour le même joueur et la même saison, avec un message clair (400), afin de respecter la clé unique.

### Protection contre l'import PCE

7. En tant que profil 2, je veux qu'un import PCE n'écrase jamais mes surclassements KPI.
   - *Critère* : import d'un fichier contenant le même `(Matric, Saison)` → la ligne `KPI` est inchangée ; le compte rendu mentionne le nombre de lignes conservées.
8. En tant que gestionnaire, je veux qu'un import PCE continue de créer et mettre à jour les lignes `PCE` (état `VAL`) comme aujourd'hui.
8 bis. En tant que gestionnaire, je veux que PCE reste maître de ses surclassements : un surclassement retiré du fichier PCE disparaît de KPI à l'import.
   - *Critères* : ligne `PCE` absente du fichier → supprimée ; ligne `KPI` absente → conservée ; fichier dont la section surclassements est en erreur → aucune suppression.
9. En tant qu'administrateur, je veux que la migration marque toutes les lignes existantes `PCE` et soit idempotente (`IF NOT EXISTS`).

### Contrôle des compositions, compétitions nationales, saison ≥ 2027

10. En tant que contrôleur, je veux que l'erreur `Surclassement` ne soit levée que si l'âge du joueur figure dans la colonne « demande nécessaire » du tableau § 2 pour la compétition, et qu'aucune ligne `kp_surclassement` à l'état `VAL` n'existe pour la saison (une demande `DEM` ou `REF` ne suffit pas).
    - *Critères* (un test par ligne du tableau) : 15 ans en U18 sans ligne → erreur ; avec ligne `DEM` ou `REF` → erreur ; avec ligne `VAL` → conforme ; 17 ans en U18 → conforme ; 16 ans en N1H sans ligne → erreur ; 17 ans en N1H → conforme ; 21 ans en U21H → conforme ; 15 ans en CFD sans ligne → erreur ; 16 ans en CF15 → hors périmètre du contrôle surclassement ; 45 ans et 62 ans en N2 → conforme sans ligne.
11. En tant que gestionnaire, je veux que les vétérans (V5 et plus) ne soient plus bloqués faute de surclassement dès 2027.
12. En tant que gestionnaire, je veux que la règle reste celle d'aujourd'hui pour les saisons ≤ 2026 (compétitions verrouillées incluses).
13. En tant que gestionnaire, je veux que la copie de composition, l'ajout, le changement de statut et le forçage (profils ≤ 2) suivent le même contrôle, une ligne `KPI` comptant comme une ligne `PCE`.

## 6. Décisions de mise en œuvre

- **Nouvelle règle métier dans le catalogue** ([ADR 0004](../developer/reference/adr/0004-regles-metier-en-catalogues-api2.md)) :
  un catalogue dédié `src/Eligibility/SurclassementRules.php` (classe `final`, documentation de référence et tests unitaires),
  **versionné par saison** sur le modèle de `SuspensionCatalog` : version « jusqu'à 2026 » (liste de compétitions + catégories
  exemptes actuelles, déplacées depuis `PlayerEligibilityRules`) et version « 2027 » (tableau § 2 indexé par code de
  compétition, âges exigeant une demande, `Statut` exigé `VAL`). Il rend, pour une compétition, une saison et un âge, si une
  demande est nécessaire. `PlayerEligibilityChecker::requiresSurclassement` l'appelle ; `PlayerEligibilityRules` garde le
  critère `surclassement` (oui / non par niveau) mais plus les listes.
  Le catalogue a son **descripteur** (`SurclassementRulesDescriber`, code `surclassements`) : il entre dans l'état PDF
  « Règles métier » ([FEATURE_RULES_CATALOG_PDF.md](FEATURE_RULES_CATALOG_PDF.md) § 2) pour validation par le bureau CNA.
  La ligne correspondante est ajoutée au tableau de l'ADR 0004.
- **Date de naissance inconnue** dans une compétition concernée : l'erreur `Surclassement` reste bloquante, comme décidé
  dans CATEGORIE_AGE.md (l'âge ne pouvant être vérifié).
- **API** : `POST` (création, 400 `ALREADY_EXISTS` si la ligne existe), `PUT` (état) et `DELETE` (`?saison=`) sur `/admin/athletes/{matric}/surclassement`, profils ≤ 2 (`ROLE_ADMIN`) ; ligne PCE : 403 `PCE_READ_ONLY` (profil 2) ou 409 `PCE_OVERWRITE_RISK` tant que le profil 1 n'a pas envoyé `confirmOverwriteRisk` ; la fiche athlète renvoie `surclassements` (toutes les saisons, avec source et état).
- **app4** : bloc surclassement de la fiche athlète (page Athlètes) avec création / modification / suppression pour les profils autorisés, badge d'origine et message d'alerte pour le profil 1 sur une ligne PCE ; libellés i18n FR / EN.
- **Miroir à supprimer côté app4** : `app4/composables/usePresencePermissions.ts` (`requiresSurclassement`) recopie les listes de
  compétitions et de catégories exemptes (avec `CFH`, `MCP`, qui ne sont pas dans api2), contrairement à l'ADR 0004 (app4 ne
  réimplémente pas la règle). À l'implémentation, app4 utilise le résultat du contrôle d'api2 et cette fonction disparaît.
- **Docs à mettre à jour à l'implémentation** : PLAYER_ELIGIBILITY_RULES.md (§ 2), PAGE_ATHLETES.md (§ 7.3), PAGE_PRESENCE.md, DROITS_PAR_PROFIL.md, guide utilisateur.

## 7. Impact sur les décisions existantes (à confirmer)

CATEGORIE_AGE.md déclare les surclassements « décisions déclarées, inchangées » et hors périmètre : c'était vrai tant
que PCE en était l'unique source. Cette spec change la **source** et la **règle d'exigence**, pas le calcul de la catégorie
d'âge. Le tableau de `SURCLASSEMENT_EXEMPT_CATEGORIES` (V1 à V4 exemptés, V5+ concernés) disparaît pour les saisons ≥ 2027.

## 8. Décisions et question restante

Validées le 2026-12-21 : une ligne par joueur et par saison (`Cat` informatif) ; profil 1 peut modifier une ligne PCE
avec alerte, au risque de l'écrasement ; PCE maître de ses surclassements (suppression à l'import, § 3) ; état de la
demande suivi dans KPI (§ 3).

**Codes de compétition** (confirmés le 2026-12-21) : U18 = `N18`, U21H = `N21H`, U21D = `N21D`, CF Mixte = `CFM`
(renommage de `CFH` à partir de 2027), les autres gardant leur code (`N1H`, `N1D`, `N2`, `N2D`, `N3`, `CFD`). La version
« jusqu'à 2026 » du catalogue garde `CFH`, la version « 2027 » utilise `CFM`. Le renommage de `CFH` en `CFM` lui-même
(données, autres écrans) n'est pas traité ici : il doit être tracé ailleurs, car d'autres règles listent `CFH`.

Aucune question ouverte : la spec peut être validée.

## 9. Hors périmètre

- Le **formulaire de demande** (saisie par le club, circuit de validation de la commission) : réalisé plus tard ; il créera des lignes `Source = 'KPI'` à l'état `DEM`. Cette spec n'en couvre que le stockage de l'état et sa saisie par les profils 1 et 2.
- Les bornes d'âge des compétitions (`Age_min` / `Age_max`).
