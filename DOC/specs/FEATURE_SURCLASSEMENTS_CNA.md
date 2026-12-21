# Spécification - Surclassements : demande à la CNA, gestion dans KPI (profils 1 et 2)

## Statut : 📝 SPEC À VALIDER (aucun code écrit) · règle applicable dès la saison 2027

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

| Compétition (règlement) | Âges nécessitant une demande | Âges sans démarche |
|---|---|---|
| Ch. des équipes de Région U13 | — | 12, 13 |
| U15, CF15 | — | 14, 15 |
| U18 | **14, 15** | 16, 17, 18 |
| U21H, U21D | **16** | 17 et plus |
| N1H, N1D, N2, N2D, N3, CF (Mixte) | **16** | 17 et plus |
| CFD | **15, 16** | 17 et plus |

Une case vide du tableau (ex. 13 ans en U18, 12 ou 13 ans en U15) = participation non prévue : ce n'est pas un
surclassement, le contrôle de bornes d'âge de la compétition (`Age_min` / `Age_max`) reste inchangé.

Jusqu'à la saison 2026 incluse, la règle actuelle (`SURCLASSEMENT_COMPETITIONS` / `SURCLASSEMENT_EXEMPT_CATEGORIES`)
s'applique sans changement : les saisons passées et leurs compétitions verrouillées ne bougent pas.

## 3. Données

`kp_surclassement` garde sa clé `(Matric, Saison)` : **au plus un surclassement par joueur et par saison**, venu de PCE
**ou** de KPI. Une migration Doctrine ajoute :

| Colonne | Type | Rôle |
|---|---|---|
| `Source` | `VARCHAR(3) NOT NULL DEFAULT 'PCE'` | `PCE` (import, lecture seule) ou `KPI` (saisi dans KPI). Les lignes existantes deviennent `PCE`. |
| `Date_modif` | `DATETIME NULL` | Dernière modification dans KPI. |
| `Modifie_par` | `VARCHAR(20) NULL` | Utilisateur KPI de la dernière modification (traçabilité de la décision CNA). |

L'import PCE (`PceImportService::insertSurclassementsBatch`) est adapté :
- il écrit explicitement `Source = 'PCE'` (liste de colonnes explicite) ;
- sur clé existante, il **ne modifie que les lignes `Source = 'PCE'`** ; une ligne `KPI` est conservée telle quelle et
  comptée dans le compte rendu d'import (« n surclassements KPI conservés »).

## 4. Droits

| Profil | Ligne `KPI` | Ligne `PCE` |
|---|---|---|
| 1 (webmaster) | Créer, modifier, supprimer | Modifier, supprimer **avec alerte** : « Ce surclassement vient de PCE : le prochain import peut écraser votre modification. » |
| 2 (administrateur national) | Créer, modifier, supprimer | Lecture seule |
| 3 et plus | Lecture seule (comme aujourd'hui) | Lecture seule |

Une modification faite par le profil 1 sur une ligne `PCE` **reste `PCE`** (elle sera donc écrasée si PCE renvoie la ligne) ;
une suppression sera recréée par le prochain import si PCE la renvoie. Si une ligne `PCE` existe déjà pour le joueur et la
saison, aucune ligne `KPI` ne peut être créée (clé unique) : le message indique la ligne PCE existante.

## 5. User stories et critères d'acceptation

### Saisie dans KPI (profils 1 et 2)

1. En tant que profil 2, je veux enregistrer le surclassement validé par la CNA pour un joueur et une saison, afin que
   le contrôle de composition l'accepte sans attendre PCE.
   - *Critère* : `POST` crée une ligne `Source = 'KPI'` avec `Date_modif` et `Modifie_par` renseignés ; la ligne apparaît sur la fiche athlète.
2. En tant que profil 2, je veux modifier ou supprimer un surclassement KPI.
   - *Critère* : `PATCH` / `DELETE` acceptés sur une ligne `KPI`, refusés (403) sur une ligne `PCE`.
3. En tant que profil 1, je veux corriger un surclassement venu de PCE malgré le risque d'écrasement.
   - *Critère* : `PATCH` / `DELETE` sur une ligne `PCE` refusés sans confirmation explicite (champ `confirmOverwriteRisk`), puis acceptés et la ligne reste `PCE`.
4. En tant que profil 3 et plus, je ne vois pas les boutons d'édition ; l'API refuse (403).
5. En tant que gestionnaire, je veux voir l'origine (PCE / KPI) de chaque surclassement sur la fiche athlète et dans la feuille de présence, afin de savoir s'il est modifiable.
6. En tant que gestionnaire, je veux refuser un second surclassement pour le même joueur et la même saison, avec un message clair (400), afin de respecter la clé unique.

### Protection contre l'import PCE

7. En tant que profil 2, je veux qu'un import PCE n'écrase jamais mes surclassements KPI.
   - *Critère* : import d'un fichier contenant le même `(Matric, Saison)` → la ligne `KPI` est inchangée ; le compte rendu mentionne le nombre de lignes conservées.
8. En tant que gestionnaire, je veux qu'un import PCE continue de créer et mettre à jour les lignes `PCE` comme aujourd'hui.
9. En tant qu'administrateur, je veux que la migration marque toutes les lignes existantes `PCE` et soit idempotente (`IF NOT EXISTS`).

### Contrôle des compositions, compétitions nationales, saison ≥ 2027

10. En tant que contrôleur, je veux que l'erreur `Surclassement` ne soit levée que si l'âge du joueur figure dans la colonne « demande nécessaire » du tableau § 2 pour la compétition, et qu'aucune ligne `kp_surclassement` n'existe pour la saison.
    - *Critères* (un test par ligne du tableau) : 15 ans en U18 sans ligne → erreur ; avec ligne → conforme ; 17 ans en U18 → conforme ; 16 ans en N1H sans ligne → erreur ; 17 ans en N1H → conforme ; 15 ans en CFD sans ligne → erreur ; 16 ans en CF15 → hors périmètre du contrôle surclassement ; 45 ans et 62 ans en N2 → conforme sans ligne.
11. En tant que gestionnaire, je veux que les vétérans (V5 et plus) ne soient plus bloqués faute de surclassement dès 2027.
12. En tant que gestionnaire, je veux que la règle reste celle d'aujourd'hui pour les saisons ≤ 2026 (compétitions verrouillées incluses).
13. En tant que gestionnaire, je veux que la copie de composition, l'ajout, le changement de statut et le forçage (profils ≤ 2) suivent le même contrôle, une ligne `KPI` comptant comme une ligne `PCE`.

## 6. Décisions de mise en œuvre

- **Catalogue de règles dans api2** ([ADR 0004](../developer/reference/adr/0004-regles-metier-en-catalogues-api2.md)) :
  le tableau § 2 est une constante dans `PlayerEligibilityRules` (`SURCLASSEMENT_AGES_FROM_2027`, indexée par code de
  compétition), avec `SURCLASSEMENT_RULE_FROM_SEASON = '2027'` sur le modèle de `NATIONAL_PAGAIE_ADVISORY_FROM_SEASON`.
  `PlayerEligibilityChecker::requiresSurclassement` prend l'âge (et non plus la catégorie) pour les saisons ≥ 2027.
  `PlayerEligibilityRulesDescriber` et le PDF du catalogue de règles ([FEATURE_RULES_CATALOG_PDF.md](FEATURE_RULES_CATALOG_PDF.md)) décrivent les deux versions.
- **Date de naissance inconnue** dans une compétition concernée : l'erreur `Surclassement` reste bloquante, comme décidé
  dans CATEGORIE_AGE.md (l'âge ne pouvant être vérifié).
- **API** : routes sous `/admin/athletes/{matric}/surclassement` (`PUT`, `DELETE`), profils ≤ 2, contrôle de la source côté serveur ; la fiche athlète renvoie `source`.
- **app4** : bloc surclassement de la fiche athlète (page Athlètes) avec création / modification / suppression pour les profils autorisés, badge d'origine et message d'alerte pour le profil 1 sur une ligne PCE ; libellés i18n FR / EN.
- **Docs à mettre à jour à l'implémentation** : PLAYER_ELIGIBILITY_RULES.md (§ 2), PAGE_ATHLETES.md (§ 7.3), PAGE_PRESENCE.md, DROITS_PAR_PROFIL.md, guide utilisateur.

## 7. Impact sur les décisions existantes (à confirmer)

CATEGORIE_AGE.md déclare les surclassements « décisions déclarées, inchangées » et hors périmètre : c'était vrai tant
que PCE en était l'unique source. Cette spec change la **source** et la **règle d'exigence**, pas le calcul de la catégorie
d'âge. Le tableau de `SURCLASSEMENT_EXEMPT_CATEGORIES` (V1 à V4 exemptés, V5+ concernés) disparaît pour les saisons ≥ 2027.

## 8. Questions ouvertes

1. **Portée d'une autorisation** : une seule ligne par joueur et par saison suffit-elle (valable pour toutes les compétitions où son âge exige une demande), ou la CNA valide-t-elle compétition par compétition ? Recommandation : une ligne par saison (clé inchangée). Que contient alors `Cat` ? Proposition : la catégorie d'âge du joueur pour la saison, à titre d'information.
2. **Codes de compétition** : correspondance entre les libellés du règlement et les codes KPI (U18 = `N18` ? U21H / U21D = `N21` ? CF Mixte = `CFH` renommé ou nouveau code ?). Le tableau § 2 sera indexé par code après confirmation.
3. **Profil 1 sur ligne PCE** : accepter l'écrasement (choix actuel) ou faire passer la ligne en `KPI` à la modification pour la protéger ? Recommandation : conserver ton choix de départ, avec l'alerte.
4. **Suppression côté PCE** : un surclassement retiré de PCE n'est jamais supprimé de KPI (comportement actuel de l'import) : à conserver ?
5. **Demande en attente** : faut-il suivre l'état « demandé / validé / refusé » dans KPI ? Hors périmètre ici (seule la décision validée est saisie).

## 9. Hors périmètre

- Le workflow de demande lui-même (formulaire du club, circuit de validation de la commission).
- La disparition éventuelle des surclassements de l'import PCE.
- Les bornes d'âge des compétitions (`Age_min` / `Age_max`).
