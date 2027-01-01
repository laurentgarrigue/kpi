# Étude — Calibrage des médailles de match selon leur difficulté (avant la saison 2027)

> **Statut** : étude / aide à la décision. Aucune ligne de code engagée.
> - v1 (2026-12-11) : mesure sur les compétitions nationales 2024, 2025 et 2026, rareté de chaque médaille,
>   sensibilité aux seuils, question des points, autres pistes, paramétrage proposé et questions Q1–Q8 ;
> - **v2 (2026-12-11)** : décisions du propriétaire (Q1–Q8, § 10), pistes **A, B, C et D retenues dès 2027**
>   (§ 7), **seuils 2027 arrêtés** et comparés au paramétrage initial (§ 8), **jeunes : ne pas inciter à écraser
>   l'adversaire** (§ 7.2, mesures et règle du « match disputé »), nouvelles questions Q9–Q15 ;
> - **v3 (2026-12-11)** : décisions Q9–Q15 ; la règle du « match disputé » est **remplacée** par une **liste
>   « esprit sportif »** de compétitions par saison, où les médailles de domination n'existent pas (§ 7.2) ;
>   médaille *Jeu collectif* mesurée ; **vagues de publication revues selon les étoiles** (§ 8.1) ; Q16–Q19 ;
> - **v4 (2026-12-11)** : décisions Q16–Q19 ; *Cage inviolée* reste attribuée dans la liste « esprit sportif » ;
>   **badge « Esprit sportif »** sur ces compétitions dans les rubriques médailles (§ 7.2). Plus aucune question ouverte.
>
> Spec : [FEATURE_MATCH_MEDALS.md](../../../specs/public/FEATURE_MATCH_MEDALS.md) (§ 3.2 catalogue, § 5.4 seuils).
> Calendrier de publication : [PLAN_COMMUNICATION_SAISON_2027.md](../../in-progress/PLAN_COMMUNICATION_SAISON_2027.md) § 3.4 (vagues).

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

**Décisions du 11/12/2026** (§ 10) : pas de points ; **étoiles**, catalogue de l'admin triable dans les deux sens ;
seuils 2027 du § 8 (*Remontée* reste à 3 buts) ; *Fair-play* de match non publiée en 2027 ; pistes **A** (étoiles)
et **B** (paliers) tout de suite, **C** (médailles de groupe ou de saison) et **D** (collection) dès 2027 ; pour les
**jeunes**, ne pas récompenser l'écrasement d'un adversaire plus faible : une **liste « esprit sportif »** de
compétitions par saison où les médailles de domination n'existent pas, et une médaille *Jeu collectif* (§ 7.2) ;
**vagues** revues selon les étoiles : aucune ★ publiée (§ 8.1).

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
   Des seuils par catégorie compliqueraient l'explication (« Triplé = 3 buts » partout) : non conseillé. Le vrai
   sujet est ailleurs : ne pas **récompenser l'écrasement** d'un adversaire plus faible (§ 7.2).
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

## 7. Pistes retenues

| Piste | Décision (11/12/2026) | Principe | Calcul |
|---|---|---|---|
| **A. Niveau de rareté affiché** | **Retenue, 2027** | 1 à 5 étoiles par médaille (paliers du § 3), sous le blason, dans la page `/medals` et dans le catalogue de l'admin, avec « obtenue par 1 équipe sur N ». Les médailles s'affichent de la plus rare à la plus commune. Dans le catalogue de l'admin, nouvelle colonne **Étoiles** et **tri dans les deux sens** sur *Type*, *Données*, *Attributions {saison}*, *Statut* et *Étoiles* (Q9). | Avec les seuils de la saison (§ 7.1). |
| **B. Paliers d'une même médaille** | **Retenue, 2027** (Q15), sans les paliers hauts dans la liste « esprit sportif » (§ 7.2) | Une médaille à plusieurs seuils ; seul le palier le plus haut est attribué (§ 7.1). | Au fil de l'eau, comme aujourd'hui. |
| **C. Médailles de groupe ou de saison** | **Retenue, 2027** | Distinctions calculées sur un **groupe** (toutes les phases d'une compétition, ex. toutes les poules de N3) ou sur la **saison** : *Fair-play du groupe*, *Muraille* (cages inviolées répétées), *Régularité*… (§ 7.1). | **En fin de saison** ou **sur action de l'administrateur** (profil 1). |
| **D. Collection** | **Retenue, 2027** | Nombre de médailles différentes obtenues par une équipe ou un joueur (« 9 / 24 »). | **En fin de saison.** |
| **E. Exploit contre plus fort** | Plus tard | Bonus quand la médaille est obtenue contre un adversaire mieux classé. | Demande une mesure de la force des équipes. |
| **Seuils par catégorie** | **Non** | Remplacés par une **liste « esprit sportif »** de compétitions, par saison, où les médailles de domination ne sont pas attribuées (§ 7.2) : une médaille garde la même définition partout où elle existe. | — |

### 7.1 À spécifier pour chaque piste

**A — étoiles.**

- Le niveau dépend du seuil : changer `scoringRunGoals` change la rareté de *Série*. Le niveau se fixe donc **par
  saison**, avec ses seuils (copie dans `kp_medal_season`, comme les seuils), pour que les étoiles d'une saison
  passée ne bougent pas.
- **Source de la rareté** : pour 2027, une saison qui commence, la mesure de cette étude (2024–2026, recalculée avec
  les seuils 2027 du § 8). Les saisons suivantes : la mesure des saisons précédentes calculées, rafraîchie en fin
  de saison. Pas de recalcul en cours de saison : une médaille ne doit pas perdre une étoile en mars.
- **Échelle** : p par équipe-match, paliers ×3 (§ 3), pour les médailles d'équipe et de joueur. Les étiquettes et
  les médailles d'arbitre se mesurent par match.
- **Catalogue de l'admin** : colonne **Étoiles** ajoutée ; tri **croissant ou décroissant** (clic sur l'en-tête)
  sur *Type*, *Données*, *Attributions {saison}*, *Statut* et *Étoiles* (Q9).

**B — paliers.** Les paliers ne s'appliquent qu'aux médailles dont le seuil n'est pas le nom. Seul le plus haut
palier atteint est attribué, une fois. Proposition, mesurée sur 2024–2026 (p par équipe-match) :

| Médaille | Palier 1 | Palier 2 | Palier 3 | Liste « esprit sportif » (§ 7.2) |
|---|---|---|---|---|
| *Série* | 5 buts — 14,3 % ★★ | 7 buts — 5,9 % ★★★ | 9 buts — 2,6 % ★★★ | Palier 1 seulement |
| *Réplique* | 15 s — 9,7 % ★★ | 10 s — 4,5 % ★★★ | 5 s — 1,0 % ★★★★ | Sans changement |
| *Entrée express* | 15 s — 2,0 % ★★★★ | 10 s — 0,8 % ★★★★ | — | Sans changement |
| *Résistance* | 2 exclusions — 0,8 % ★★★★ | 3 exclusions — 0,1 % ★★★★★ | — | Sans changement |
| *Buteur* (*Triplé* → *Quadruplé* → *Quintuplé*) | 3 buts — 30 % ★ | 4 buts — 10,1 % ★★ | 5 buts — 3,5 % ★★★ | Palier 1 seulement (*Triplé*) |
| *Large victoire* | 5 buts — 15,5 % ★★ | — | — | **Non attribuée** |

- *Triplé* et *Quadruplé* deviennent les paliers d'une même médaille : on ne cumule plus *Triplé* + *Quadruplé* pour
  4 buts. Même chose pour les versions consécutives. Les noms restent (« Triplé », « Quadruplé »).
- *Remontée* reste à **3 buts** (Q3) : pas de palier, la médaille est déjà ★★★★★ (4 buts : 1 cas en 3 saisons).
- *Large victoire* n'a **pas de palier** : récompenser un écart de 8 puis de 12 buts pousse à écraser l'adversaire,
  chez les jeunes comme ailleurs.

**C — médailles de groupe ou de saison.** Périmètre **groupe** (toutes les compétitions d'un groupe, toutes phases
comprises) ou **saison** (toutes les compétitions nationales d'une équipe ou d'un joueur). Mesure 2024–2026 de la
première candidate, *Fair-play du groupe* (aucun carton sur tous les matchs du groupe, au moins 4 matchs) :
**35 %** des équipes de jeunes (43 sur 123), **11 %** des autres (31 sur 281). C'est une vraie distinction, et elle
valorise l'esprit sportif là où il compte (§ 7.2). Autres candidates, à mesurer dans la spec : *Muraille* (au moins
N cages inviolées), *Régularité* (une médaille ★★★ ou plus dans N matchs), *Sans faute* (aucune défaite du groupe).
Calcul en fin de saison, ou par un bouton *Calculer les médailles de groupe* de l'onglet **Saisons** (profil 1),
après le dernier match d'un groupe.

**D — collection.** En fin de saison : par équipe et par joueur, médailles différentes obtenues sur les médailles
actives et publiées. Plus utile pour les équipes (corrélation 0,47 à 0,60 avec les victoires) que pour les joueurs
(0,87 à 0,89 avec les buts, § 6).

### 7.2 Jeunes et féminines : récompenser le jeu, pas l'écart

Chez les jeunes (N15, N18, N21, CF15, UNSS), les écarts sont plus grands : **41 %** des matchs finissent avec au
moins 5 buts d'écart (26 à 27 % ailleurs), **19 %** avec au moins 8 (9 à 10 %). Une bonne part des médailles de
buts se gagne dans ces matchs déséquilibrés :

| Médaille (seuils actuels) | Jeunes, tous matchs | Jeunes, écart < 5 | Autres, tous matchs | Autres, écart < 5 |
|---|---:|---:|---:|---:|
| *Triplé* | 39,5 % | 16,0 % | 26,2 % | 12,5 % |
| *Quadruplé* | 15,6 % | 5,1 % | 7,9 % | 2,5 % |
| *Triplé consécutif* | 6,8 % | 3,1 % | 2,4 % | 1,0 % |
| *Série* (3 buts) | 48,8 % | 24,3 % | 40,1 % | 22,5 % |
| *De bout en bout* | 23,8 % | 9,7 % | 21,3 % | 11,3 % |
| *Cage inviolée* | 6,5 % | 1,0 % | 5,4 % | 1,8 % |
| *Large victoire* | 20,6 % | — | 13,4 % | — |

(p par équipe-match ; « écart » = écart final au score.)

#### Règle du « match disputé » : écartée (Q10)

La v2 proposait de n'attribuer ces médailles que si l'écart final était inférieur à 5 buts. Elle est **difficile à
expliquer** : « pourquoi notre triplé ne compte pas ? », « pourquoi l'autre équipe a eu la médaille et pas nous,
avec une victoire plus serrée ? ». Une médaille qui existe mais se refuse selon le score du match crée plus de
questions qu'elle n'en règle.

#### Proposition : une liste « esprit sportif » de compétitions

Le principe : **une médaille existe ou n'existe pas dans une compétition**, pour toutes ses équipes, mais elle ne se
refuse jamais au cas par cas.

1. **Une liste de codes de compétition par saison** (Q11), réglée par le profil 1 dans l'onglet **Saisons**, à côté
   des seuils, et copiée avec eux dans `kp_medal_season` (une saison passée garde sa liste). Exemple pour 2027 :
   N15, N18, N21, CF15, UNSS et N2D (féminines). Le nom « esprit sportif » plutôt que « jeunes » : la liste peut
   inclure des compétitions féminines ou de développement.
2. Dans ces compétitions, les **médailles de domination ne sont pas attribuées** : *Large victoire*, les
   **paliers 2 et 3** de *Série* (7 et 9 buts) et de *Buteur* (*Quadruplé*, *Quintuplé*), et *Quadruplé consécutif*.
   Le palier 1 reste (*Série* 5 buts, *Triplé*). *Cage inviolée* **reste attribuée** (Q16) : bien défendre n'est
   pas contraire à l'esprit sportif.
3. **Un badge « Esprit sportif »** (Q17) sur ces compétitions, **dans toutes les rubriques médailles** : statistiques
   de médailles de la compétition et de l'événement (app2, app3), médailles de la page équipe d'app2, feuille de
   match d'app2, page `/medals` (liste des compétitions concernées), et dans l'admin (catalogue, statistiques). **Au
   survol** (ou au toucher sur mobile), son explication, générée depuis la liste des médailles exclues de la saison :
   « Compétition Esprit sportif : pas de médaille *Large victoire*, *Quadruplé*, *Quintuplé*, *Quadruplé
   consécutif*, ni de *Série* de 7 buts ou plus. On y récompense le jeu, pas l'écart. » Toutes les équipes d'une même
   compétition ont les mêmes règles : la question « pourquoi eux et pas nous ? » ne se pose pas.
4. Les médailles de **caractère** restent et sont mises en avant sur les pages de ces compétitions : *Réplique*,
   *Résistance*, *Infériorité*, *Retour au score*, *Remontée*, *Égalisation salvatrice*, *Supériorité*, le
   **Fair-play du groupe** (piste C, 35 % des équipes de jeunes sans carton sur tout un groupe) et **Jeu collectif**
   (ci-dessous).
5. Les médailles non attribuées dans une compétition de la liste n'apparaissent ni sur ses feuilles de match ni dans
   ses statistiques ; la **collection** (piste D) d'une équipe se compte sur les médailles qui existent dans ses
   compétitions (« 9 / 19 » au lieu de « 9 / 24 »).

Effet mesuré chez les jeunes : *Large victoire* (20,6 % des équipes-matchs) et *Quadruplé* et plus (15,6 %)
disparaissent ; *Triplé* (39,5 %), *Série* palier 1 et *Cage inviolée* (6,5 %) restent.

L'incitation à « écraser » disparaît là où elle pèse : il n'y a plus rien à gagner à creuser l'écart au-delà de
5 buts, ni à faire marquer toujours le même joueur.

#### Jeu collectif (Q13)

Une médaille d'équipe *Jeu collectif · Team Play* : **au moins N buteurs différents** dans le match (hors
entraîneur). Mesure 2024–2026, p par équipe-match :

| Seuil | Jeunes | Autres | Part gagnée par le vainqueur |
|---|---:|---:|---:|
| 4 buteurs | 27,6 % ★ | 25,7 % ★ | 87–89 % |
| **5 buteurs** | **12,4 % ★★** | **10,3 % ★★** | 96–98 % |
| 6 buteurs | 4,3 % ★★★ | 2,9 % ★★★ | 100 % |

Elle va surtout au vainqueur, mais elle **change la façon de gagner** : dans un match déséquilibré, faire marquer
tout le monde plutôt que son meilleur buteur est justement le comportement à encourager. Proposition : seuil
**5 buteurs** (★★), nouveau seuil `teamPlayScorers`, attribuée **partout**, mise en avant dans la liste « esprit
sportif ». Données **S** (les buteurs suffisent, pas besoin des temps) : elle existe aussi en N21 et UNSS, sans
timeline.

## 8. Seuils 2027 arrêtés

Décidés le 11/12/2026 (Q3 à Q7). À saisir dans l'onglet **Saisons** (seuils par défaut, profil 1), puis
*Recalculer* 2027 avant la publication de la vague 1. La colonne « Paramétrage initial » reprend les seuils que tu
avais préparés avant l'étude (capture de l'admin) ; p mesuré sur 2024–2026.

| Seuil | Origine (`yaml`) | Paramétrage initial | **2027 arrêté** | p avec le seuil 2027 | Niveau | Raison |
|---|---|---|---|---|:-:|---|
| `scoringRunGoals` (*Série*) | 3 | 4 | **5** | 14,3 % | ★★ | À 4, encore 23 % des équipes et 43 % des matchs ; à 5, un vrai temps fort (Q5). |
| `bounceBackSeconds` (*Réplique*) | 30 | 15 | **15** | 9,7 % | ★★ | Une réplique immédiate, pas la simple remise en jeu (Q5). |
| `fastStartSeconds` (*Entrée express*) | 30 | 15 | **15** | 2,0 % | ★★★★ | Ton choix, conservé : environ 35 par saison sur les nationales (Q14). |
| `thrillerLeadChanges` (*Suspense*) | 3 | 3 | **2** | 6,9 % des matchs | ★★★ | Rend *Suspense* visible : environ 60 matchs nationaux par saison au lieu de 10 (Q6). |
| `seesawEqualizers` (*Chassé-croisé*) | 4 | 4 | **5** | 1,1 % des matchs | ★★★★ | *Chassé-croisé* redevient plus rare que *Suspense* (Q6). |
| `comebackDeficit` (*Remontée*, *Retour au score*) | 3 | 3 | **3** | 0,4 % | ★★★★★ | Médaille légendaire, aussi par défaut (Q3). |
| `bigWinMargin` (*Large victoire*) | 5 | 5 | **5** | 15,5 % | ★★ | Q4, Q12. |
| `lateWindowSeconds`, `marathonOvertimes`, `penaltyKillExclusions`, `hatTrickGoals`, `quadrupleGoals`, `goalFestTopPercent`, `chessMatchMaxGoals`, `goalTimingSliceSeconds` | 30, 2, 2, 3, 4, 10, 2, 120 | identiques | **inchangés** | — | — | Rareté déjà marquée, ou seuil qui est le nom de la médaille. |

Ton paramétrage initial allait dans le bon sens (*Réplique*, *Entrée express*) ; l'étude va plus loin sur *Série*
(5 au lieu de 4) et corrige l'ordre *Suspense* / *Chassé-croisé*.

### 8.1 Vagues de publication selon les étoiles

Les vagues du plan de communication ([§ 3.4](../../in-progress/PLAN_COMMUNICATION_SAISON_2027.md)) allaient « des plus rares aux plus
fréquentes ». Avec les étoiles, la règle devient : **pas de ★**, d'abord les **★★★ et ★★★★** (assez rares pour
valoir quelque chose, assez fréquentes pour avoir des exemples réels dès la J1), les **★★★★★ présentées comme
« à débloquer »**, puis les **★★**, et les médailles de groupe et de saison quand les groupes se terminent.

Volume attendu sur une journée nationale d'environ 100 matchs (p par équipe-match × 200 équipes-matchs, × 0,84 pour
les médailles qui demandent une timeline fiable), avec les seuils 2027 :

| Vague | Date (plan) | Médailles publiées (app2 + app3) | Étoiles | Par journée de 100 matchs | Code nécessaire avant |
|---|---|---|---|---|---|
| **1 — Révélation** | Semaine du 15/03, après la J1 | *Cage inviolée* (11), *Triplé consécutif* (6), *Infériorité* (5), *Entrée express* (3), *Dernières secondes* (3), *Prolongation* (2), *Résistance* (1), étiquette *Suspense* (6 matchs) + classements *Médailles des joueurs* et *des équipes* | ★★★ et ★★★★ | ≈ 30 médailles, 6 matchs étiquetés | **A** (étoiles) |
| **1 bis — Légendaires « à débloquer »** | Même semaine | *But en or*, *Quadruplé consécutif*, *Remontée*, *Retour au score*, *Égalisation salvatrice*, *Marathon* : visibles dans le catalogue public avec leurs ★★★★★, **sans titulaire au départ** | ★★★★★ | ≈ 4 au total, souvent 0 | A |
| **2 — Les temps forts** | J2 (avril) | *Série* palier 1 (24), *Réplique* (16), *Supériorité* (22), *De bout en bout* (37), *Buteur* paliers 2 et 3 (*Quadruplé*, *Quintuplé* : 20), *Large victoire* (31, hors liste), **Jeu collectif** (≈ 22) ; paliers 2 et 3 de *Série* | ★★ (paliers ★★★) | ≈ 170 | **B** (paliers), liste « esprit sportif », *Jeu collectif* |
| **3 — Les arbitres** | Mai-juin | Médailles d'arbitre et statistiques *Matchs arbitrés*, *Médailles des arbitres* (inchangé) ; étiquettes *Chassé-croisé* et *Partie d'échecs* si l'on veut | à mesurer dans l'admin ; étiquettes ★★★★ | — | — |
| **4 — Fin des groupes et de saison** | À la fin de chaque groupe, puis fin de saison (avant les Europe pour les groupes terminés) | **Médailles de groupe** (*Fair-play du groupe*, *Muraille*…) calculées à la fin d'un groupe ou à la demande ; **collection** en fin de saison | — | une par groupe | **C**, **D** |
| Jamais publiées en 2027 | — | *Premier but*, *But de la victoire*, *Triplé* seul (palier 1 de *Buteur*), *Fair-play* de match, *But de la délivrance* | ★ (et ★★★ pour *Délivrance*, qui se confond avec *But de la victoire*) | — | — |

**Les ★ ne sont pas activées**, comme tu le pressentais : *Premier but* et *But de la victoire* tombent dans
presque chaque match, *Triplé* et *Fair-play* de match pour 30 % et 81 % des équipes. Les montrer comme des médailles
dévaluerait les autres. Elles restent **calculées** (étoiles, statistiques *Premier but gagnant*, collection) mais
non publiées ; la feuille de match d'app2 montre déjà les buts et les buteurs.

Les ★★★★★ annoncées « à débloquer » dès la révélation donnent une raison de suivre chaque journée : le premier
*But en or* ou la première *Remontée* de la saison devient une actualité à part entière (publication dédiée).

Les étoiles des médailles d'**arbitre** ne sont pas mesurées par cette étude (§ 1) : à lire dans l'admin avant la
vague 3.

## 9. Mesurer à nouveau

- Le **même calcul** se lit dans l'admin, onglet **Catalogue**, colonne *Attributions* (médailles par match et
  matchs mesurés), une fois une saison calculée en production. Pour 2024–2026 : *Calculer* chaque saison (profil 1),
  puis lire la colonne avec les compétitions nationales comme contexte de travail. C'est la vérification
  « fréquences à remesurer sur la prod » (C33) du plan de communication.
- Les fréquences ci-dessus sont **par équipe-match** ; la colonne de l'admin est **par match** : diviser par 2 pour
  comparer une médaille d'équipe.
- Les médailles d'arbitre, non mesurées ici, se lisent de la même façon dans l'admin.

## 10. Décisions et questions

### 10.1 Décidé le 11/12/2026

| # | Question | Décision |
|---|---|---|
| Q1 | Des **points** additionnés par médaille ? | **Non.** |
| Q2 | Afficher un **niveau de rareté** (piste A) ? | **Oui, en étoiles** ; le catalogue de l'admin est **classé par nombre d'attributions**. |
| Q3 | *Remontée* / *Retour au score* : 2 ou 3 buts ? | **3 buts**, pour 2027 et par défaut. |
| Q4 | *Large victoire* : 5 ou 8 buts ? | **5.** |
| Q5 | *Série* à 5 buts, *Réplique* à 15 s ? | **Oui.** |
| Q6 | *Suspense* à 2 changements de leader, *Chassé-croisé* à 5 égalisations ? | **Oui.** |
| Q7 | *Fair-play* de match retirée de la publication ? | **Oui, pour 2027.** |
| Q8 | Médailles de groupe ou de saison (C) et collection (D) ? | **Oui, dès 2027** : C sur un groupe (toutes phases) ou une saison, en fin de saison ou à la demande de l'administrateur ; D en fin de saison. A et B **immédiatement**. |
| — | Seuils par catégorie ? | **Non**, mais chez les jeunes, ne pas inciter les équipes fortes à écraser les plus faibles et privilégier l'esprit sportif (§ 7.2). |

### 10.2 Décidé le 11/12/2026 (suite)

| # | Question | Décision |
|---|---|---|
| Q9 | Tri du catalogue de l'admin ? | **Dans les deux sens** sur *Type*, *Données*, *Attributions {saison}*, *Statut* et *Étoiles* (nouvelle colonne). |
| Q10 | Règle du « match disputé » ? | **Écartée**, trop difficile à expliquer ; remplacée par la **liste « esprit sportif »** (§ 7.2). |
| Q11 | Quelles compétitions sont concernées ? | **Une liste de codes par saison** (peut inclure N2D, féminines). |
| Q12 | Quel écart ? | **`bigWinMargin`** (5). Avec la liste « esprit sportif », plus aucune règle ne dépend de l'écart, sauf *Large victoire* elle-même. |
| Q13 | Médaille *Jeu collectif* ? | **Oui** (§ 7.2). |
| Q14 | *Entrée express* à 15 s ? | **Oui.** |
| Q15 | Paliers *Série* 5 / 7 / 9 et *Buteur* 3 / 4 / 5, *Large victoire* sans palier ? | **Oui.** |
| Q16 | Médailles non attribuées dans la liste « esprit sportif » ? | **Oui**, *Large victoire*, paliers 2 et 3 de *Série* et de *Buteur*, *Quadruplé consécutif* ; **sauf *Cage inviolée***, qui reste. |
| Q17 | Liste 2027 ? | **N15, N18, N21, CF15, UNSS, N2D**, + un **badge « Esprit sportif »** sur ces compétitions dans les rubriques médailles, explication au survol (§ 7.2). |
| Q18 | *Jeu collectif* à 5 buteurs (★★) ? | **Oui**, seuil `teamPlayScorers` = 5. |
| Q19 | Vagues revues selon les étoiles (§ 8.1) ? | **Oui** ; reportées dans le plan de communication (§ 3.4). |

Plus aucune question ouverte.

Suite : spec amendée le 11/12/2026 ([FEATURE_MATCH_MEDALS.md](../../../specs/public/FEATURE_MATCH_MEDALS.md) § 13,
critères MED-82 à MED-99) et implémentée sur la branche `claude/match-medals-2027` (rules v4, § 12 de la spec).
Reste : recalculer 2027 avec les règles v4 une fois déployé, puis publier par vagues (§ 13.8). Ordre de livraison conseillé : A et la liste avant la révélation (15/03), B et *Jeu collectif* avant la
J2, C avant la fin des premiers groupes, D en fin de saison.
