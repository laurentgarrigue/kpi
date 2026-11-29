# Spécification — Statistiques de jeu étendues : possession, tirs et arrêts

> **Statut** : spec du 2026-11-29. **Possession : implémentée** (§ 8). Tirs et arrêts : la **saisie** est
> livrée (PAGE_SCORING §0.19) ; leurs calculs (§ 4) et la publication (§ 6) sont à implémenter.
>
> **Origine** : étude [SCORING_EXTENDED_STATS_STUDY.md](../developer/in-progress/SCORING_EXTENDED_STATS_STUDY.md)
> (v9). **Saisie** : [PAGE_SCORING.md](PAGE_SCORING.md) §0.18 (côtés, touches gauche / droite du chronomètre de
> tir) et §0.19 (tirs et arrêts en deux touches). **Médailles** : [FEATURE_MATCH_MEDALS.md](public/FEATURE_MATCH_MEDALS.md).
> **Terminologie** : « fait de match » (jamais « événement » seul) ; gauche / droite **vus de la table de marque
> et de l'arbitre principal**.

---

## 1. Objectif

Calculer, **après le match** (étude Q7), des statistiques **par équipe** à partir de ce que la table de marque
saisit déjà, **sans personne de plus** :

| Ordre | Statistique | Source | Statut |
|---|---|---|---|
| 1 | **Possession** : temps, nombre et durée moyenne des possessions, part de chaque équipe | départs du chronomètre de tir (60 s gauche / droite, 40 s, arrêt) + côtés + buts | ✅ § 3 |
| 2 | **Tirs, tirs cadrés, arrêts, % d'arrêts, efficacité** | touches `T` / `A` du secrétaire + buts + 40 s | ⬜ § 4 |

Statistiques **non officielles** : jamais sur la feuille de match, le PDF, ni dans les règles existantes
(médailles, suspensions, désignations).

## 2. Données d'entrée

| Donnée | Où | Note |
|---|---|---|
| **Commandes du chronomètre de tir** | **`scoring_live_shotclock_log`** (nouvelle table, § 7) : période, **temps restant** du chrono de jeu à la commande (ms), commande `START60` / `START40` / `STOP`, côté `L` / `R` (60 s) | écrite par la console à chaque commande (pas aux suspensions automatiques ni aux corrections fines) |
| Côtés du terrain | `scoring_live_state.sides_start`, `sides_overrides` | côtés d'une période = `ScoringRules::sidesFor` |
| Buts | `scoring_live_event` (`kind = GOAL`), `periode`, `temps` = **temps restant** affiché, `team` | même convention de temps que les commandes |
| Tirs et arrêts | `scoring_live_stat` (PAGE_SCORING §0.19) | § 4 |

**Pourquoi le temps restant** : c'est la convention des faits de match (`temps`). Les durées se calculent par
différence, sans connaître la durée de la période, et le chrono arrêté (temps mort, faute) ne compte pas.

## 3. Possession

### 3.1 Règles de calcul

| # | Règle |
|---|---|
| P1 | **Une possession commence** à un **départ 60 s** : l'équipe est celle du **côté** tapé (`L` / `R`), traduite en A / B par les côtés de la période (`sidesFor`). Un départ **40 s** **prolonge** la possession en cours (rebond offensif, même équipe). |
| P2 | **Une possession finit** au départ 60 s suivant, à un **arrêt** du chronomètre de tir (`STOP`, jeu sans possession) ou à la **fin de la période** (temps restant 0). |
| P3 | **Durée** = temps restant au début − temps restant à la fin, en **temps de jeu** (chrono arrêté non compté). |
| P4 | Un 40 s **sans possession en cours** (arrêt juste avant, console rechargée) et un 60 s **sans côté** (source matériel) ne comptent pas. |
| P5 | **Nombre de possessions** d'une équipe = ses départs 60 s ; **durée moyenne** = temps / nombre ; **part** = temps de l'équipe / temps des deux équipes. |

### 3.2 Contrôle par les buts et correction des côtés

| # | Règle |
|---|---|
| P6 | Pour chaque **but** de X, la possession **en cours au moment du but** doit être à X. Sinon : **conflit**. Un but marqué hors possession (après un arrêt) n'est pas contrôlé. |
| P7 | **Côtés inversés pour toute une période** (côté de départ mal réglé, inversion oubliée ou erronée — étude §3.5.3) : si **plus de la moitié** des buts contrôlés d'une période sont en conflit, la période est **recalculée côtés inversés** (`flipped`) ; ses conflits restants sont alors les autres buts. |
| P8 | **Publication** : la possession d'un match est publiée si (a) les côtés ont été **vérifiés** au coup d'envoi (`sides_start` renseigné, PAGE_SCORING D15), (b) au moins **une** possession a été comptée, et (c) chaque période a **au plus `maxConflictsPerPeriod`** conflits (défaut **1**, paramètre `extended_stats.yaml`). Sinon elle est **masquée**, avec la raison (`sides_unchecked`, `no_possession`, `too_many_conflicts`). |

### 3.3 Critères d'acceptation

| # | Étant donné | Quand | Alors |
|---|---|---|---|
| **POS-01** | M1, A à gauche ; `60 L` à 10:00, `60 R` à 9:20, fin de période | je calcule | A : 40 s, 1 possession ; B : 9 min 20 s, 1 possession |
| **POS-02** | `60 L` à 10:00, `40` à 9:40, `60 R` à 9:00 | je calcule | A : 60 s en **une** possession (le 40 s la prolonge) |
| **POS-03** | `60 L` à 10:00, `STOP` à 9:30, `60 R` à 9:00 | je calcule | A : 30 s ; les 30 s entre l'arrêt et le 60 s suivant ne comptent pour personne |
| **POS-04** | `STOP` puis `40` sans 60 s entre les deux | je calcule | le 40 s ne crée aucune possession |
| **POS-05** | M2 (côtés inversés : A à droite), `60 L` | je calcule | la possession est à **B** |
| **POS-06** | `60 L` (A) à 8:00, but de A à 7:45 | je calcule | aucun conflit |
| **POS-07** | M1 : trois buts de B pendant des possessions attribuées à A, aucun but de A | je calcule | la période est **inversée** (`flipped`), les possessions passent à B, 0 conflit |
| **POS-08** | une période avec 1 but en conflit sur 3 | je calcule | pas d'inversion ; 1 conflit ; possession publiée (≤ 1) |
| **POS-09** | une période avec 2 conflits sur 4 buts (pas plus de la moitié) | je calcule | pas d'inversion ; 2 conflits ; possession **masquée** (`too_many_conflicts`) |
| **POS-10** | côtés jamais vérifiés | je calcule | possession **masquée** (`sides_unchecked`) |
| **POS-11** | aucun départ 60 s avec côté | je calcule | possession **masquée** (`no_possession`) |
| **POS-12** | la console tape `/`, `*`, `-`, `+` | je lis `scoring_live_shotclock_log` | une ligne par commande, avec période, temps restant, commande et côté ; aucune pour les suspensions automatiques ni les corrections fines |
| **POS-13** | un match scoré | `GET /admin/scoring/possession/{matchId}` | parts, temps, nombres et durées moyennes par équipe, détail par période (`flipped`, buts contrôlés, conflits), `published` et ses raisons |

## 4. Tirs et arrêts (à implémenter)

| # | Règle |
|---|---|
| S1 | **Tirs** d'une équipe = ses buts + ses `SHOT` + les `SAVE` de l'adversaire (tirs arrêtés par le gardien adverse). **Tirs cadrés** = buts + arrêts subis (le cadre n'a pas de touche, étude Q25). |
| S2 | **Arrêts** d'une équipe = ses `SAVE` ; **% d'arrêts** = arrêts / (arrêts + buts encaissés). **Efficacité** = buts / tirs. **Tirs par possession** = tirs / possessions (§ 3). |
| S3 | **Couverture** (qualité de saisie, sans bénévole) : part des départs **40 s** précédés, dans les **`shotCoverageWindowSeconds`** (défaut **5 s**) de temps de jeu, d'un `SHOT` ou d'un `SAVE`. Sous **`shotCoverageThreshold`** (défaut **80 %**, étude Q12), les tirs et arrêts du match sont **masqués**. |
| S4 | Faits **sans équipe** (possession inconnue, §0.19 T4) : attribués par la possession reconstruite (§ 3) au temps du fait ; sinon écartés. |
| S5 | **Par joueur** (numéro facultatif, §0.19 T5) : tirs par tireur, arrêts par gardien — affichés seulement quand la couverture du match est atteinte. |

Critères **SHS-01 à SHS-08** à écrire avec l'implémentation (un par règle, plus le masquage).

## 5. Paramètres

Fichier `sources/api2/config/packages/extended_stats.yaml` (un seul endroit, comme les seuils des médailles) :

| Paramètre | Défaut | Rôle |
|---|---|---|
| `maxConflictsPerPeriod` | 1 | P8 |
| `shotCoverageThreshold` | 0.8 | S3 |
| `shotCoverageWindowSeconds` | 5 | S3 |

## 6. Publication (à implémenter)

- **Publiques** dès la fin du match (étude Q8), **masquées** quand la qualité n'est pas atteinte (P8, S3) : on
  n'affiche jamais une statistique douteuse, ni sa valeur partielle.
- Surfaces : fiche de match d'app3 et d'app2 (« Possession 58 % / 42 % », tirs, arrêts), statistiques d'équipe
  par compétition. Endpoint public en lecture à définir avec ces pages (`/api2/games/{id}/stats`).
- **Médailles d'équipe** (après une saison de données) : « Maîtrise » (possession), « Efficacité », « Muraille »
  (% d'arrêts), seulement sur les matchs publiés.

## 7. Données

- **`scoring_live_shotclock_log`** (`SQL/migrations/2026-11-29_scoring_live_shotclock_log.sql`, 7ᵉ migration de
  la checklist R0.2) : `id`, `id_match`, `periode`, `remaining_ms`, `command` (`START60` / `START40` / `STOP`),
  `side` (`L` / `R` / NULL), `created_at`. Ajout seul, jamais modifié : c'est l'historique.
- Écrite par **`PUT /admin/scoring/gameTimer`** quand la console envoie, pour le chronomètre de tir,
  `command` (`start60` / `start40` / `stop`), `period` et `remainingMs` ; les autres écritures du chronomètre
  de tir (suspension automatique, correction fine) n'envoient pas `command`.
- Calcul **à la demande** (`App\Scoring\PossessionCalculator`, pur ; `ScoringStatsService` lit les tables) :
  quelques dizaines de lignes par match, rien à stocker tant qu'aucune page publique ne le demande en masse.

## 8. Implémentation (2026-11-29)

- **Possession** : table et écriture (§ 7), `PossessionCalculator` (P1–P8), `ScoringStatsService`,
  `GET /admin/scoring/possession/{matchId}`, paramètres `extended_stats.yaml`, console app4 (commande, période et
  temps restant envoyés avec chaque commande du chronomètre de tir).
- **Tests** : PHPUnit `unit` `PossessionCalculatorTest` (POS-01 à 11, 13 tests) — passés dans l'environnement
  de rédaction avec un exécuteur minimal (PHP 8.3, sans PHPUnit) ; `integration` `ScoringPossessionTest`
  (POS-12, 13) — écrit, **non exécuté** (base de test absente) ; Vitest `shotclockHistory` (charge utile envoyée
  par la console).
- **À faire** : tirs et arrêts (§ 4), publication (§ 6), affichage.
