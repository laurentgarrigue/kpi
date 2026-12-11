# Étude — Calibrage des médailles de match selon leur difficulté (avant la saison 2027)

> **Statut** : étude / aide à la décision. Aucune ligne de code engagée.
> - v1 (2026-12-11) : mesure sur les compétitions nationales 2024, 2025 et 2026, rareté de chaque médaille,
>   sensibilité aux seuils, question des points, autres pistes, paramétrage proposé et questions Q1–Q8.
>
> Spec : [FEATURE_MATCH_MEDALS.md](../../specs/public/FEATURE_MATCH_MEDALS.md) (§ 3.2 catalogue, § 5.4 seuils).
> Calendrier de publication : [PLAN_COMMUNICATION_SAISON_2027.md](PLAN_COMMUNICATION_SAISON_2027.md) § 3.4 (vagues).

## 0. En bref

1. **La difficulté va de 1 à 500.** Une équipe a 81 % de chances de finir un match avec *Fair-play*, 50 % avec
   *Premier but*, mais 0,4 % avec *Remontée* et 0,16 % avec *Marathon*. Rangées par paliers de rareté
   (×3 entre deux paliers), les 24 médailles d'équipe et de joueur se répartissent bien sur **5 niveaux**
   (§ 3). Le niveau d'une médaille est **stable d'une saison à l'autre** : les écarts entre 2024, 2025 et 2026 sont
   faibles.
2. **Quatre seuils sont trop bas** : *Série* (3 buts, 42 % des équipes par match), *Réplique* (30 s, 37 %),
   *Suspense* (3 changements de leader, plus rare que *Chassé-croisé*, l'inverse de l'intention) et *Remontée* /
   *Retour au score* (3 buts d'écart, 7 cas par saison en tout). Et *Fair-play* n'est pas une distinction : 81 % des
   équipes l'obtiennent. Le paramétrage proposé (§ 8) se fait **sans code**, avec les seuils de l'admin.
3. **Des points additionnés ne sont pas conseillés.** Quel que soit le barème (1 point par médaille, points selon
   la rareté, inverse de la fréquence), le total d'un joueur suit **son nombre de buts** (corrélation de rang
   0,86 à 0,92) et celui d'une équipe **son taux de victoires** (0,75 à 0,85) : on recréerait le classement des
   buteurs et le classement, en moins lisible. Avec un barème proportionnel à la rareté, un seul but en or
   compterait plus qu'une saison de triplés.
4. **À la place : afficher la rareté.** Un **niveau de rareté** (1 à 5 étoiles) par médaille, sur le blason et dans
   le catalogue, avec une phrase « obtenue par une équipe sur N par match », recalculée chaque saison. Les médailles
   rares (★★★ et plus) racontent bien autre chose que les buts (corrélation de rang 0,6 seulement) : ce sont elles
   qu'il faut mettre en avant. Pistes complémentaires en § 7 : **paliers** d'une même médaille, **médailles de
   tournoi ou de saison**, **collection** (nombre de médailles différentes).

## 1. Méthode

- **Périmètre** : groupes du site public classés « Compétitions nationales » (`/api2/groups/{saison}`, section 2) des
  saisons **2024, 2025, 2026** : N1H, N1D, N2H, N2D (2024), N3, NDWN2, NDWN3, NEM, N21, N18, N15, CFH, CFD, CF15,
  OPEND et UNSS (2026). Seuls les **matchs validés** sont pris (3 098 feuilles de match), dont **3 055 éligibles**
  (§ 5.1 de la spec).
- **Source** : les feuilles de match publiques (`/api2/game-sheet/{id}`) de la production, le 11/12/2026. La
  production n'a pour l'instant calculé que la saison 2027 (aucune médaille publiée) : les médailles des saisons
  2024–2026 ont été **recalculées hors ligne avec les règles réelles d'api2** (`src/MatchMedals/Rule/*`,
  `MatchTimeline`, `rules_version` 3), alimentées par les feuilles publiques, avec les seuils d'origine de
  `match_medals.yaml`. Les seuils éventuellement modifiés dans l'admin n'ont pas été pris en compte.
- **Approximations** : à temps égal, l'ordre de deux faits est celui de la feuille publique, pas `Id`. Les médailles
  d'**arbitre** ne sont pas mesurées : la feuille publique ne donne pas le numéro de licence des arbitres. Les
  étiquettes de compétition (*Festival*) non plus.
- **Mesure de la difficulté** : la **probabilité qu'une équipe donnée reparte d'un match avec la médaille**, pour
  elle-même ou pour l'un de ses joueurs (« p par équipe-match »). C'est la même échelle pour les médailles
  d'équipe et de joueur, et elle colle à l'intuition (« il y a presque toujours un premier but, rarement un
  quadruplé consécutif »). Pour les médailles de joueur, la probabilité par **joueur-match** (joueur inscrit sur la
  feuille, hors entraîneur) est donnée en plus. Les médailles **T** se mesurent sur les seuls matchs à timeline
  fiable, les médailles **S** sur tous les matchs éligibles.
- **Pas de code dans le dépôt** : les scripts de mesure étaient jetables. La méthode se refait depuis l'onglet
  **Catalogue** de l'admin (colonne *Attributions*) une fois une saison calculée en production (§ 9).

## 2. Les données

| Saison | Matchs éligibles | Timeline fiable | Joueurs-matchs |
|---|---:|---:|---:|
| 2024 | 1 166 | 961 (82 %) | 18 167 |
| 2025 | 1 021 | 814 (80 %) | 14 670 |
| 2026 | 868 | 786 (91 %) | 11 778 |
| **Total** | **3 055** | **2 561 (84 %)** | **44 615** |

Moyenne : **8,2 buts par match** (médiane 8). 262 matchs nuls.

**Fiabilité de la timeline par groupe** (les médailles **T** n'existent que sur ces matchs) : N1H 95 %, N1D 97 %,
N2H 92 %, NEM 89 %, CFH 93 %, CF15 96 %, N15 82 %, N18 81 %, N3 77 %, N2D 57 %, **N21 0 % et UNSS 0 %**. Une équipe
sur dix a moins de 50 % de matchs fiables dans la saison. Ce **biais de saisie** pèse sur toute comparaison entre
équipes qui additionnerait des médailles (§ 6).

## 3. Rareté mesurée de chaque médaille

Paliers de rareté (p par équipe-match, un palier tous les ×3) : **★** ≥ 25 % · **★★** 8 à 25 % · **★★★** 2,5 à 8 % ·
**★★★★** 0,8 à 2,5 % · **★★★★★** < 0,8 %.

| Médaille (seuil actuel) | Portée | Données | Nombre (3 saisons) | Par match | p équipe-match | p joueur-match | 2024 / 2025 / 2026 (p) | Niveau | Part gagnée par le vainqueur |
|---|---|---|---:|---:|---:|---:|---|:-:|---:|
| Fair-play · Fair Play | É | S | 4 948 | 1,62 | **81,0 %** | | 81,6 / 79,4 / 82,0 | ★ | 48 % |
| Premier but · Opener | É, J | T | 2 560 | 1,00 | 50,0 % | 6,8 % | stable | ★ | 70 % |
| But de la victoire · Game Winner | J | T | 2 331 | 0,91 | 45,5 % | 6,2 % | stable | ★ | 100 % |
| Série · Scoring Run (3 buts) | É | T | 2 165 | 0,85 | 42,3 % | | 43,3 / 41,6 / 41,7 | ★ | 92 % |
| Réplique · Bounce Back (30 s) | É, J | T | 1 903 | 0,74 | 37,2 % | 5,0 % | 35,7 / 37,3 / 38,7 | ★ | 44 % |
| Triplé · Hat-trick (3) | J | S | 1 835 | 0,60 | 30,0 % | 4,1 % | stable | ★ | — |
| De bout en bout · Wire to Wire | É | T | 1 122 | 0,44 | 21,9 % | | 23,3 / 21,6 / 20,5 | ★★ | 100 % |
| Large victoire · Big Win (5) | É | S | 948 | 0,31 | 15,5 % | | 16,0 / 15,6 / 14,7 | ★★ | 100 % |
| Supériorité · Powerplay | É, J | T | 667 | 0,26 | 13,0 % | 1,8 % | 13,8 / 13,7 / 11,3 | ★★ | 62 % |
| Quadruplé · Four-goal Haul (4) | J | S | 617 | 0,20 | 10,1 % | 1,4 % | stable | ★★ | — |
| Entrée express · Fast Start (30 s) | J | T | 407 | 0,16 | 8,0 % | 1,1 % | 7,0 / 6,4 / 10,6 | ★★★ | — |
| But de la délivrance · Tiebreaker | J | T | 340 | 0,13 | 6,6 % | 0,9 % | stable | ★★★ | 100 % |
| Cage inviolée · Clean Sheet | É | S | 351 | 0,11 | 5,7 % | | 6,2 / 5,7 / 5,2 | ★★★ | 99 % |
| Triplé consécutif · Natural Hat-trick | J | T | 181 | 0,07 | 3,5 % | 0,5 % | stable | ★★★ | — |
| Infériorité · Shorthanded | É, J | T | 165 | 0,06 | 3,2 % | 0,4 % | 2,9 / 3,3 / 3,6 | ★★★ | 65 % |
| Dernières secondes · Late Winner (30 s) | É, J | T | 82 | 0,03 | 1,6 % | 0,2 % | 1,5 / 1,7 / 1,7 | ★★★★ | 100 % |
| Prolongation · Extra Time | É | S | 76 | 0,02 | 1,2 % | | 1,2 / 1,0 / 1,6 | ★★★★ | 50 % |
| Résistance · Penalty Kill (2) | É | T | 41 | 0,02 | 0,8 % | | 0,7 / 1,1 / 0,6 | ★★★★ | 59 % |
| But en or · Golden Goal | É, J | S | 38 | 0,01 | 0,6 % | 0,09 % | 0,6 / 0,5 / 0,8 | ★★★★★ | 100 % |
| Quadruplé consécutif · Natural Four-goal Haul | J | T | 24 | 0,01 | 0,5 % | 0,06 % | — | ★★★★★ | — |
| Remontée · Comeback (3) | É | T | 20 | 0,008 | 0,4 % | | 0,6 / 0,3 / 0,2 | ★★★★★ | 100 % |
| Retour au score · Fightback (3) | É | T | 20 | 0,008 | 0,4 % | | 0,4 / 0,5 / 0,3 | ★★★★★ | 0 % (nul) |
| Égalisation salvatrice · Lifeline (30 s) | É, J | T | 12 | 0,005 | 0,2 % | 0,03 % | — | ★★★★★ | 25 % |
| Marathon (2 prolongations) | É | S | 10 | 0,003 | 0,16 % | | — | ★★★★★ | 50 % |

Étiquettes de match (p par match) : *Chassé-croisé* (4 égalisations) **4,3 %**, *Partie d'échecs* (≤ 2 buts)
1,8 %, *Suspense* (3 changements de leader) **1,2 %** (1,8 / 1,0 / 0,6 % selon la saison, soit 5 matchs en 2026).

**Par niveau de jeu** (médailles par match) : les compétitions **jeunes** (N15, N18, N21, CF15) donnent nettement plus
de *Triplé* (0,79 contre 0,49 en élite), de *Quadruplé* (0,31 contre 0,14), de *Large victoire* (0,41 contre 0,27)
et de *Triplé consécutif* (0,14 contre 0,05), mais **deux fois moins de buts en supériorité** (0,15 contre 0,30).
Les écarts de niveau entre équipes y sont plus grands.

**Accumulation sur une saison** (joueurs) : en 2025, 236 joueurs ont au moins un triplé, 32 en ont au moins 5, le
premier en a **21** ; 35 joueurs ont au moins 5 buts de la victoire ; personne n'a plus de 10 buts en supériorité.

## 4. Sensibilité aux seuils

p par équipe-match (ou par match pour une étiquette), 3 saisons ; **gras** = seuil actuel.

| Seuil | Valeurs testées → p |
|---|---|
| `scoringRunGoals` (*Série*) | **3 → 42,3 %** · 4 → 23,4 % · 5 → 14,3 % · 6 → 8,9 % · 7 → 5,9 % · 8 → 3,9 % |
| `bounceBackSeconds` (*Réplique*) | 10 s → 4,5 % · 15 s → 9,7 % · 20 s → 18,8 % · **30 s → 37,2 %** · 60 s → 71,1 % |
| `fastStartSeconds` (*Entrée express*) | 10 s → 0,8 % · 15 s → 2,0 % · 20 s → 3,8 % · **30 s → 8,0 %** · 60 s → 26,6 % |
| `comebackDeficit` (*Remontée* / *Retour au score*) | 2 → 2,9 % / 2,5 % · **3 → 0,4 % / 0,4 %** · 4 → 1 cas / 1 cas |
| `lateWindowSeconds` (*Dernières secondes* / *Égalisation salvatrice*) | 15 s → 1,0 % / 0,16 % · **30 s → 1,6 % / 0,23 %** · 60 s → 2,6 % / 0,29 % |
| `bigWinMargin` (*Large victoire*) | 4 → 21,2 % · **5 → 15,5 %** · 6 → 11,7 % · 8 → 5,9 % · 10 → 2,9 % · 12 → 1,3 % |
| `quadrupleGoals` (≥ N buts d'un joueur) | **4 → 10,1 %** · 5 → 3,5 % · 6 → 1,1 % · 7 → 0,3 % · 8 → 0,05 % |
| `hatTrickGoals` | **3 → 30,0 %** · 4 → 10,1 % (*Triplé consécutif* : 3,5 % → 0,5 %) |
| `penaltyKillExclusions` (*Résistance*) | 1 → 7,9 % · **2 → 0,8 %** · 3 → 0,1 % |
| `thrillerLeadChanges` (*Suspense*) | 2 → 6,9 % · **3 → 1,2 %** · 4 → 0,1 % |
| `seesawEqualizers` (*Chassé-croisé*) | 3 → 12,4 % · **4 → 4,3 %** · 5 → 1,1 % · 6 → 0,2 % |
| `chessMatchMaxGoals` (*Partie d'échecs*) | 1 → 0,4 % · **2 → 1,8 %** · 3 → 5,2 % |

*Réplique* est très sensible : en kayak-polo, la remise en jeu après un but provoque beaucoup de buts « en
réplique » dans les 30 s. Sous 15 s, c'est une vraie contre-attaque éclair.

## 5. Diagnostic

1. **Médailles « structurelles »** : *Premier but* et *But de la victoire* sont attribuées dans **presque chaque
   match** (une par match, sauf nul ou timeline non fiable). Elles ne mesurent pas une difficulté : ce sont des
   **jalons** du match, utiles sur la feuille de match (app2), pas des distinctions. Aucun seuil ne les rend rares.
2. **Trop fréquentes pour être des distinctions** : *Fair-play* (81 % : la règle « aucun carton » est la norme),
   *Série* à 3 buts (42 %), *Réplique* à 30 s (37 %). *Triplé* (30 %) l'est aussi, mais son seuil est son nom :
   on ne le change pas, on lui donne un niveau ★.
3. **Seuils « nominaux »** : *Triplé* (3), *Quadruplé* (4) et leurs versions consécutives, *Marathon* (2ᵉ
   prolongation) ont un seuil **qui est leur nom**. Les modifier ferait mentir l'appellation : leur valeur se règle
   par le niveau de rareté, pas par le seuil.
4. **Trop rares pour être lisibles** : *Remontée* et *Retour au score* à 3 buts d'écart (20 cas chacune en
   3 saisons, **3 Remontées en 2026** sur toutes les compétitions nationales), *Égalisation salvatrice* (12),
   *Marathon* (10). Rares peut être voulu (médailles « légendaires ») ; mais une médaille que personne ne voit de la
   saison ne fait pas parler des matchs. *Remontée* est pourtant au **premier lot public** (§ 4 de la spec).
5. **Incohérence d'étiquettes** : *Suspense* (1,2 %) est plus rare que *Chassé-croisé* (4,3 %), alors que *Suspense*
   est l'étiquette publiée et la base de la médaille d'arbitre *Suspense*. Avec 5 matchs en 2026, elle sera
   quasiment invisible.
6. **Médailles du résultat contre médailles du caractère** : *De bout en bout*, *Large victoire*, *Cage inviolée*,
   *Dernières secondes*, *But de la victoire*, *Série* (92 %) vont **presque toujours au vainqueur** ; elles doublent
   le score. *Réplique* (44 %), *Fair-play* (48 %), *Résistance* (59 %), *Supériorité* (62 %), *Infériorité* (65 %)
   et *Retour au score* récompensent aussi les perdants : ce sont elles qui apportent quelque chose que le
   classement ne dit pas.
7. **Effet du niveau** : chez les jeunes, les écarts de niveau gonflent *Triplé*, *Quadruplé* et *Large victoire*.
   Des seuils par catégorie compliqueraient l'explication (« Triplé = 3 buts » partout) : non conseillé.
8. **Biais de saisie** : sans timeline fiable, pas de médaille **T** (N21 et UNSS n'en ont aucune). Pour une
   médaille isolée, c'est sans conséquence ; pour un total, si.
9. **Écart de documentation** : la spec § 3.2 écrit « moins de *60 s* » (*Réplique*) et « *60* dernières secondes »
   (*Dernières secondes*, *Égalisation salvatrice*), alors que les seuils (§ 5.4, `match_medals.yaml`) valent
   **30 s**. Les explications publiques citent la variable, donc le bon chiffre ; seul le tableau de la spec est
   à corriger lors de la prochaine mise à jour de la spec.

## 6. Faut-il des points ?

**Mesure** : pour chaque saison, joueurs ayant au moins 5 matchs et équipes ayant au moins 8 matchs, corrélation de
rang (Spearman) entre le total de médailles et le résultat sportif, selon trois barèmes.

| Total comparé | 2024 | 2025 | 2026 |
|---|---:|---:|---:|
| Joueurs — 1 point par médaille ↔ buts | 0,91 | 0,90 | 0,92 |
| Joueurs — points selon le niveau (★ = 1 … ★★★★★ = 4) ↔ buts | 0,91 | 0,89 | 0,91 |
| Joueurs — points = 1 / fréquence ↔ buts | 0,87 | 0,86 | 0,86 |
| Joueurs — médailles ★★★ et plus ↔ buts | **0,57** | **0,59** | **0,61** |
| Équipes — points par match selon le niveau ↔ taux de victoires | 0,84 | 0,81 | 0,77 |
| Équipes — nombre de médailles différentes ↔ taux de victoires | **0,60** | **0,53** | **0,47** |

**Lecture** :

- Toutes les médailles de joueur viennent d'un **but** : additionnées, avec ou sans pondération, elles reproduisent
  le **classement des buteurs**. Celles des équipes reproduisent le **classement**. Un « classement des médailles à
  points » n'apprend rien de neuf et brouille ce qui existe.
- Un barème proportionnel à la rareté (1 / fréquence) fait d'un seul *But en or* (≈ 160 fois plus rare qu'un
  *Premier but*) l'équivalent d'une saison entière de triplés : c'est une **loterie**, pas un mérite.
- Un barème logarithmique (1 point par palier de rareté) est le compromis classique des jeux (succès, badges), mais il
  ne change presque rien aux classements (0,89–0,91).
- Les totaux pénalisent les équipes dont la feuille de match est mal tenue (§ 2) : à niveau égal, une équipe de N3
  sans temps saisis aurait moins de points qu'une équipe de N2.
- En revanche, **isoler les médailles rares** donne un signal propre (0,6 avec les buts, 0,5–0,66 avec les
  victoires) : c'est là qu'est l'intérêt éditorial des médailles.

**Recommandation** : **pas de points additionnés pour la saison 2027**. Garder les seuils comme réglage principal, et
donner à chaque médaille un **niveau de rareté** affiché, qui sert au tri et à la mise en avant, jamais à un total.
Si un total est voulu plus tard, le faire **par niveau** (« 3 médailles ★★★★ »), pas en points.

## 7. Autres pistes

| Piste | Principe | Intérêt | Coût |
|---|---|---|---|
| **A. Niveau de rareté affiché** (recommandée) | Chaque médaille porte de 1 à 5 étoiles (paliers du § 3), sous le blason et dans la page `/medals`, avec « obtenue par 1 équipe sur N », mesuré sur les saisons calculées. Le tri des médailles (feuille de match, fiche équipe) se fait du plus rare au plus commun. | Répond directement à la question : la valeur se voit, sans arithmétique. Se recalcule seul chaque saison. Ne dépend ni des buts ni du classement. | Petit : une colonne calculée par saison (ou un champ du catalogue), un rendu sur le blason. Spec à amender (§ 3.1, § 7.3). |
| **B. Paliers d'une même médaille** | Une médaille à plusieurs seuils au lieu de plusieurs médailles : *Série* 5 / 7 / 9 buts, *Large victoire* 5 / 8 / 12, *Remontée* 2 / 3, *Réplique* 15 / 10 s, *Triplé* → *Quadruplé* → *Quintuplé*… Seul le palier le plus haut est attribué. | Évite d'empiler *Triplé* + *Quadruplé* + *consécutifs* pour un même exploit ; rend les médailles rares atteignables par étapes. | Moyen : règles et seuils multiples, migration du catalogue, blason à paliers. Pour plus tard (2028). |
| **C. Médailles de tournoi ou de saison** | Distinctions calculées sur un **événement** ou une **saison** : *Fair-play du tournoi* (aucun carton sur tous les matchs de l'équipe), *Triplé ×5 dans la saison*, *Cage inviolée ×3*… | Redonne de la valeur aux médailles de match trop fréquentes (*Fair-play*) ; crée des objectifs de saison. Hors périmètre actuel de la spec (§ 11 : « agrégats de saison »). | Moyen : nouvelle portée « événement / saison », calcul après le dernier match. |
| **D. Collection** | Afficher le **nombre de médailles différentes** obtenues par une équipe ou un joueur (« 9 / 24 »), à la manière d'un album. | Récompense la variété plutôt que le volume ; moins corrélé au résultat (0,47–0,60 pour les équipes). | Faible : agrégat sur les données existantes. Pour les joueurs, encore très lié aux buts (0,87–0,89). |
| **E. Exploit contre plus fort** | Bonus (ou médaille dédiée) quand la médaille est obtenue contre un adversaire mieux classé. | Neutralise l'effet « les forts gagnent toutes les médailles ». | Élevé : demande une mesure de la force des équipes. Pas avant d'avoir A. |
| ~~Seuils par catégorie~~ | Seuils différents pour les jeunes ou par division. | — | Non conseillé : l'explication d'une médaille doit être la même partout ; la rareté (piste A) peut, elle, être affichée par catégorie. |

## 8. Paramétrage proposé pour 2027

Changements faisables **sans code** (onglet **Saisons**, seuils par défaut, profil 1, puis *Recalculer* 2027),
avant la publication de la vague 1. p mesuré sur 2024–2026.

| Seuil | Actuel → proposé | p actuel → p proposé | Niveau | Raison |
|---|---|---|:-:|---|
| `scoringRunGoals` | 3 → **5** | 42,3 % → 14,3 % | ★ → ★★ | Une série de 3 buts arrive dans 69 % des matchs ; à 5, c'est un vrai temps fort (27 % des matchs). |
| `bounceBackSeconds` | 30 → **15** | 37,2 % → 9,7 % | ★ → ★★ | À 30 s, la remise en jeu suffit ; à 15 s, c'est une réplique immédiate. |
| `thrillerLeadChanges` | 3 → **2** | 1,2 % → 6,9 % | ★★★★ → ★★★ | Rend *Suspense* (publiée, et base d'une médaille d'arbitre) visible : environ 60 matchs nationaux par saison au lieu de 10. |
| `seesawEqualizers` | 4 → **5** | 4,3 % → 1,1 % | — | Rétablit l'ordre attendu : *Chassé-croisé* plus rare que *Suspense*. Non publiée : sans urgence. |
| `comebackDeficit` | 3 → **2** (voir Q3) | 0,4 % → 2,9 % (*Remontée*) | ★★★★★ → ★★★ | *Remontée* est au premier lot public : environ 50 par saison au lieu de 7, sur une moyenne de 8 buts par match, 2 buts d'écart est déjà un vrai retard. |
| `bigWinMargin` | 5 (inchangé, voir Q4) | 15,5 % | ★★ | Acceptable ; 8 buts donnerait 5,9 % (★★★) si l'on veut une médaille plus rare. |
| `fastStartSeconds`, `lateWindowSeconds`, `penaltyKillExclusions`, `marathonOvertimes`, `hatTrickGoals`, `quadrupleGoals`, `chessMatchMaxGoals` | inchangés | — | — | Rareté déjà marquée, ou seuil qui est le nom de la médaille. |

Et côté publication (sans recalcul), en cohérence avec les vagues du plan de communication :

- **Fair-play** : **ne pas publier** la version « match » (81 %), aujourd'hui prévue sur app3 en vague 4 ; la
  redéfinir à l'échelle du tournoi (piste C) pour 2028.
- **Premier but**, **But de la victoire** : publier comme **jalons du match** sur la feuille de match (app2),
  derniers dans l'ordre d'affichage ; pas dans les mises en avant.
- **Tiebreaker** : reste non publiée (6,6 %, se confond avec *But de la victoire*).
- Les vagues « des plus rares aux plus fréquentes » du plan restent valables ; avec les seuils proposés, *Série* et
  *Réplique* passent sous la barre de 0,2 médaille par équipe-match et peuvent être publiées plus tôt.

## 9. Mesurer à nouveau

- Le **même calcul** se lit dans l'admin, onglet **Catalogue**, colonne *Attributions* (médailles par match et
  matchs mesurés), une fois une saison calculée en production. Pour 2024–2026 : *Calculer* chaque saison (profil 1),
  puis lire la colonne avec les compétitions nationales comme contexte de travail. C'est la vérification
  « fréquences à remesurer sur la prod » (C33) du plan de communication.
- Les fréquences ci-dessus sont **par équipe-match** ; la colonne de l'admin est **par match** : diviser par 2 pour
  comparer une médaille d'équipe.
- Les médailles d'arbitre, non mesurées ici, se lisent de la même façon dans l'admin.

## 10. Questions

| # | Question | Proposition |
|---|---|---|
| Q1 | Des **points** additionnés par médaille ? | **Non** pour 2027 (§ 6). |
| Q2 | Afficher un **niveau de rareté** (piste A) ? Avec quel symbole (étoiles, nombre « 1 sur N », les deux) ? | Oui, étoiles + « 1 équipe sur N » ; demande un amendement de la spec et un peu de code (après validation). |
| Q3 | *Remontée* / *Retour au score* : **2 buts** (≈ 50 par saison, lisible) ou **3 buts** (≈ 7, légendaire) ? | 2 buts pour 2027 ; la piste B (paliers 2 / 3) pour 2028. |
| Q4 | *Large victoire* : garder 5 buts (★★) ou passer à 8 (★★★) ? | Garder 5 : médaille non publiée avant la vague 4. |
| Q5 | Seuils de *Série* (5) et *Réplique* (15 s) proposés au § 8 : validés ? | Oui. |
| Q6 | *Suspense* à 2 changements de leader, *Chassé-croisé* à 5 égalisations ? | Oui. |
| Q7 | *Fair-play* : retirer la version « match » de la vague 4 et la redéfinir par tournoi en 2028 ? | Oui. |
| Q8 | Médailles de **tournoi / saison** (piste C) et **collection** (piste D) : à spécifier pour 2028 ? | Oui, après une saison de recul sur les médailles de match. |
