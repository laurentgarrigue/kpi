# Spécification — Affichage des droits dans admin2 (mode droits et matrice)

**Statut : brouillon à valider** (rédigé le 2026-12-28). Aucun code tant que les questions du § 9 ne sont pas tranchées.

Documents liés : [DROITS_PAR_PROFIL.md](DROITS_PAR_PROFIL.md), [PROFILE_ROLES.md](../developer/reference/PROFILE_ROLES.md).

## 1. Besoin

Le profil 1 veut voir, sur chaque fonctionnalité d'admin2 (app4), quels profils y ont accès, sans alourdir
l'interface quotidienne.

Deux moyens :

1. un **mode droits**, désactivé par défaut, qui affiche des pastilles sur les éléments protégés ;
2. une **page matrice des droits**, qui liste toutes les permissions.

Les deux sont alimentés par une **table unique des permissions**, qui décide aussi de l'affichage des éléments :
une pastille ne peut donc pas contredire le comportement d'app4.

## 2. Périmètre

Inclus : app4 (menus, pages, boutons d'action, colonnes, champs et blocs dont la visibilité ou l'activation dépend
du profil ou d'une capacité).

Exclus :
- les contrôles d'api2 (inchangés ; les pastilles décrivent l'interface, pas l'API) ;
- le périmètre (saisons, compétitions, clubs, journées autorisés) et son application ;
- les règles sur les valeurs (ex. quels niveaux un utilisateur peut attribuer à un autre) : elles sont décrites en
  note dans la matrice, sans entrer dans la table ;
- la modification des droits depuis l'interface (la matrice est en lecture seule) ;
- l'export de la matrice.

**Aucun droit ne change** : la migration vers la table est un refactoring à comportement constant. Les écarts
constatés (§ 8) sont reproduits tels quels tant qu'ils ne sont pas arbitrés.

## 3. Table des permissions

`sources/app4/utils/permissions.ts`, sans import Nuxt (testable avec Vitest).

Chaque entrée a :

| Champ | Contenu |
|---|---|
| clé | `<page>.<action>`, ex. `rankings.unpublish` |
| `profiles` | liste explicite des niveaux (1 à 10) |
| `capability` | capacité qui ouvre aussi le droit (`editor`), facultatif |
| `mainProfile` | `true` si le droit se lit sur le profil **principal** et non sur le mandat actif (cas actuel de `isSuperAdmin`) |
| `condition` | clé i18n d'une condition d'état (ex. « compétition au statut ON »), facultatif |
| `labelKey`, `group` | libellé et page, pour la matrice |

La fonction `can(clé)` (composable sur `authStore`) remplace les comparaisons de profil écrites dans les pages et
composants. Elle ne décide que du profil : les conditions d'état (verrou, statut, saison passée) restent dans la page.

Quand un état change la liste des profils (ex. statut d'une compétition en saison passée), la table porte **deux
entrées**. Quand le seuil vient d'api2 (`eligibility.forceMaxProfile`), l'entrée l'indique en condition et affiche la
valeur par défaut (2).

## 4. Mode droits

- Interrupteur « Afficher les droits » dans le menu utilisateur, visible du seul profil principal 1. Il reste visible
  sous un mandat de niveau inférieur, pour vérifier les droits en « simulant » ce profil.
- Désactivé par défaut ; le choix est mémorisé sur l'appareil (`localStorage`).
- Activé : une pastille accompagne chaque élément protégé affiché (entrées de menu, tuiles d'accueil, titres de
  page, boutons, actions en masse, en-têtes de colonne, blocs). Une seule pastille par colonne, pas une par ligne.
- Désactivé : aucune différence de rendu avec aujourd'hui.

### 4.1 Libellé des pastilles

Calculé à partir de `profiles`, jamais saisi à la main.

| Profils | Libellé |
|---|---|
| 1 | `1` |
| 1 à 3 | `≤3` |
| 1 à 8 sauf 7 | `≤8 −7` |
| 1 à 8 et 10 | `≤8 +10` |
| 1, 2, 5, 10 | `≤2 +5 +10` |
| 1, 2 ou capacité Rédacteur | `≤2 +R` |
| droit conditionnel | suffixe `*` |
| droit lu sur le profil principal | suffixe `P` |

### 4.2 Détail

Au survol, au focus clavier ou au toucher : le libellé de l'action, les noms des profils concernés, la condition
éventuelle. La pastille est focalisable, a un `aria-label` équivalent, et n'est jamais imbriquée dans un bouton ou un
lien (la toucher ne déclenche pas l'action).

## 5. Page matrice des droits

- Route `/access-rights`, menu **Administration > Droits > Matrice des droits**.
- Réservée au profil principal 1 (menu et accès direct par URL), indépendamment du mode droits.
- Lignes : toutes les entrées de la table, groupées par page, dans l'ordre du menu.
- Colonnes : libellé, profils 1 à 10 (✅ ou vide), Rédacteur, condition. En-têtes et première colonne fixes au
  défilement.
- Filtres : recherche sur le libellé ; « profil » (ne montre que les droits d'un niveau).
- Un rappel en tête de page : la matrice décrit l'interface d'app4 ; api2 applique ses propres contrôles et le
  périmètre de chaque utilisateur.
- Textes FR et EN, thèmes clair et sombre.

## 6. Critères d'acceptation

### Table et libellés (Vitest `unit`)

| ID | Critère |
|---|---|
| ADM-RGT-01 | `can(clé)` est vrai si et seulement si le profil effectif est dans `profiles`, ou si l'utilisateur a la `capability` de l'entrée. |
| ADM-RGT-02 | Une entrée `mainProfile` est évaluée sur le profil principal, même sous mandat. |
| ADM-RGT-03 | Le libellé respecte chaque ligne du § 4.1. |
| ADM-RGT-04 | Toute entrée a un libellé et un groupe traduits en FR et EN, et toute condition a sa traduction. |
| ADM-RGT-05 | Aucune comparaison de profil ne subsiste dans `pages/`, `components/`, `layouts/`, `middleware/` pour les pages migrées (test qui parcourt les sources, avec liste d'exceptions justifiées : règles sur les valeurs). |
| ADM-RGT-06 | Pour chaque entrée, la liste des profils est égale à celle qu'appliquait le code avant migration (table de référence dans le test). |

### Mode droits (Vitest `nuxt`)

| ID | Critère |
|---|---|
| ADM-RGT-10 | L'interrupteur n'apparaît que pour un profil principal 1, mandat actif ou non. |
| ADM-RGT-11 | Mode désactivé (défaut) : aucune pastille dans le DOM. |
| ADM-RGT-12 | Mode activé : les entrées de menu protégées portent la pastille de leur clé. |
| ADM-RGT-13 | Le choix survit au rechargement ; il est sans effet pour un autre compte non profil 1 sur le même appareil. |
| ADM-RGT-14 | Le détail s'ouvre au survol, au focus et au toucher ; toucher la pastille ne déclenche pas l'action voisine. |

### Matrice (Vitest `nuxt`)

| ID | Critère |
|---|---|
| ADM-RGT-20 | Un profil principal autre que 1 est redirigé vers l'accueil et ne voit pas l'entrée de menu. |
| ADM-RGT-21 | La page affiche une ligne par entrée de la table. |
| ADM-RGT-22 | Le filtre « profil 7 » ne garde que les entrées dont la liste contient 7. |
| ADM-RGT-23 | La recherche filtre sur le libellé traduit, sans tenir compte de la casse ni des accents. |

## 7. Découpage

| Lot | Contenu | Livrable utile seul |
|---|---|---|
| 1 | Table pour les menus, tuiles et accès aux pages ; libellés ; mode droits sur ces éléments ; page matrice | oui |
| 2 | Compétitions, Documents, Équipes, Journées, Matchs, Classements, Statistiques : actions dans la table et pastilles | oui |
| 3 | Présence, Scoring, Scrutineering, pages d'administration et éditorial | oui |

La matrice se remplit au fil des lots ; tant que le lot 3 n'est pas livré, elle affiche la mention « inventaire
partiel ».

### Inventaire du lot 1 (état du code au 2026-12-28)

| Page | Profils (menu) | Redirection si accès direct |
|---|---|---|
| Compétitions, Journées, Classements, Statistiques | ≤8 | non |
| Documents | ≤8 −7 | non |
| Équipes | ≤8 +10 | non |
| Matchs | ≤9 | non |
| Groupes, Événements | ≤2 | non |
| Clubs, Athlètes, Surclassements, Rapports | ≤8 | non |
| Pool arbitres | ≤2 | non |
| Désignations | ≤3 | ≤3 |
| Suspensions | ≤2 | non |
| Copie de système de jeu | ≤2 | contenu masqué au-delà de 2 |
| Opérations | ≤2 | ≤2 |
| Médailles, Classement national des clubs | 1 (profil effectif) | 1 |
| TV | ≤2 | ≤2 |
| Cache événements | ≤2 | ≤2 |
| Utilisateurs | ≤4 | ≤4 |
| Journal | ≤2 | ≤2 |
| Éditorial : articles, pages, médiathèque, formulaires | ≤2 +R | middleware `editorial` |
| Éditorial : menu, accueil, redirections, catégories | 1 (profil principal) | middleware `editorial` |

La colonne « Redirection » est relevée par recherche dans les pages et middlewares ; « non » signifie qu'aucune redirection liée au profil n'y a été trouvée.

## 8. Écarts constatés (à arbitrer, non corrigés par cette fonctionnalité)

Relevés entre [DROITS_PAR_PROFIL.md](DROITS_PAR_PROFIL.md), d'autres specs et le code (relevé non exhaustif) :

| # | Sujet | Documentation | Code |
|---|---|---|---|
| E1 | Profil 9 : consultation Compétitions, Équipes, Documents, Clubs | autorisée | entrées de menu masquées |
| E2 | Verrouiller un match | PAGE_MATCHS : ≤4 | ≤6 |
| E3 | Classements : changer le type / le statut | ≤3 | type ≤2 ; statut ≤3 (≤2 en saison passée) |
| E4 | Événements | page ≤2 | menu ≤2, mais boutons de la page en ≤3 et ≤2, sans redirection |
| E5 | Profil 1 sous mandat : suppression d'événements, structure du site | — | app4 lit le profil principal (boutons visibles), api2 lit le mandat (`ROLE_SUPER_ADMIN`) : 403 probable, à vérifier |

## 9. Questions à trancher

| # | Question | Proposition |
|---|---|---|
| Q-1 | Devenir du tableau manuel DROITS_PAR_PROFIL.md ? | Le garder pour les règles d'api2 et de périmètre ; un test vérifie que ses lignes d'interface concordent avec la table, à partir du lot 3. |
| Q-2 | Quand arbitrer E1 à E5 ? | Avant le lot concerné, chaque correction dans son propre changement. |
| Q-3 | Vérifier aussi la concordance avec api2 ? | Hors de cette fonctionnalité ; à ouvrir comme chantier distinct si souhaité. |
