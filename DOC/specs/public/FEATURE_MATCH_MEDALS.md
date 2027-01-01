# Médailles de match et statistiques de timeline

**Phase** : transverse (après la phase 4, avant ou pendant la phase 5) — **Statut** : ✅ Validée (09/11/2026,
maquettes comprises) — ✅ En production (PR #393, checklist close le 14/11/2026, § 12)
**Amendement saison 2027** (11/12/2026) : étoiles de rareté, paliers, *Jeu collectif*, compétitions « Esprit sportif »,
médailles de groupe, collection, seuils 2027 — § 13, critères MED-82 à MED-99. Fondé sur
[MATCH_MEDALS_CALIBRATION_STUDY.md](../../developer/archive/features/MATCH_MEDALS_CALIBRATION_STUDY.md).
**Surfaces** : app3 (site public), app2 (PWA résultats), app4 (admin2, profils 1–2) — **Données** : api2, sans
saisie supplémentaire
**Remplace** : — (nouveauté)

## 1. Objectif

Raconter chaque match autrement que par le score : à partir de la **timeline** déjà saisie (buts et cartons
horodatés), attribuer des **médailles** aux équipes, aux joueurs et aux arbitres (premier but, but en supériorité numérique,
remontée au score…) et en tirer des **statistiques originales** par compétition et par événement, y compris sur
l'arbitrage (§ 3.5).

Public visé : joueurs, clubs, spectateurs et commentateurs. Rien n'est saisi en plus : tout est **déduit** des
faits de match existants.

Le catalogue est **évolutif** : chaque médaille, étiquette ou statistique est d'abord visible dans l'admin
(profils 1 et 2), puis **publiée** — sur app2, sur app3 ou sur les deux, selon ce qui sert le mieux chaque public —
quand elle a fait ses preuves, et peut être **retirée** si elle s'avère peu pertinente. On ajoute ainsi des nouveautés au fil des saisons.

### 1.1 Décisions de cadrage

| Sujet | Décision |
|---|---|
| Surfaces | **app3** (stats compétition / événement, fiche équipe, page d'explication) et **app2** (feuille de match, stats) pour le public ; **app4** (profils 1–2) pour tout le catalogue. Incrustations TV et fiche joueur : plus tard (§ 10). |
| Matchs éligibles | **Matchs validés uniquement** (`kp_match.Validation = 'O'`), publiés, **matchs de classement et de placement compris**. |
| Appellation | **Double appellation** : un nom français et son équivalent anglais, affichés ensemble en français (« Premier but · Opener ») pour que le vocabulaire anglais s'installe progressivement ; le nom anglais seul sur le site anglais. Jamais de vocabulaire guerrier. |
| Explications | Chaque médaille, étiquette et statistique a une **explication** stockée et affichée (§ 3.1, § 8). |
| Tirs (`T`) et arrêts (`A`) | **Exclus** : buts et cartons seulement (§ 10). |
| Durée des périodes | **Non stockée, approximation acceptée** : 10 min par période et 5 min par prolongation dans la grande majorité des cas ; les formats courts (jeunes : 7 min et 3 min) gardent des proportions proches (§ 5.2). |
| Exclusions | Carton vert, jaune, rouge : **2 min**, levée au premier but adverse. Rouge définitif (`D`, futur carton noir) : **infériorité jusqu'à la fin du match** (§ 5.3). |
| Seuils | **Centralisés en un seul endroit**, communs à toutes les compétitions (§ 5.4). Depuis le 11/11/2026, le **profil 1** les modifie depuis l'admin (§ 5.4, § 9.3) : le fichier fournit les valeurs d'origine, l'admin ses remplacements. |
| Recalcul | **Toutes les saisons**, **saison par saison** : changer un seuil ne recalcule que les saisons choisies, les anciennes gardent leurs résultats et leurs seuils (§ 6.3). |
| Premier lot public | **Sélection réduite** (§ 4) ; le reste n'est visible que dans l'admin en attendant d'être publié. |
| Publication | **Par surface** : chaque élément est publié sur app2, sur app3, sur les deux ou sur aucune (§ 3.1, § 4). |
| Noms français, premier lot (09/11/2026) | **Validés** tels que proposés (§ 3, § 4). |
| Pictogrammes (09/11/2026) | **Dessinés exprès**, un par élément (§ 7.1). Validés avec les maquettes. |
| Étiquette « peu de buts » (09/11/2026) | **Partie d’échecs · Chess Match** (pion d’échecs) remplace *Verrouillé · Lockdown*, dont le nom et le cadenas se confondaient avec le verrouillage d’un match. |
| Ballon (09/11/2026) | Les pictogrammes qui montrent un ballon dessinent le **ballon de kayak-polo** (celui du water-polo), d'après le **dessin de référence choisi** : disque plein, panneaux blancs en trois groupes autour d'une jonction en « Y » décentrée. Le ballon seul (`goal`) devient le **symbole du but** dans toutes les applications, à la place des cercles et disques actuels (§ 7.2). |
| Blason (10/11/2026) | Une médaille s'affiche dans un **blason** (écu français moderne), **plein** dans la couleur de sa famille, pictogramme clair, **filigrane « KPI »** en haut à gauche, compteur en pastille (« ×3 ») : **56 px** par défaut, 40 px dans les tableaux. Un seul rendu pour **tous** les affichages (app2, app3, app4, étiquettes de match) ; il remplace le disque de 28 px (§ 7.3). |
| Page équipe d'app2 (10/11/2026) | Les médailles d'**équipe** et de **joueur** s'affichent sur la page équipe d'app2, sur le périmètre de l'événement ou du groupe choisi (nouveaux endpoints § 6.4). Dans ses statistiques de joueurs, le **nombre de buts** devient le **ballon** (`goal`) avec la **même pastille** que les médailles (« ×13 ») (§ 9.1). |
| Arbitres, publication (09/11/2026) | Les **médailles d'arbitre** sont publiées **dès le premier lot** (§ 4). Les statistiques d'arbitrage autres que *Matchs arbitrés* et *Médailles des arbitres* restent réservées à l'admin, **profils 1 et 2 seulement**. |
| Arbitres (09/11/2026) | Les actions de l'arbitre principal et du secondaire ne se distinguent pas dans la timeline : **chaque fait de match compte pour les deux**. Seuls les matchs dont un arbitre au moins est **désigné nominativement** (`Matric_arbitre_principal` / `Matric_arbitre_secondaire` renseigné) comptent, et seulement pour l'arbitre ainsi désigné (§ 3.5, § 5.6). |

## 2. Vocabulaire

| Terme | Définition |
|---|---|
| **Timeline** | Suite des faits de match d'un match (`kp_match_detail`) : buts (`B`) et cartons (`V`, `J`, `R`, `D`), chacun avec une période et un temps. |
| **Temps de jeu écoulé** | Position d'un fait sur un axe continu depuis le coup d'envoi, en secondes (§ 5.2). Le champ `Temps` stocke le **temps restant** au chrono de la période (décompte). |
| **Exclusion** | Infériorité numérique provoquée par un carton (§ 5.3). |
| **Supériorité / infériorité** | Une équipe est en **supériorité** quand l'adversaire a plus d'exclusions en cours qu'elle ; en **infériorité** dans le cas inverse. |
| **Médaille** | Distinction attribuée par un match à une équipe ou à un joueur. Un match peut attribuer la même médaille plusieurs fois (ex. deux buts en supériorité). Une médaille de joueur compte aussi pour son équipe dans les agrégats. |
| **Étiquette** | Qualificatif d'un match entier (ex. « Suspense · Thriller »). |
| **Statistique de timeline** | Indicateur agrégé sur une compétition ou un événement (ex. « Supériorité % · Powerplay % »). |
| **Élément du catalogue** | Une médaille, une étiquette ou une statistique de timeline, avec ses noms, son explication et ses surfaces de publication (§ 3). |
| **Surface** | Application publique où un élément peut être publié : **app2** (résultats en direct, match par match) ou **app3** (site public, vue saison et analyse). |
| **Arbitre désigné** | Arbitre principal ou secondaire d'un match identifié par son numéro de licence (`Matric_arbitre_*` > 0), et non par un simple libellé (« Équipe X », nom saisi à la main). |
| **Matchs arbitrés** | Pour un arbitre désigné : les matchs éligibles où il est principal ou secondaire. Les faits de ces matchs (buts, cartons) sont ceux du **binôme arbitral**, comptés à chacun de ses membres. |
| **Seuils de saison** | Copie des seuils utilisés pour calculer une saison (§ 6.3). |
| **Timeline fiable** | Timeline qui permet les éléments « chronologiques » (§ 5.1). |

> Ces termes seront ajoutés à `GLOSSARY.md` à la validation de la spec.

## 3. Catalogue

### 3.1 Structure d'un élément

Chaque élément du catalogue a :

- un **code** stable (clé technique), un **type** (`medal`, `label`, `stat`) et, pour une médaille, sa **portée**
  (équipe, joueur, ou les deux) ;
- un **nom français** et un **nom anglais** ;
- une **explication** en français et en anglais, courte (une à deux phrases), qui peut citer les seuils sous forme de
  variables (`{bounceBackSeconds}`) remplacées par les seuils de la saison affichée ;
- une **famille** (pour le regroupement et la couleur) et un **niveau de données** requis :
  **S** (score et faits de match, sans ordre ni temps) ou **T** (timeline fiable, § 5.1) ;
- un **statut** : `active` (calculé, visible dans l'admin) ou `retired` (masqué partout, plus calculé) ;
- ses **surfaces de publication** : aucune, `app2`, `app3`, ou les deux. Un élément actif sans surface n'est visible
  que dans l'admin (« non publié »). Un nouvel élément naît actif et sans surface.

Les éléments actifs sont **calculés qu'ils soient publiés ou non** : publier un élément sur une surface affiche
aussitôt tout son historique, sans recalcul. Les surfaces ne filtrent que la lecture.

Le catalogue est stocké en base (§ 6.2), initialisé par migration à partir des tableaux ci-dessous ; les **noms,
explications, statuts et surfaces** se modifient dans l'admin (§ 9.3). Les **règles** de calcul restent dans le code.

### 3.2 Médailles

Les seuils en *italique* sont des paramètres (§ 5.4). Portée : É = équipe, J = joueur.

| Code | Nom FR · EN | Portée | Explication (attribution) | Famille | Données | Publication initiale |
|---|---|---|---|---|---|---|
| `opener` | **Premier but · Opener** | É, J | L'équipe et le joueur qui ouvrent le score. | Élan | T | **app2, app3** |
| `wire_to_wire` | **De bout en bout · Wire to Wire** | É | Ouvre le score, n'est jamais rejointe, et gagne. | Élan | T | — (admin) |
| `scoring_run` | **Série · Scoring Run** | É | Marque au moins *5* buts consécutifs sans en encaisser (une médaille par série). Paliers § 13.2. | Élan | T | — (admin) |
| `fast_start` | **Entrée express · Fast Start** | J | Marque dans les *15* premières secondes d'une mi-temps. Paliers § 13.2. | Élan | T | — (admin) |
| `bounce_back` | **Réplique · Bounce Back** | É, J | Marque moins de *15 s* après avoir encaissé un but (une médaille par but). Paliers § 13.2. | Réaction | T | — (admin) |
| `comeback` | **Remontée · Comeback** | É | Menée d'au moins *3* buts, finit par gagner. | Réaction | T | **app2, app3** |
| `fightback` | **Retour au score · Fightback** | É | Menée d'au moins *3* buts, obtient le match nul (match sans prolongation). | Réaction | T | — (admin) |
| `game_winner` | **But de la victoire · Game Winner** | J | Marque le but décisif (§ 5.5). | Réaction | T | **app2** |
| `tiebreaker` | **But de la délivrance · Tiebreaker** | J | Marque le dernier but du match, à égalité, pour une victoire d'un but (cas du but en or). | Réaction | T | — (admin) |
| `late_winner` | **Dernières secondes · Late Winner** | É, J | Marque le but décisif dans les *30* dernières secondes du temps réglementaire. | Réaction | T | — (admin) |
| `lifeline` | **Égalisation salvatrice · Lifeline** | É, J | Égalise dans les *30* dernières secondes de la 2ᵉ mi-temps et arrache la prolongation. | Réaction | T | — (admin) |
| `extra_time` | **Prolongation · Extra Time** | É | Le match va en prolongation (les deux équipes). | Endurance | S | — (admin) |
| `marathon` | **Marathon · Marathon** | É | Le match atteint au moins une *2ᵉ* prolongation (les deux équipes). | Endurance | S | — (admin) |
| `golden_goal` | **But en or · Golden Goal** | É, J | Gagne en prolongation ; le joueur marque le but en or. | Endurance | S | **app2, app3** |
| `powerplay` | **Supériorité · Powerplay** | É, J | Marque en supériorité numérique (une médaille par but). | Supériorité numérique | T | **app2, app3** |
| `shorthanded` | **Infériorité · Shorthanded** | É, J | Marque en infériorité numérique (une médaille par but). | Supériorité numérique | T | — (admin) |
| `penalty_kill` | **Résistance · Penalty Kill** | É | Traverse au moins *2* exclusions sans encaisser de but pendant celles-ci. Paliers § 13.2. | Supériorité numérique | T | — (admin) |
| `hat_trick` | **Triplé · Hat-trick** | J | Marque *3* buts dans le match (palier 1 de *Buteur*, § 13.2 : 4 buts donnent *Quadruplé* à la place). | Finition | S | **app2, app3** |
| `natural_hat_trick` | **Triplé consécutif · Natural Hat-trick** | J | Marque *3* buts consécutifs du match, sans autre but entre eux (palier 1, § 13.2). | Finition | T | — (admin) |
| `quadruple` | **Quadruplé · Four-goal Haul** | J | Marque *4* buts dans le match (palier 2 de *Buteur*, § 13.2). | Finition | S | — (admin) |
| `natural_quadruple` | **Quadruplé consécutif · Natural Four-goal Haul** | J | Marque *4* buts consécutifs du match, sans autre but entre eux (palier 2, § 13.2). | Finition | T | — (admin) |
| `clean_sheet` | **Cage inviolée · Clean Sheet** | É | N'encaisse aucun but. | Défense | S | **app2, app3** |
| `big_win` | **Large victoire · Big Win** | É | Gagne avec au moins *5* buts d'écart. | Défense | S | — (admin) |
| `fair_play` | **Fair-play · Fair Play** | É | Ne reçoit aucun carton dans le match. | Esprit sportif | S | **app3** |

**Règles communes** : les faits de la période `TB` (tirs au but) ne comptent pour aucune médaille ; les buts d'un
membre marqué entraîneur (`kp_match_joueur.Capitaine = 'E'`) et les buts sans joueur identifié rapportent la
médaille d'équipe, jamais celle de joueur. Aucune médaille « négative » : on ne distingue jamais une équipe pour ce
qu'elle a subi.

### 3.3 Étiquettes de match

| Code | Nom FR · EN | Explication | Données | Publication initiale |
|---|---|---|---|---|
| `thriller` | **Suspense · Thriller** | Au moins *2* changements de leader (§ 5.5). | T | **app2, app3** |
| `seesaw` | **Chassé-croisé · Seesaw** | Au moins *5* égalisations. | T | — (admin) |
| `goal_fest` | **Festival · Goal Fest** | Total de buts parmi les *10 %* les plus élevés de la compétition (au moins *10* matchs éligibles). | S | — (admin) |
| `chess_match` | **Partie d’échecs · Chess Match** | Au plus *2* buts dans le match : un match tactique, où chaque but se joue comme un coup. | S | — (admin) |

### 3.4 Statistiques de timeline (compétition, événement)

Chaque statistique est un fournisseur `CompetitionStatInterface` (API_PUBLIC_RESULTS.md § 5.4), sur le périmètre
d'une compétition ou d'un événement. Ne comptent que les matchs éligibles ; celles qui reposent sur des éléments **T**
ne comptent que les matchs à timeline fiable et indiquent **sur combien de matchs** elles portent.

| Kind | Nom FR · EN | Explication (calcul) | Publication initiale |
|---|---|---|---|
| `medals_teams` | **Médailles des équipes · Team Medals** | Par équipe : nombre de médailles par code et total. | **app3** |
| `medals_players` | **Médailles des joueurs · Player Medals** | Par joueur : idem, top 20 (`limit`). | **app2, app3** |
| `opener_wins` | **Premier but gagnant · First Goal Wins** | Part des matchs gagnés par l'équipe qui ouvre le score (nuls à part). | **app3** |
| `powerplay_rate` | **Supériorité % · Powerplay %** | Par équipe : buts en supériorité / exclusions adverses. | **app3** |
| `penalty_kill_rate` | **Résistance % · Penalty Kill %** | Par équipe : exclusions sans but encaissé / exclusions. | — (admin) |
| `goal_timing` | **Minutes des buts · Goal Timing** | Répartition des buts par tranche de *2 min* de jeu (histogramme). | — (admin) |
| `first_goal_time` | **Délai du premier but · First Goal Time** | Délai moyen et médian avant le premier but ; but le plus rapide. | — (admin) |
| `comebacks` | **Remontées · Comebacks** | Nombre de remontées, plus grosse remontée (écart, match). | — (admin) |
| `overtimes` | **Prolongations · Extra Time** | Matchs en prolongation, plus grand nombre de prolongations, buts en or. | — (admin) |
| `discipline` | **Discipline · Discipline** | Cartons par match et par équipe, minutes d'infériorité. | — (admin) |
| `highlights` | **Matchs à revoir · Highlights** | Matchs étiquetés (`thriller`, `seesaw`, `goal_fest`), par date. Ne liste que les étiquettes publiées sur la même surface. | — (admin) |
| `medals_{code}` | (nom de la médaille) | Classement d'une médaille donnée (ex. meilleurs buteurs en supériorité). Suit les surfaces de la médaille. | — |

### 3.5 Arbitres

Les arbitres reçoivent des médailles et ont leurs statistiques, **dans le même esprit** : rien n'est saisi en plus,
tout vient de la timeline et des désignations.

**Deux principes**, rappelés dans l'explication de chaque élément :

- **Les faits du match sont ceux du binôme.** La timeline ne dit pas quel arbitre a sorti un carton : chaque carton
  (et chaque fait de match) d'un match compte **pour l'arbitre principal et pour l'arbitre secondaire**. Une
  statistique d'arbitre décrit donc **les matchs qu'il a arbitrés**, pas ses décisions personnelles. Le rôle
  (principal / secondaire) n'est connu qu'à l'échelle du match : on peut compter les matchs par rôle, pas les
  cartons par rôle.
- **Ni palmarès de sévérité, ni classement par cartons.** Les statistiques d'arbitres sont triées par nombre de
  matchs arbitrés puis par nom ; les indicateurs de cartons sont présentés **à côté de la moyenne du périmètre**, pour
  l'accompagnement des arbitres, jamais comme un classement. Un indicateur par arbitre n'est affiché qu'à partir de
  *5* matchs arbitrés sur le périmètre (en dessous : « — », pas assez de matchs).

#### Médailles d'arbitre

Attribuées à chaque arbitre désigné du match (portée Ar = arbitre).

| Code | Nom FR · EN | Portée | Explication (attribution) | Famille | Données | Publication initiale |
|---|---|---|---|---|---|---|
| `ref_smooth_game` | **Match fluide · Smooth Game** | Ar | Arbitre un match sans aucun carton. | Arbitrage | S | **app2, app3** |
| `ref_calm_game` | **Calme plat · Dead Calm** | Ar | Arbitre un match sans aucun but ni aucun carton. | Arbitrage | S | — (admin) |
| `ref_knockout` | **Match couperet · Knockout** | Ar | Arbitre un match à élimination directe (type `E`). | Arbitrage | S | **app2, app3** |
| `ref_extra_time` | **Prolongation · Extra Time** | Ar | Arbitre un match qui va en prolongation. | Arbitrage | S | **app2, app3** |
| `ref_thriller` | **Suspense · Thriller** | Ar | Arbitre un match étiqueté *Suspense* (§ 3.3). | Arbitrage | T | **app2, app3** |
| `ref_golden_goal` | **But en or · Golden Goal** | Ar | Arbitre un match décidé par un but en or. | Arbitrage | S | **app2, app3** |

#### Statistiques d'arbitrage

Sur le périmètre d'une compétition ou d'un événement (et, dans l'admin, d'une saison et d'un ensemble de
compétitions, comme la page Statistiques). Une ligne par arbitre désigné.

| Kind | Nom FR · EN | Explication (calcul) | Données | Publication initiale |
|---|---|---|---|---|
| `referee_games` | **Matchs arbitrés · Games Officiated** | Matchs arbitrés : total, dont principal et secondaire, dont matchs couperets et prolongations. | S | **app3** |
| `referee_cards` | **Cartons par match · Cards per Game** | Cartons des matchs arbitrés (vert, jaune, rouge, rouge définitif) par match, avec la moyenne du périmètre. | S | — (admin) |
| `referee_smooth_rate` | **Matchs fluides · Smooth Games** | Part des matchs arbitrés sans aucun carton, avec la moyenne du périmètre. | S | — (admin) |
| `referee_card_timing` | **Moment des cartons · Card Timing** | Répartition des cartons des matchs arbitrés par tranche de *2 min* de jeu ; délai moyen avant le premier carton. | T | — (admin) |
| `referee_card_balance` | **Répartition entre équipes · Card Balance** | Écart moyen, par match, entre les cartons de l'équipe A et de l'équipe B, avec la moyenne du périmètre. | S | — (admin) |
| `referee_card_reasons` | **Motifs des cartons · Card Reasons** | Répartition des cartons des matchs arbitrés par motif (`motif`), sur les cartons dont le motif est saisi ; affiche la part de motifs saisis. | S | — (admin) |
| `referee_powerplay` | **Impact des exclusions · Powerplay Impact** | Part des buts des matchs arbitrés marqués en supériorité numérique, avec la moyenne du périmètre. | T | — (admin) |
| `referee_pairs` | **Binômes · Referee Pairs** | Binômes d'arbitres désignés ayant arbitré ensemble : nombre de matchs, cartons par match. Ne compte que les matchs où les deux sont désignés. | S | — (admin) |
| `medals_referees` | **Médailles des arbitres · Referee Medals** | Par arbitre : nombre de médailles d'arbitre par code. | S | **app3** |

## 4. Premier lot public, par surface

Une sélection courte, facile à comprendre et peu sensible aux approximations de temps, répartie selon l'usage de
chaque application :

- **app2 — l'instant du match.** Consultée sur téléphone pendant le tournoi, match par match : on y montre ce qui
  raconte **le match qui vient de se jouer** et l'événement en cours.
- **app3 — la saison et l'analyse.** Consultée à froid, pour une compétition, une équipe ou un club : on y montre
  les **bilans** et les **indicateurs** qui demandent du recul.

| Élément | app2 | app3 | Pourquoi |
|---|:-:|:-:|---|
| Premier but · Opener | ✓ | ✓ | Simple et parlant partout ; base de « Premier but gagnant ». |
| Remontée · Comeback | ✓ | ✓ | Fait marquant du match, et trace dans le bilan d'équipe. |
| But de la victoire · Game Winner | ✓ | | Médaille de joueur, surtout lue sur la feuille de match. |
| But en or · Golden Goal | ✓ | ✓ | Moment fort du match, et rareté dans le bilan. |
| Supériorité · Powerplay | ✓ | ✓ | Sur le match (le but) et dans le bilan (base de « Supériorité % »). |
| Triplé · Hat-trick | ✓ | ✓ | Exploit individuel, lisible partout. |
| Cage inviolée · Clean Sheet | ✓ | ✓ | Exploit collectif, lisible partout. |
| Fair-play · Fair Play | | ✓ | Prend son sens en cumul sur la saison (valeur de club) plutôt que match par match. |
| Suspense · Thriller | ✓ | ✓ | Pastille du match dans app2 ; repère « match à revoir » dans les listes d'app3. |
| Médailles des joueurs · Player Medals | ✓ | ✓ | Classement de l'événement en direct (app2) et de la compétition (app3). |
| Médailles des équipes · Team Medals | | ✓ | Bilan d'équipe, plutôt saisonnier. |
| Premier but gagnant · First Goal Wins | | ✓ | Indicateur d'analyse, demande un volume de matchs. |
| Supériorité % · Powerplay % | | ✓ | Indicateur d'analyse, demande un volume de matchs. |
| Matchs arbitrés · Games Officiated | | ✓ | Met en valeur l'engagement des arbitres, sans jugement sur leurs décisions. |
| Médailles d'arbitre (*Match fluide*, *Match couperet*, *Prolongation*, *Suspense*, *But en or*) | ✓ | ✓ | Sur la feuille de match, à côté des arbitres (app2) ; dans les bilans (app3). |
| Médailles des arbitres · Referee Medals | | ✓ | Bilan des arbitres de la compétition, trié par nombre de matchs. |

Tout le reste naît non publié, **en particulier les autres statistiques d'arbitrage** (cartons, moment des cartons,
répartition, motifs, impact des exclusions, binômes), réservées à l'accompagnement des arbitres dans l'admin. Publier un élément sur une surface, l'en retirer ou le retirer complètement est un
changement dans l'admin (§ 9.3), sans déploiement ni recalcul.

## 5. Règles de calcul

### 5.1 Éligibilité et fiabilité

Un match **attribue des médailles** si :

1. il est **validé** (`Validation = 'O'`) et **publié** (match, journée et compétition publiés) ;
2. son score est numérique des deux côtés (pas de forfait ni de score non saisi) ;
3. il a deux équipes.

Les matchs de placement et de classement sont traités comme les autres.

Sa **timeline est fiable** (éléments **T** autorisés) si, en plus :

4. le nombre de buts `B` hors `TB` de chaque équipe est égal à son score (`ScoreA`, `ScoreB`) ;
5. chaque but et chaque carton hors `TB` a une période et un temps renseignés ;
6. chaque période est connue (`M1`, `M2`, `P1`, `P2`…). Un temps `00:00:00` compte comme **non saisi** : le legacy
   enregistre « `00:` + temps saisi », un temps vide y devient donc `00:00:00` (décision d'implémentation, § 12) ;
7. aucun but ni carton n'a pour temps restant **le début de sa période** (durée par défaut, § 5.4 :
   `regularPeriodSeconds` en `M*`, `extraPeriodSeconds` en `P*`, soit 10:00 et 05:00). C'est la valeur que garde le
   chrono quand le temps n'a pas été saisi ; aucun fait réel n'a lieu à 0 s de jeu. C'est la notion de « temps non
   saisi » de la frise d'app2 (`hasRecordedTimes`, MED-75), appliquée ici à **chaque** fait et non à au moins un ;
8. deux buts d'une même période n'ont pas **le même temps** : deux buts à la même seconde sont impossibles, c'est la
   trace d'une feuille remplie après coup avec un chrono figé (ex. tous les buts à 09:59).

Mesure sur la saison 2025 (11/11/2026) : la règle 7 écarte 335 matchs jusqu'alors jugés fiables, qui portaient 98 % des
`fast_start` (tous leurs buts à 0 s de jeu) et 64 % des `bounce_back` (buts à 0 s d'écart) ; la règle 8, 26 de plus.
Des temps tous en minutes rondes (01:00, 02:00…) ne sont **pas** écartés : 12 matchs, sans effet mesuré.

Un match éligible dont la timeline n'est pas fiable n'attribue **que les médailles S**. L'API l'indique
(`timeline_reliable: false`) pour que l'affichage l'explique, sans jamais l'imputer à une équipe. Le calcul garde
**la première raison** rencontrée, dans l'ordre des règles (`timeline_issue`) : `score_mismatch` (4), `untimed`
(5, 6), `period_start` (7), `same_instant` (8) ; depuis le 15/12/2026, `untimed_competition` (0, avant toutes) et
`compressed` (9), § 13.12. L'admin s'en sert pour contrôler les matchs écartés (§ 9.3).

### 5.2 Axe de temps

- Ordre des périodes : `M1`, `M2`, `P1`, `P2`, … `Pn` (non borné, cf. PAGE_SCORING.md § 0.6). `TB` est hors axe.
- **Durée d'une période** (non stockée) : *600 s* pour une mi-temps, *300 s* pour une prolongation, **allongée** à la
  minute pleine supérieure au plus grand temps restant saisi dans la période — même règle que la frise d'app2
  (`sources/app2/utils/gameTimeline.ts`), à **mutualiser** plutôt qu'à dupliquer.
- Temps écoulé d'un fait = somme des durées des périodes précédentes + (durée de sa période − temps restant).
- Les fenêtres **de fin de période** (*Dernières secondes*, *Égalisation salvatrice*) se lisent directement sur le temps
  restant : elles sont exactes quel que soit le format.
- À temps égal : carton avant but, puis ordre de saisie (`date_insert`, puis `Id`).

> **Approximation acceptée (décision du 08/11/2026)** : les formats courts (7 min par mi-temps, 3 min par
> prolongation, surtout chez les jeunes) sont calculés avec les durées par défaut. Les écarts **dans une même
> période** restent exacts ; les écarts **entre deux périodes** et *Entrée express* sont approximatifs pour ces
> matchs. Les proportions restant proches, c'est jugé suffisant.

### 5.3 Exclusions et supériorité numérique

- Un carton **vert, jaune ou rouge** (`V`, `J`, `R`) ouvre une **exclusion de 120 s** de temps de jeu, qui se
  poursuit d'une période à l'autre et se **termine plus tôt** au premier but encaissé par l'équipe exclue.
- Un carton **rouge définitif** (`D`, futur **carton noir**) ouvre une exclusion **jusqu'à la fin du match**,
  prolongations comprises, jamais levée par un but. La liste des codes « définitifs » est un paramètre
  (`permanentCards`, § 5.4) pour accueillir le futur code du carton noir sans changer les règles.
- Si l'équipe a plusieurs exclusions temporaires en cours, un but adverse lève **la plus ancienne**.
- Une équipe ne descend jamais sous 3 joueurs : au plus **2 exclusions comptées** par équipe à un instant donné.

Un but est **en supériorité** si, à l'instant du but, l'adversaire a strictement plus d'exclusions en cours que
l'équipe qui marque ; **en infériorité** dans le cas inverse ; ni l'un ni l'autre à égalité.

### 5.4 Seuils (un seul endroit)

Tous les seuils sont réunis dans **un seul fichier de configuration d'api2** (`config/packages/match_medals.yaml`, lu par un
objet `MedalThresholds`), **communs à toutes les compétitions**. Aucun seuil n'est écrit ailleurs (ni dans les règles,
ni dans les explications, qui les citent par variable). Valeurs du fichier depuis la saison 2027 (§ 13.1 ; entre
parenthèses, les valeurs d'origine de 2026) :

| Paramètre | Valeur | Utilisé par |
|---|---|---|
| `bounceBackSeconds` / `bounceBackSeconds2` / `bounceBackSeconds3` | 15 (30) / 10 / 5 | `bounce_back`, `bounce_back_2`, `bounce_back_3` |
| `comebackDeficit` | 3 | `comeback`, `fightback` |
| `scoringRunGoals` / `scoringRunGoals2` / `scoringRunGoals3` | 5 (3) / 7 / 9 | `scoring_run`, `scoring_run_2`, `scoring_run_3` |
| `lateWindowSeconds` | 30 | `late_winner`, `lifeline` |
| `fastStartSeconds` / `fastStartSeconds2` | 15 (30) / 10 | `fast_start`, `fast_start_2` |
| `hatTrickGoals` | 3 | `hat_trick`, `natural_hat_trick` |
| `quadrupleGoals` / `quintupleGoals` | 4 / 5 | `quadruple`, `natural_quadruple` / `quintuple` |
| `bigWinMargin` | 5 | `big_win` |
| `penaltyKillExclusions` / `penaltyKillExclusions2` | 2 / 3 | `penalty_kill`, `penalty_kill_2` |
| `teamPlayScorers` | 5 | `team_play` (§ 13.3) |
| `groupMinGames` / `groupWallCleanSheets` | 4 / 3 | médailles de groupe (§ 13.5) |
| `sportSpiritCompetitions` | `[N15, N15A, N18, N18A, N21, CF15, UNSS, N2D]` | compétitions « Esprit sportif » (§ 13.4) |
| `marathonOvertimes` | 2 | `marathon` |
| `exclusionSeconds` | 120 | § 5.3 (`V`, `J`, `R`) |
| `permanentCards` | `[D]` | § 5.3 |
| `regularPeriodSeconds` / `extraPeriodSeconds` | 600 / 300 | § 5.2 |
| `thrillerLeadChanges` / `seesawEqualizers` | 2 (3) / 5 (4) | étiquettes |
| `goalFestTopPercent` / `goalFestMinGames` / `chessMatchMaxGoals` | 10 / 10 / 2 | étiquettes |
| `goalTimingSliceSeconds` | 120 | `goal_timing`, `referee_card_timing` |
| `refereeMinGames` | 5 | statistiques d'arbitrage (§ 3.5) |

**Modification depuis l'admin (11/11/2026, profil 1 seulement)** : les seuils actuels sont ceux du fichier
`match_medals.yaml` **surchargés par ceux enregistrés dans l'admin** (table `kp_medal_setting`). Chaque valeur est
validée (entier dans ses bornes ; `permanentCards` : codes de carton `V`, `J`, `R`, `D`). « Rétablir » supprime les
remplacements et revient au fichier. Chaque changement est journalisé (`kp_journal`, avant / après).

Modifier un seuil ne change rien tant qu'on ne recalcule pas une saison (§ 6.3).

**Calibrage** : la rareté mesurée de chaque médaille sur les compétitions nationales 2024–2026, la sensibilité de
chaque seuil et le paramétrage proposé pour 2027 sont dans
[MATCH_MEDALS_CALIBRATION_STUDY.md](../../developer/archive/features/MATCH_MEDALS_CALIBRATION_STUDY.md) (étude, 11/12/2026).

### 5.5 Définitions dérivées

- **Leader** : équipe qui mène. Un **changement de leader** est un but qui donne l'avantage à l'équipe qui ne l'avait
  pas au dernier moment où une équipe menait (une égalisation n'en est pas un).
- **But décisif** : pour le vainqueur, le but qui porte son score à (score final du perdant + 1). Aucun pour un nul.

### 5.6 Arbitres

- Un match compte pour un arbitre si le match est éligible (§ 5.1) et que l'arbitre y est **désigné** :
  `Matric_arbitre_principal` ou `Matric_arbitre_secondaire` égal à son numéro de licence (> 0). Un match dont aucun
  arbitre n'est désigné ne compte pour aucune statistique d'arbitrage ; un match dont un seul l'est compte pour lui
  seul (et pas pour `referee_pairs`).
- Le même numéro de licence en principal et en secondaire (erreur de saisie) compte **une fois**.
- Chaque fait de match (hors `TB`) du match compte pour chacun de ses arbitres désignés. Les éléments **T** ne
  comptent que les matchs à timeline fiable, et indiquent sur combien de matchs ils portent.
- Les **moyennes du périmètre** se calculent par match (chaque match compte une fois, quel que soit le nombre
  d'arbitres désignés), sur les matchs ayant au moins un arbitre désigné.
- Identité publique : prénom et nom de l'arbitre (déjà publics sur les feuilles de match), identifiant public opaque,
  **jamais** le numéro de licence.

## 6. Données (api2)

### 6.1 Calcul

- Un **service de domaine pur** (`src/MatchMedals/`) prend un match (score, type, période finale), sa timeline et des
  seuils, et renvoie ses médailles et étiquettes. Sans accès base ni horloge : testé unitairement règle par règle.
- Chaque élément est une **règle** indépendante (`MedalRuleInterface` : `code()`, `type()`, `scopes()`,
  `dataLevel()`, `award(MatchTimeline, MedalThresholds)`), enregistrée par étiquette de service Symfony. Ajouter un
  élément = une classe, sa ligne de catalogue (migration) et sa ligne dans cette spec.

### 6.2 Tables

- **`kp_medal_catalog`** : `code` (clé), `type`, `scopes`, `family`, `data_level`, `name_fr`, `name_en`,
  `explanation_fr`, `explanation_en`, `status` (`active`/`retired`), `published_app2`, `published_app3`,
  `icon`, `sort_order`, `updated_at`, `updated_by`. Initialisée par migration ; modifiable dans l'admin (noms, explications,
  statut, surfaces, ordre).
- **`kp_medal_season`** : `season` (clé), `thresholds` (JSON, copie des seuils), `rules_version`, `computed_at`,
  `games_count`, `reliable_games_count`.
- **`kp_match_medal`** : `id`, `match_id`, `code`, `scope` (`team`/`player`/`referee`), `team_side` (`A`/`B`, NULL
  pour un arbitre), `team_id`, `person_matric` (joueur ou arbitre ; NULL pour l'équipe), `event_detail_id` (but à
  l'origine), `game_seconds`. Index sur `match_id`, `team_id`, `person_matric`, `code`.
- **`kp_match_card`** (une ligne par carton d'un match calculé, dérivée de la timeline) : `match_id`, `event_detail_id`,
  `team_side`, `code`, `motif`, `period`, `game_seconds` (NULL si la timeline n'est pas fiable). Sert les
  statistiques de discipline et d'arbitrage sans recalculer l'axe de temps.
- **`kp_match_referee`** (une ligne par arbitre désigné d'un match calculé) : `match_id`, `referee_matric`, `role`
  (`principal`/`secondaire`). Copie des désignations au moment du calcul ; entre dans `source_hash`, de sorte qu'un
  changement de désignation sur un match validé est repris par `sync`.
- **`kp_match_insight`** (une ligne par match calculé) : `match_id`, `season`, `timeline_reliable`, `timeline_issue`
  (raison de la non-fiabilité d'un match éligible, § 5.1 ; NULL sinon), `labels` (JSON),
  `lead_changes`, `equalizers`, `first_goal_seconds`, `max_deficit_A`, `max_deficit_B`, `exclusions_A`,
  `exclusions_B`, `powerplay_goals_A`, `powerplay_goals_B`, `penalty_killed_A`, `penalty_killed_B`, `source_hash`,
  `computed_at`.

Migration SQL datée `SQL/migrations/2026-11-09_public_site_match_medals.sql` (idempotente, comme celle du module
éditorial, chargée aussi par les fixtures de test), tables préfixées `kp_` comme le reste du schéma.

### 6.3 Recalcul saison par saison

Chaque saison est calculée avec **ses** seuils, copiés dans `kp_medal_season` au moment de son calcul complet.

- **Calcul complet d'une saison** — commande `app:match-medals:compute --season=2026` (cible
  `make api2_match_medals_compute season=2026`) : copie les seuils actuels et la `rules_version` du code dans
  `kp_medal_season`, puis recalcule tous les matchs éligibles de la saison et supprime les résultats des matchs qui ne
  le sont plus. Les **autres saisons ne sont pas touchées**.
- **Mise à jour au fil de l'eau** — à la **validation / dévalidation** d'un match dans api2 (`AdminGamesController`)
  et par la commande `app:match-medals:sync` lancée **par cron** (toutes les 10 min, couvre la validation faite dans
  le legacy) : calcule les matchs validés sans résultat ou dont `source_hash` (score + timeline + arbitres désignés) a changé, supprime
  ceux qui ne sont plus validés. Elle utilise **les seuils de la saison du match** ; une saison jamais calculée
  reçoit d'abord sa copie des seuils actuels.
- **Depuis l'admin** (profil 1, après confirmation) : *Recalculer* une saison fait exactement le calcul complet
  ci-dessus ; *Supprimer les calculs* d'une saison efface ses médailles, étiquettes, cartons, désignations et sa
  ligne `kp_medal_season` (les pages publiques n'en montrent plus). Une saison supprimée est **mémorisée**
  (`kp_medal_setting`) : ni `sync` ni la validation d'un match ne la recalculent, seul un calcul complet la remet en
  service.
- **Mise en service** : un calcul complet de **chaque saison**, une par une, de la plus récente à la plus ancienne.
- **Changer un seuil** : depuis l'admin (§ 9.3, profil 1), ou en modifiant `config/packages/match_medals.yaml` et en déployant ; puis lancer le calcul complet des seules
  saisons voulues (en général la saison en cours). Les saisons passées gardent leurs résultats et leurs seuils, et
  leurs explications continuent de citer les seuils qui les ont produits.
- **Changer une règle dans le code** : incrémenter `rules_version` ; l'admin signale les saisons calculées avec une
  version antérieure (§ 9.3), sans recalcul automatique.

### 6.4 Endpoints

Lecture seule, mêmes règles de publication que les résultats. **Aucun numéro de licence** dans les réponses
publiques (identifiant joueur public opaque, comme `scorers`). Les endpoints publics partagés prennent un paramètre
**`surface=app2|app3`** (obligatoire, 400 sinon) et ne renvoient **que les éléments publiés sur cette surface** ; un
endpoint propre à une application (feuille de match → app2, fiche équipe → app3) applique sa surface d'office. Les
endpoints admin renvoient tous les éléments actifs, avec leurs surfaces.

| Endpoint | Contenu | Consommateurs |
|---|---|---|
| `GET /medals/catalog?surface=&season=` | éléments publiés sur la surface : code, type, famille, noms, explication **rendue avec les seuils de la saison** | app3, app2 |
| `GET /game-sheet/{id}` (existant) | **ajoute** `medals: { reliable, labels: [...], team: [{ code, side, count }], player: [{ code, side, number, first_name, last_name, event_id }] }`, éléments publiés sur app2 ; vide si le match n'est pas validé | app2 |
| `GET /competition/{season}/{code}/stats?surface=` (existant) | `kinds` **s'enrichit** des statistiques publiées sur la surface (§ 3.4) | app3, app2 |
| `GET /competition/{season}/{code}/stats/{kind}?surface=` | format commun `{ kind, columns, rows }` + `games_count` / `reliable_games_count` ; kind non publié sur la surface → 404 | app3, app2 |
| `GET /event/{id}/stats?surface=` et `…/stats/{kind}?surface=` | mêmes statistiques sur un événement | app3, app2 |
| `GET /competition/{season}/{code}/stats/referee_*`, `GET /event/{id}/stats/referee_*` | statistiques d'arbitrage, même format commun ; aucune ligne pour un arbitre sous `refereeMinGames` sur les indicateurs de cartons | app3, app2 |
| `GET /team/{id}/medals?season=` | médailles de l'équipe publiées sur app3 sur la saison, par code, avec les matchs concernés | app3 |
| `GET /event/{eventId}/team/{teamId}/medals`, `GET /group/{season}/{groupCode}/team/{teamId}/medals` et `GET /competition/{season}/{code}/team/{teamId}/medals` | médailles d'une équipe sur le périmètre : `{ team: [{ code, count }], players: [{ first_name, last_name, number, medals: [{ code, count }] }] }`, éléments publiés sur app2 (`teamId` = `kp_competition_equipe.Id`, comme les statistiques de joueurs existantes ; l'équipe est retrouvée dans les autres compétitions par son numéro) ; `eventId` ≥ 3000 désigne une journée (contrat historique d'app2) ; le point d'accès par compétition sert aux tableaux par compétition d'un groupe | app2 |
| `GET /admin/medals/catalog`, `PATCH /admin/medals/catalog/{code}` | catalogue complet ; modification des noms, explications, statut, surfaces, ordre (profils 1–2) | app4 |
| `GET /admin/medals/seasons` | saisons calculées : seuils figés, `rules_version` (et retard éventuel), date, nombre de matchs ; **seuils actuels**, valeurs d'origine du fichier, remplacements, bornes ; saisons existantes non calculées (`uncomputed`) | app4 |
| `PUT /admin/medals/thresholds`, `DELETE /admin/medals/thresholds` | enregistre des seuils (partiels) / rétablit les valeurs du fichier ; **profil 1** | app4 |
| `POST /admin/medals/seasons/{season}/compute`, `DELETE /admin/medals/seasons/{season}` | calcul complet de la saison avec les seuils actuels, **lancé en arrière-plan** (202, 409 si un calcul est déjà en cours ; son état `job` est dans `GET /seasons`) / suppression de ses calculs ; **profil 1** | app4 |
| `GET /admin/medals/stats/{kind}?season=&competitions=&event=` | toutes les statistiques actives, mêmes formats, avec leurs surfaces | app4 |
| `GET /admin/medals/games/{id}` | médailles et étiquettes actives d'un match, avec leurs surfaces | app4 |
| `GET /admin/medals/catalog/{code}/games?season=` | **contrôle** : matchs de la saison qui ont reçu la médaille ou l'étiquette, du plus récent au plus ancien (au plus 200, `total` en plus), chacun avec ses attributions (côté, joueur, temps) | app4 |
| `GET /admin/medals/seasons/{season}/unreliable?issue=` | **contrôle** : matchs éligibles de la saison dont la timeline n'est pas fiable pour cette raison (toutes sans `issue`), avec leur `timeline_issue` (au plus 200, `total` en plus) ; `GET /admin/medals/seasons` donne leur nombre par raison (`issues`) | app4 |

Les endpoints admin exigent un JWT de profil ≤ 2 (`ROLE_…` équivalent) ; les autres profils reçoivent 403.

## 7. Affichage commun

- Une médaille s'affiche en **pastille** : pictogramme (§ 7.1),
  **nom double** en français (« Supériorité · Powerplay »), nom anglais seul en anglais, compteur si > 1 (« ×2 »),
  et **info-bulle** avec l'explication et, pour un but, son temps (« 2ᵉ mi-temps · 03:12 »).
- Couleur par **famille**, issue des jetons de la charte, jamais seule porteuse du sens (nom toujours écrit).
- Accessibilité : `aria-label` = nom + explication + compteur.

### 7.3 Blason

La pastille « disque de 28 px » est remplacée par un **blason** : écu français moderne (chef plat, côtés droits,
pointe arrondie) rempli de la **couleur de la famille**, liseré intérieur, chef éclairci, pictogramme clair
(foncé en thème sombre) occupant 60 % de la largeur. Le **filigrane « KPI »** se place en haut à gauche, à 55 %
d'opacité, il se lit à partir de 56 px et devient un simple motif en dessous. Le **compteur** (« ×3 ») est une
pastille à l'angle bas droit du blason. Tailles : 40 px (tableaux, mobile, nom en info-bulle), 56 px (défaut,
nom double dessous), 88 px (page d'explications). Même accessibilité que la pastille (§ 7). Maquette : `blasons`.

### 7.1 Pictogrammes

- **Dessinés exprès**, un par élément du catalogue (médailles, étiquettes, statistiques, arbitres), dans un style
  commun : trait simple, lisible à 16 px, monochrome (couleur portée par la famille), version claire et sombre par
  `currentColor`. Vocabulaire visuel sportif (kayak, pagaie, ballon, but, chrono, cartons), **jamais guerrier**.
- Livrés en **SVG** optimisés, servis par api2 (`/api2/medals/icons/{code}.svg`, fichiers statiques versionnés) et
  référencés par le catalogue (`icon`) : app2, app3 et app4 les affichent sans copie, et un nouvel élément arrive
  avec son pictogramme sans redéploiement des applications.
- Les pictogrammes sont dessinés dans [maquettes/src/medal_icons.py](maquettes/src/medal_icons.py), source unique
  dont `build.py` tire les fichiers SVG de [sources/api2/public/medals/icons/](../../../sources/api2/public/medals/icons/),
  servis par api2 (`/api2/medals/icons/{code}.svg`) et inclus en ligne par son catalogue (`icon_svg`). Planche : maquette `pictogrammes`. Tant qu'un élément n'a pas son pictogramme, il affiche le
  pictogramme générique de sa famille.
- **Ballon de kayak-polo** : dessin **plein** (la seule exception au trait), d'après le dessin de référence choisi le
  09/11/2026 : un disque dans la couleur de l'élément, dont les panneaux blancs sont découpés (règle *even-odd*,
  donc transparents sur tout fond). Les panneaux ont été tracés sur le modèle puis lissés ; les coutures sont
  légèrement épaissies pour rester visibles à 16 px. Des ballons groupés (*Triplé*) ne se touchent pas, sinon ils
  se confondent.
- Le code d'un élément est **unique dans tout le catalogue** (clé de `kp_medal_catalog`) : la statistique des
  prolongations s'appelle `overtimes`, pas `extra_time` (code de la médaille).

### 7.2 Symbole du but

Le pictogramme `goal` (ballon seul, `sources/api2/public/medals/icons/goal.svg`) remplace, partout où un but est représenté, le cercle
ou le disque actuel. Il prend la **couleur de l'équipe** (`currentColor`) ; sur une frise, le numéro du buteur
l'accompagne dans une petite étiquette.

| Application | Emplacement actuel | Changement |
|---|---|---|
| app2 | `components/GameEventIcon.vue` (disque `bg-bar` et cercle blanc), `components/GameTimelineBar.vue` (pastille numérotée) | ballon `goal` ; sur la frise, ballon + numéro |
| app4 | Scoring : bouton « But » et historique des faits (`components/scoring/EventButtons.vue`, `EventHistory.vue`) ; liste des matchs | ballon `goal` |
| app3 | futures pages de match, frises et listes de buts | ballon `goal` dès la conception |
| PDF (api2) | feuilles de match et récapitulatifs qui marquent les buts | ballon `goal` (SVG copié avec la charte, cf. `make pdf_tokens_sync`) |

Ce changement est **indépendant des médailles** : il peut être livré seul, avant elles. Chaque application le
reprend dans sa propre spec (`PAGE_SCORING.md`, feuille de match d'app2) au moment de l'implémenter.

## 8. Explications publiques

Chaque élément publié est expliqué **là où il apparaît** (info-bulle de la pastille, en-tête de la statistique) et
sur une **page d'explication** d'app3 : `/medals` (+ `/en/medals`), « Médailles et statistiques », qui liste les
éléments publiés sur app2 **ou** app3 (un élément visible dans app2 doit pouvoir y être expliqué) par famille avec leur pictogramme, leurs deux noms et leur explication. Un sélecteur de saison
affiche les explications avec les seuils de la saison choisie. L'onglet Stats et la feuille de match d'app2 y
renvoient par un lien « Comment sont attribuées les médailles ? ».

## 9. Surfaces

### 9.1 app2 (PWA résultats)

- **Feuille de match** (`/game/[id]`) : bloc « Médailles » sous le score, une colonne par équipe (médailles d'équipe
  puis de joueurs), étiquettes du match en tête. Sur la frise (`GameTimelineBar`), les buts médaillés portent un
  repère discret.
- Match non validé : bloc absent. Timeline non fiable : mention « Médailles chronologiques indisponibles (feuille
  incomplète) ».
- **Page équipe** (`/team/[team]`, périmètre de l'événement ou du groupe choisi) : bloc « Médailles de l'équipe »
  (blasons de 64 px, nom double, compteur) et colonne « Médailles » du tableau des statistiques (blasons de 40 px
  sans nom ; sous 600 px de large, sur une ligne sous le joueur). Dans ce tableau, le nombre de buts reste un **chiffre nu** et la colonne a pour **en-tête le ballon** (`goal`) à la place du mot « Buts ».
- Statistiques de l'événement et du groupe : les kinds publiés sur app2 s'ajoutent à la liste existante (arbitrage
  compris, s'ils y sont publiés).
- Sous la ligne des arbitres : les médailles d'arbitre du match (une seule ligne, communes aux deux arbitres).
- Seuls les éléments publiés sur **app2** apparaissent.

### 9.2 app3 (site public)

- Seuls les éléments publiés sur **app3** apparaissent (sauf la page `/medals`, § 8).
- **Onglet Stats** de la compétition et de l'événement : les kinds publiés sur app3 dans le sélecteur générique, avec leur
  explication en en-tête.
- **Liste des matchs** : icône discrète à côté du score d'un match étiqueté (étiquettes publiées sur app3), avec info-bulle.
- **Onglet Stats** : une rubrique **Arbitrage** regroupe les statistiques d'arbitrage publiées, avec le rappel
  « Les cartons d'un match comptent pour ses deux arbitres ».
- **Fiche équipe** : section « Médailles de la saison » (médailles publiées sur app3, compteurs par médaille, lien vers les matchs).
- **Page `/medals`** (§ 8), ajoutée au menu une fois livrée (`ready` dans `app/utils/navigation.ts`).
- **Menu** : l'entrée « Médailles » n'apparaît que si au moins un élément est publié sur app2 ou app3
  (`GET /medals/catalog`, surface `public`, non vide) ; sinon elle est masquée (MED-MENU). Une erreur api2 la masque aussi.

### 9.3 app4 (admin2, profil 1 seul depuis le 15/12/2026, § 13.13)

Une page **Médailles** (menu Statistiques), réservée aux profils 1 et 2 :

- **Catalogue** : tous les éléments (tri par famille), avec type, niveau de données, statut, noms, explication et
  nombre d'attributions sur la saison du contexte. Édition des noms, explications (aperçu avec les seuils de la
  saison), ordre, **surfaces de publication** (cases app2 / app3) et **statut** (actif / retiré, et retour). Chaque changement est journalisé
  (`kp_journal`, comme les autres actions d'admin).
- **Saisons** : pour chaque saison calculée, les seuils utilisés (ceux qui diffèrent des seuils actuels sont
  signalés), la `rules_version` (alerte si antérieure à celle du code), la date du calcul, le nombre de matchs et de
  timelines fiables. **Profil 1 seulement** : *Seuils par défaut* modifiables (formulaire **replié par défaut**, affiché à la demande) (enregistrer, rétablir le fichier),
  *Recalculer avec les seuils actuels* et *Supprimer les calculs* par saison, chacun **après une confirmation qui
  dit ce qui va se passer** ; les saisons existantes sans calcul proposent *Calculer*. Le profil 2 voit tout en
  lecture seule. Sous le nombre de timelines fiables, le nombre de matchs écartés **par raison** (§ 5.1).
- **Contrôle des matchs** (sans colonne ni onglet de plus) : dans le catalogue, le **nombre d'attributions** d'une
  médaille ou d'une étiquette est un bouton qui ouvre la liste des matchs concernés (date, compétition, n°, équipes,
  score, attributions avec joueur et temps) ; dans les saisons, chaque **raison d'écartement** est un bouton qui ouvre
  la liste des matchs écartés pour elle. Chaque match ouvre sa feuille dans app2 (`/game/{id}`, frise comprise) dans un
  nouvel onglet.
- **Statistiques** : toutes les statistiques actives sur le périmètre du contexte de travail (saison,
  compétitions, événement), avec le même tableau générique que la page Statistiques (PAGE_STATISTIQUES.md) et un
  badge de surface (« app2 », « app3 » ou « non publié ») sur chaque élément.
- **Arbitrage** (profils 1 et 2 seulement, comme toute la page) : toutes les statistiques et médailles d'arbitres
  sur le périmètre du contexte, avec la moyenne du
  périmètre, et la liste des matchs écartés faute d'arbitre désigné (nombre et lien), pour suivre la qualité des
  désignations.
- **Match** : dans la fiche d'un match de la page Matchs, les médailles et étiquettes actives, avec leur badge
  de surface.

Les profils au-delà de 2 ne voient ni la page ni les éléments non publiés. La spec de page admin détaillée
(`DOC/specs/PAGE_MEDAILLES.md`) sera dérivée de cette section avant implémentation.

## 10. Critères d'acceptation

**Éligibilité**

- **MED-01** — Étant donné un match terminé non validé, quand on demande sa feuille, alors `medals` est vide et
  aucune ligne n'existe dans `kp_match_medal`.
- **MED-02** — Étant donné un match validé dont le total des buts de A diffère de `ScoreA`, quand on calcule, alors
  `timeline_reliable = false` et seules les médailles **S** sont attribuées.
- **MED-03** — Étant donné un match validé dont un but n'a pas de temps, quand on calcule, alors
  `timeline_reliable = false`.
- **MED-04** — Étant donné un match dont un score est un forfait (non numérique), alors aucune médaille.
- **MED-05** — Étant donné des buts en période `TB`, alors ils ne comptent pour aucune médaille ni pour la fiabilité.
- **MED-06** — Étant donné un match de placement validé, alors il attribue des médailles comme un autre match.

**Axe de temps et exclusions**

- **MED-07** — Étant donné un but en `M2` avec 9:10 restant, alors son temps écoulé est 650 s ; avec un temps restant
  de 11:30 en `M2`, la durée retenue de `M2` est 720 s.
- **MED-08** — Étant donné un carton jaune de B à 05:00 restant en `M1` et un but de A à 04:00 restant, alors le but
  de A est `powerplay` et un but de B à 03:30 n'est pas en infériorité (exclusion levée).
- **MED-09** — Étant donné un carton vert de B à 05:00 restant en `M1` et un but de A à 02:50 restant, alors le but
  n'est pas `powerplay` (130 s > 120 s).
- **MED-10** — Étant donné un carton `D` de B en `M1` puis trois buts de A en `M2` et en `P1`, alors les trois buts
  sont `powerplay` (infériorité jusqu'à la fin du match, non levée par un but).
- **MED-11** — Étant donné `permanentCards` contenant un nouveau code de carton noir, alors ce carton se comporte
  comme `D` sans autre changement de code.
- **MED-12** — Étant donné un carton de B à 00:30 restant en `M1` et un but de A à 09:20 restant en `M2`, alors le
  but est `powerplay` (30 s + 40 s < 120 s).
- **MED-13** — Étant donné une exclusion de chaque côté en cours, quand A marque, alors le but n'est ni `powerplay`
  ni `shorthanded`.
- **MED-14** — Étant donné un carton de A et un but de A à la même seconde, alors le but est `shorthanded`.
- **MED-15** — Étant donné trois cartons temporaires de B en cours, alors seules 2 exclusions sont comptées.

**Médailles et étiquettes**

- **MED-16** — `opener` va à l'équipe et au joueur du premier but sur l'axe de temps.
- **MED-17** — Étant donné A mène 1-0, B égalise, puis A gagne 3-1, alors A n'a pas `wire_to_wire`.
- **MED-18** — Étant donné B mène 4-1 puis A gagne 5-4, alors A reçoit `comeback` ; avec un final 4-4 sans
  prolongation, A reçoit `fightback`.
- **MED-19** — Étant donné A encaisse à 06:00 restant et marque à 05:01 restant dans la même période, alors A et le
  buteur reçoivent `bounce_back` ; à 05:00 restant (60 s), non.
- **MED-20** — Étant donné A marque 4 buts consécutifs, alors une seule `scoring_run` ; deux séries de 3 séparées par
  un but de B donnent deux médailles.
- **MED-21** — Étant donné un match décidé en `P2`, alors les deux équipes reçoivent `extra_time` et `marathon`, le
  vainqueur et le buteur `golden_goal`.
- **MED-22** — Étant donné un match terminé 0-0, alors les deux équipes reçoivent `clean_sheet` ; une équipe sans
  carton reçoit `fair_play`.
- **MED-23** — Étant donné B exclue deux fois sans encaisser pendant ces exclusions, alors B reçoit `penalty_kill`.
- **MED-24** — Étant donné un joueur auteur de 3 buts, alors `hat_trick` (même sans timeline fiable) ; si ces buts
  sont consécutifs dans le match, aussi `natural_hat_trick`.
- **MED-25** — Étant donné A gagne 4-2, alors le 3ᵉ but de A porte `game_winner`.
- **MED-26** — Étant donné le but décisif à 00:45 restant en `M2`, alors `late_winner` ; une égalisation dans la même
  fenêtre d'un match qui va en prolongation porte `lifeline`. Le résultat est le même pour un match en mi-temps de
  7 min (fenêtre lue sur le temps restant).
- **MED-27** — Étant donné un but d'un membre `Capitaine = 'E'` ou sans joueur, alors médaille d'équipe seulement.
- **MED-28** — Étant donné un match avec 3 changements de leader, alors il reçoit l'étiquette `thriller`.

**Seuils et recalcul**

- **MED-29** — Étant donné un seuil modifié dans `config/packages/match_medals.yaml`, quand on recherche ce seuil ailleurs
  dans le code, des règles ou des explications, alors on ne le trouve pas (une seule définition).
- **MED-30** — Étant donné les saisons 2025 et 2026 calculées avec `bounceBackSeconds = 30`, quand le seuil passe à
  45 et qu'on lance le calcul complet de 2026, alors seules les médailles de 2026 changent, et `kp_medal_season`
  garde 30 pour 2025 et 45 pour 2026.
- **MED-31** — Étant donné un match de 2025 validé après le changement de seuil, quand `sync` passe, alors il est
  calculé avec les seuils de 2025.
- **MED-32** — Étant donné une saison jamais calculée, quand `sync` traite un de ses matchs, alors la saison reçoit
  d'abord la copie des seuils actuels.
- **MED-33** — Étant donné un match validé dans le legacy, quand `sync` passe, alors ses médailles existent ;
  repassée sans changement, elle ne réécrit rien (`source_hash` identique). Dévalidé, ses médailles disparaissent.
- **MED-34** — Étant donné une `rules_version` du code supérieure à celle d'une saison, alors l'admin signale la
  saison, et aucun recalcul n'a lieu sans commande.

**Catalogue, publication et explications**

- **MED-35** — Étant donné un élément actif sans surface, alors il n'apparaît dans aucune réponse publique
  (feuille, stats, catalogue, équipe) et son kind renvoie 404 ; il apparaît dans les endpoints admin.
- **MED-36** — Étant donné un élément non publié déjà calculé sur plusieurs saisons, quand un profil 1 le publie sur
  app3, alors il apparaît aussitôt dans app3 sur toutes ces saisons, sans recalcul.
- **MED-37** — Étant donné une statistique publiée sur app3 seulement, alors `…/stats?surface=app3` la liste,
  `…/stats?surface=app2` ne la liste pas et `…/stats/{kind}?surface=app2` renvoie 404 ; sans `surface`, 400.
- **MED-38** — Étant donné une médaille publiée sur app3 seulement (`fair_play`), alors elle est absente de la
  feuille de match app2 et présente sur la fiche équipe app3.
- **MED-39** — Étant donné un élément `retired`, alors il n'apparaît nulle part et n'est plus calculé.
- **MED-40** — Étant donné un profil 2 ou plus (profil 3 ou plus avant le 15/12/2026, § 13.13), alors la page
  Médailles d'app4 et les endpoints `/admin/medals/*` lui sont refusés (403) et le menu ne la propose pas.
- **MED-41** — Étant donné une explication contenant `{bounceBackSeconds}`, alors elle s'affiche avec 30 pour une
  saison calculée à 30 et 45 pour une saison calculée à 45.
- **MED-42** — Étant donné le site en français, alors une pastille affiche « Supériorité · Powerplay » ; en anglais,
  « Powerplay ».
- **MED-43** — Toute modification du catalogue dans l'admin est journalisée (auteur, élément, avant / après).
- **MED-44** — Aucune réponse publique ne contient de numéro de licence.

**Affichage**

- **MED-45** — Étant donné un match validé médaillé, la feuille de match app2 affiche le bloc « Médailles » ; chaque
  pastille a un nom écrit, une explication en info-bulle et un `aria-label`.
- **MED-46** — Étant donné une timeline non fiable, la feuille de match app2 affiche les médailles S et la mention
  « Médailles chronologiques indisponibles (feuille incomplète) ».
- **MED-47** — L'onglet Stats d'app3 affiche les statistiques publiées sur app3 avec leur explication et le nombre de matchs
  pris en compte, sans code spécifique autre que les libellés.
- **MED-48** — La page `/medals` d'app3 liste les éléments publiés sur app2 ou app3, et seulement eux, avec leurs deux noms et
  leur explication.
- **MED-49** — La fiche équipe d'app3 affiche les médailles de la saison publiées sur app3, chaque compteur menant aux matchs.

**Arbitres**

- **MED-50** — Étant donné un match validé dont `Matric_arbitre_principal` et `Matric_arbitre_secondaire` sont vides
  ou à 0 (arbitres saisis seulement en texte), alors il ne compte dans aucune statistique d'arbitrage ni médaille
  d'arbitre.
- **MED-51** — Étant donné un match avec 3 cartons, un arbitre principal désigné X et un secondaire désigné Y, alors
  `referee_cards` compte 3 cartons pour X **et** 3 pour Y ; la moyenne du périmètre compte ce match une fois (3).
- **MED-52** — Étant donné un match où seul le principal X est désigné, alors il compte pour X, pas pour
  `referee_pairs`.
- **MED-53** — Étant donné le même numéro de licence en principal et en secondaire, alors le match compte une fois
  pour cet arbitre.
- **MED-54** — Étant donné un arbitre avec 4 matchs arbitrés sur le périmètre (`refereeMinGames = 5`), alors ses
  indicateurs de cartons affichent « — » et il apparaît dans `referee_games`.
- **MED-55** — Les statistiques d'arbitrage sont triées par nombre de matchs arbitrés puis par nom, jamais par
  nombre de cartons.
- **MED-71** — *(rules v3 ; depuis la v4, les paliers ne se cumulent plus : MED-85)* Étant donné un joueur auteur de 4 buts, alors `quadruple` (en plus de `hat_trick`, les médailles
  « au moins N buts » se cumulent) ; avec 3 buts, pas de `quadruple`. Si les 4 buts se suivent sans but adverse ni
  d'un autre joueur entre eux, alors `natural_quadruple` en plus ; un but adverse entre eux l'écarte.
- **MED-72** — Étant donné un match 0-0 sans carton arbitré par X et Y, alors X et Y reçoivent `ref_calm_game` (et
  `ref_smooth_game`) ; un seul but ou un seul carton l'écarte. Un match sans temps saisi suffit (niveau score).
- **MED-56** — Étant donné un match sans carton arbitré par X et Y, alors X et Y reçoivent `ref_smooth_game`.
- **MED-57** — Étant donné une désignation d'arbitre modifiée sur un match validé, quand `sync` passe, alors ses
  statistiques et médailles d'arbitres sont recalculées (`source_hash` changé).
- **MED-58** — `referee_games` distingue les matchs comme principal et comme secondaire ; aucune statistique ne
  répartit les cartons par rôle.
- **MED-59** — Aucune réponse publique d'arbitrage ne contient de numéro de licence.

**Pictogrammes**

- **MED-60** — Chaque élément du catalogue a un pictogramme SVG servi par api2 ; un élément sans pictogramme dédié
  affiche celui de sa famille.
- **MED-61** — Dans app2, app3, le Scoring d'app4 et les PDF, un but est représenté par le pictogramme `goal`
  (ballon de kayak-polo) dans la couleur de son équipe, et non plus par un cercle ou un disque.

**Blason et page équipe d'app2** (10/11/2026)

- **MED-62** — Toute médaille s'affiche dans un blason plein de la couleur de sa famille, avec le filigrane « KPI »
  en haut à gauche et le compteur en pastille quand il dépasse 1 ; un nom de médaille reste accessible (`aria-label`,
  info-bulle).
- **MED-63** — Étant donné une équipe et un groupe (ou un événement), alors `…/team/{teamId}/medals` renvoie ses
  médailles d'équipe et de joueur publiées sur app2, sans numéro de licence ; une équipe inconnue renvoie 404.
- **MED-64** — Les médailles ne comptent que les matchs validés du périmètre demandé : un match d'une autre journée
  ou d'un autre événement n'y apparaît pas.
- **MED-65** — Dans le tableau des joueurs de la page équipe d'app2, l'en-tête de la colonne des buts est le ballon
  et chaque joueur y a son nombre de buts en chiffres (rien pour zéro).
- **MED-75** — Sur la feuille de match d'app2, la frise horizontale n'est pas affichée quand tous les buts et cartons
  ont un temps au début de leur période (10:00, 05:00 en prolongation) ou à 00:00 (temps non saisis) ; la liste des
  faits reste. Les liens d'app3 vers app2 s'ouvrent dans un nouvel onglet.

**Seuils, recalcul et suppression depuis l'admin** (11/11/2026)

- **MED-66** — Étant donné le profil 1, quand il enregistre `bounceBackSeconds = 45`, alors les seuils actuels valent 45
  (les saisons déjà calculées gardent les leurs) et le changement est journalisé ; un profil 2 reçoit 403.
- **MED-67** — Un seuil hors de ses bornes, inconnu ou de mauvais type est refusé (400) sans rien enregistrer ;
  *Rétablir* revient aux valeurs du fichier.
- **MED-68** — Étant donné des seuils modifiés, quand le profil 1 recalcule la saison 2998, alors ses seuils figés sont
  les seuils actuels et ses médailles sont recalculées ; les autres saisons sont intactes.
- **MED-69** — Quand le profil 1 supprime les calculs de la saison 2998, alors plus aucune médaille, étiquette, carton,
  désignation ni ligne de saison n'existe pour elle, et ni `sync` ni la validation d'un match ne les recréent ; un
  calcul complet la remet en service.
- **MED-73** — Un calcul complet lancé depuis l'admin s'exécute dans un processus à part (la requête répond 202) ; un
  seul à la fois (409) ; son état (en cours, terminé avec le nombre de matchs, erreur) est relu par la page, qui peut
  être quittée ; un calcul « en cours » depuis plus d'une heure est signalé en erreur. Le journal nomme l'utilisateur.
- **MED-74** — Étant donné une feuille de match d'app2 ouverte depuis le site public, alors app2 se place sur le
  périmètre du match : l'événement du lien (`?event=`) s'il le contient, sinon la sélection actuelle si elle contient
  le match, sinon le **groupe** du match ; les autres matchs et les équipes auxquels on navigue ensuite sont ceux de ce
  périmètre. `GET /game-sheet/{id}` renvoie pour cela `context: { season, group, events }` (événements publiés).
**Fiabilité de la timeline et contrôle des matchs** (11/11/2026)

- **MED-76** — Étant donné un but à 10:00 restant en `M1` (ou un carton à 10:00 en `M2`, ou un but à 05:00 en `P1`)
  parmi des faits aux temps réels, alors `timeline_reliable = false`, `timeline_issue = period_start`, et ni
  `fast_start` ni `bounce_back` n'est attribué ; un but à 09:59 en `M1` ne l'écarte pas.
- **MED-77** — Étant donné deux buts de la même période au même temps restant, alors `timeline_issue = same_instant` ;
  un carton et un but au même temps (MED-14), ou deux buts au même temps dans deux périodes, ne l'écartent pas.
- **MED-78** — `timeline_issue` vaut `score_mismatch` (MED-02), `untimed` (MED-03), et NULL pour un match fiable ou
  non éligible ; la `rules_version` passe à 3.
- **MED-79** — `GET /admin/medals/catalog/{code}/games?season=` renvoie les matchs de la saison qui ont l'élément, avec
  `total` et pour chacun ses attributions ; un code inconnu ou une statistique → 404 ; une saison invalide → 400 ;
  profils 1 et 2 seulement. `GET /admin/medals/seasons/{season}/unreliable?issue=` renvoie les matchs écartés pour
  cette raison ; une raison inconnue → 400. `GET /admin/medals/seasons` donne `issues` par saison.
- **MED-80** — Dans app4, le nombre d'attributions d'un élément du catalogue et chaque raison d'écartement d'une saison
  ouvrent la liste des matchs concernés, chacun avec un lien vers sa feuille app2 ; la page n'a ni colonne ni onglet
  de plus.
- **MED-81** — Étant donné A gagne 3-2 et le 3ᵉ but de A est le dernier du match, marqué à 2-2, alors son buteur
  reçoit `tiebreaker` (en plus de `game_winner`) ; un but en or (prolongation) le reçoit aussi. A gagne 4-2, ou A mène
  3-1 puis B réduit à 3-2 : pas de `tiebreaker` (le but décisif n'est pas le dernier du match). Niveau T : une feuille
  non fiable ne l'attribue pas, même pour un but en or, d'où un nombre inférieur à celui de `golden_goal`.
- **MED-70** — L'admin demande une confirmation avant de recalculer ou de supprimer, et la dit en une phrase (saison,
  nombre de matchs, conséquence) ; le profil 2 ne voit aucun bouton d'action.

**Saison 2027 : paliers, Jeu collectif, Esprit sportif, groupes, étoiles, collection** (11/12/2026, § 13)

- **MED-82** — Étant donné une série de 9 buts consécutifs de A (seuils 5 / 7 / 9), alors A reçoit une seule médaille,
  `scoring_run_3`, repérée au 9ᵉ but ; une série de 6 donne `scoring_run`, de 7 ou 8 `scoring_run_2`.
- **MED-83** — Étant donné un but marqué 4 s après un but adverse (seuils 15 / 10 / 5 s), alors l'équipe et le buteur
  reçoivent `bounce_back_3` et rien d'autre de cette échelle ; à 7 s, `bounce_back_2` ; à 12 s, `bounce_back` ; à 15 s,
  rien.
- **MED-84** — Étant donné un but à 8 s du début d'une mi-temps, alors `fast_start_2` seul ; à 12 s, `fast_start`.
  Étant donné 3 exclusions de B traversées sans encaisser, alors B reçoit `penalty_kill_2` seul ; 2, `penalty_kill`.
- **MED-85** — Étant donné un joueur auteur de 5 buts, alors `quintuple` seul (ni `quadruple` ni `hat_trick`) ; 4 buts,
  `quadruple` seul ; 3 buts, `hat_trick`. Quatre buts consécutifs d'un joueur donnent `natural_quadruple` seul.
- **MED-86** — Étant donné 5 joueurs différents de A qui marquent (`teamPlayScorers = 5`), alors A reçoit `team_play`,
  même sans timeline fiable ; 4 buteurs plus des buts d'un entraîneur ou sans joueur : pas de `team_play`.
- **MED-87** — Étant donné un match de N15 avec N15 dans `sportSpiritCompetitions`, alors ni `big_win`, ni
  `scoring_run_2` / `_3`, ni `quadruple`, `quintuple`, `natural_quadruple` ne sont attribués ; une série de 9 buts y
  donne `scoring_run`, 5 buts d'un joueur `hat_trick`, une cage inviolée `clean_sheet`. Le même match dans une
  compétition hors liste les attribue.
- **MED-88** — Étant donné des seuils d'une échelle non ordonnés (ex. `scoringRunGoals2` ≤ `scoringRunGoals`), alors
  `PUT /admin/medals/thresholds` répond 400 et n'enregistre rien ; une liste « Esprit sportif » avec un code invalide
  aussi. Une liste valide est copiée dans les seuils de la saison au calcul complet.
- **MED-89** — `GET /medals/catalog?season=` renvoie `sport_spirit` (compétitions, médailles retenues, explications FR
  et EN générées depuis leurs noms) et, par élément, `sport_spirit_withheld`, `stars` et `rate`.
- **MED-90** — La feuille de match d'un match de compétition « Esprit sportif » renvoie `medals.sport_spirit = true` ;
  une statistique dont toutes les compétitions sont dans la liste renvoie `summary.sport_spirit = true`, et `false`
  dès qu'une ne l'est pas.
- **MED-91** — Dans app2 (feuille de match, page équipe) et app3 (statistiques de médailles, page `/medals`), un
  périmètre « Esprit sportif » affiche le badge « Esprit sportif », dont l'explication apparaît au survol et au
  toucher (`title` et texte accessible) ; dans l'admin, le badge marque les médailles retenues du catalogue.
- **MED-92** — Étant donné une équipe sans carton sur ses 4 matchs d'un groupe terminé, alors le calcul des médailles
  de groupe lui donne `group_fair_play` ; avec 3 matchs, ou un carton, non. Au moins 3 cages inviolées sur au moins 4
  matchs : `group_wall` ; aucune défaite sur au moins 4 matchs : `group_unbeaten`.
- **MED-93** — Étant donné un groupe dont un match publié n'est pas validé, alors il ne reçoit aucune médaille de
  groupe ; un second calcul, une fois le groupe terminé, les attribue et remplace celles de la saison sans doublon.
- **MED-94** — `POST /admin/medals/seasons/{season}/groups` est réservé au profil 1 (403 au profil 2), journalisé, et
  renvoie le nombre de groupes calculés et de médailles ; les médailles de groupe apparaissent dans les médailles
  d'équipe de la fiche équipe d'app3 et de la page équipe d'app2 (périmètre du groupe), si elles sont publiées sur la
  surface. *Supprimer les calculs* de la saison les efface.
- **MED-95** — Au calcul complet d'une saison, ses étoiles sont mesurées sur les trois saisons précédentes (niveau
  national), recalculées en mémoire avec les seuils de la saison : une médaille obtenue par 4 % des équipes-matchs
  possibles a 3 étoiles, par 0,5 % 5 étoiles ; rien n'est écrit pour les saisons mesurées. `sync` ne change pas les
  étoiles.
- **MED-96** — Une médaille T se mesure sur les seuls matchs à timeline fiable ; une médaille retenue « Esprit
  sportif » sans les matchs des compétitions de la liste ; sans aucun match possible, `stars = null`.
- **MED-97** — Les médailles d'une équipe (app2, app3) et d'un match (app2) s'affichent de la plus rare à la plus
  commune, chaque blason avec ses étoiles (au-dessus de lui depuis le § 13.10) et un `aria-label` qui les dit.
- **MED-98** — Dans le catalogue de l'admin, la colonne Étoiles s'affiche et un clic sur l'en-tête Type, Données,
  Attributions, Statut ou Étoiles trie la liste, un second clic inverse l'ordre ; par défaut, attributions
  décroissantes.
- **MED-99** — `medals_collection` donne pour chaque équipe le nombre de médailles différentes obtenues et le nombre
  de médailles existant dans ses compétitions (sans les médailles retenues pour une équipe dont toutes les compétitions
  du périmètre sont « Esprit sportif ») ; la `rules_version` passe à 4.

## 11. Hors périmètre et questions ouvertes

**Hors périmètre (lots suivants)** :

- Incrustations TV / live (« Premier but ! », « Supériorité » en direct) : demanderait le calcul sur matchs non
  validés.
- Fiche joueur publique, collection de joueur et collection de carrière (la collection d'équipe de la saison est au § 13.7).
- Exploit contre plus fort (piste E de l'étude) et seuils par catégorie (remplacés par la liste « Esprit sportif », § 13.4).
- Tirs (`T`) et arrêts (`A`) : médailles de gardien et d'efficacité dès que ces faits seront saisis régulièrement.
- Agrégats de saison toutes compétitions, palmarès historique des médailles. Les badges partageables ont leur spec :
  [FEATURE_MEDAL_SHARING.md](FEATURE_MEDAL_SHARING.md) (16/12/2026).
- Statistiques par rôle d'arbitre (impossible sans saisie de l'arbitre auteur de chaque carton).
- Statistiques des autres officiels (secrétaire, chronométreur, juges de ligne).

**Questions ouvertes** : aucune (Q1 à Q5 tranchées les 08 et 09/11/2026, cf. § 1.1).

**Maquettes (validées les 09 et 10/11/2026, dont `blasons` et `app2-equipe`)** : [maquettes/](maquettes/README.md#médailles-et-statistiques-de-timeline) (`pictogrammes`, `medailles`,
`stats-medailles`, `equipe-medailles`, `app2-feuille`, `admin-medailles`, `blasons`, `app2-equipe`).

## 12. Implémentation (09/11/2026)

Livrée sur la branche `claude/optimistic-cray-9nl0r6` ; déploiement : [rollout checklist](../../developer/archive/features/MATCH_MEDALS_ROLLOUT_CHECKLIST.md).

| Brique | Où | Tests |
|---|---|---|
| Moteur | `sources/api2/src/MatchMedals/` (`MatchTimeline`, `Rule/*`, `MatchMedalCalculator`) | `tests/Unit/MatchMedals/` (MED-01 à 29, 53, 56) |
| Persistance, commandes | `MatchMedalRepository`, `MatchMedalService`, `app:match-medals:compute` / `:sync`, recalcul dans `AdminGamesController` | `tests/Integration/MatchMedalsPersistenceTest.php`, `MatchMedalsValidationTest.php` |
| Endpoints, statistiques | `Catalog/MedalCatalog`, `Stats/*` (20 statistiques), `MatchMedalReader`, `PublicMedalsController`, `AdminMedalsController` | `tests/Integration/MatchMedalsEndpointsTest.php` |
| app3 | `components/medal/` (dont `MedalShield.vue`), `pages/medals/index.vue`, `components/team/TeamMatchMedals.vue`, onglet Stats, liste des matchs | `tests/unit/medals.spec.ts`, `tests/nuxt/medals.spec.ts` |
| app2 | `components/GameMedals.vue`, `MedalPill.vue`, `MedalShield.vue`, `GoalCount.vue`, `TeamPlayerStats.vue`, `pages/team/[[team]].vue`, `GameEventIcon.vue` (ballon) | lint (app2 n'a pas de tests) |
| app4 | `pages/medals/index.vue` | `tests/unit/medals.spec.ts` |

**Écarts assumés par rapport aux sections précédentes** :

- **Page équipe d'app2** (§ 9.1) : un point d'accès par compétition s'ajoute à ceux de l'événement et du groupe, pour que chaque tableau d'un groupe ne montre que les médailles de sa compétition. Les joueurs des statistiques et des médailles se retrouvent par leur **nom** (aucun numéro de licence dans les réponses médailles). Le blason de **64 px** est utilisé pour les médailles d'équipe (la maquette annonçait aussi 56 px par défaut) ; sur la page d'explications, 88 px.

- **Surface** (§ 6.4) : sur les endpoints de compétition, `surface` vaut `app3` par défaut (au lieu d'un 400) pour
  qu'app3 reste déployable indépendamment ; une valeur inconnue ou `admin` renvoie 400. Les kinds des statistiques de
  timeline ne sont listés que si la compétition a au moins un match calculé (pas d'onglet vide).
- **Événement** (§ 3.4, § 6.4) : l'onglet Stats d'un événement montre la compétition choisie (comme les autres
  statistiques, EVT-07) ; pas d'endpoint `/event/{id}/stats` propre.
- **Étiquettes dans les listes d'app3** : endpoint dédié `/competition/{season}/{code}/labels` plutôt qu'un champ de
  plus dans le format des matchs partagé avec app2.
- **Pictogrammes** (§ 7.1) : le catalogue renvoie aussi le dessin en ligne (`icon_svg`), car un masque CSS chargé
  depuis une autre origine exigerait du CORS sur les fichiers statiques.
- **Admin** (§ 9.3) : page dans le groupe **Opérations** d'app4 (la rubrique Statistiques n'est pas un menu).
- **Discipline** (§ 3.4) : cartons par couleur et par match ; les minutes d'infériorité ne sont pas calculées.
- **Fiabilité** (§ 5.1, 11/11/2026) : règles 7 et 8 ajoutées après mesure (rules v3), raison stockée dans
  `kp_match_insight.timeline_issue` (migration `2026-11-11_public_site_match_medals_timeline_issue.sql`) ; les saisons
  calculées avant gardent `NULL` (« raison à recalculer » dans l'admin) jusqu'à leur recalcul. La règle de la frise
  d'app2 (`hasRecordedTimes`) reste « au moins un temps saisi » (elle décide d'afficher une frise, pas de la fiabilité
  d'un calcul) ; seule sa notion de début de période est alignée (05:00 en prolongation). Contrôle depuis l'admin :
  `MedalAudit`, `components/MedalGamesModal.vue` (tests MED-76 à 80 : `EligibilityTest`, `MatchMedalsEndpointsTest`,
  `tests/unit/medals.spec.ts` d'app4).
- **Goal Fest** (§ 3.3) : décidé à la lecture (il dépend de toute la compétition), jamais stocké.

**Reste à faire** (lots suivants) :

- app2 : statistiques de l'événement et du groupe publiées sur app2 (pas d'endpoint d'événement, cf. ci-dessus).
- app4 : médailles d'un match dans la page Matchs (l'endpoint `/admin/medals/games/{id}` existe).
- Symbole du but (§ 7.2) : ballon dans le Scoring d'app4 et dans les PDF (fait dans app2).

**Saison 2027 (§ 13, rules v4, 11/12/2026)** — branche `claude/match-medals-2027`, migration
`Version20261212100000` (type `group`, `kp_medal_season.stars` / `stars_source`, table `kp_group_medal`, 12 éléments
du catalogue non publiés) :

| Brique | Où | Tests |
|---|---|---|
| Paliers, *Jeu collectif*, « Esprit sportif » | `Rule/Tiers.php`, `Rule/ScoringRun`, `BounceBack`, `FastStart`, `PenaltyKill`, `HatTrick`, `NaturalHatTrick`, `TeamPlay`, `MatchTimeline::isAwardable`, `MedalThresholds` (échelles ordonnées, liste) | `tests/Unit/MatchMedals/Season2027RulesTest.php` (MED-82 à 88) |
| Étoiles | `MedalRarity`, `RaritySample`, mesurées par `MatchMedalService::computeSeason` | `RarityTest.php`, `MatchMedalsSeason2027Test.php` (MED-95) |
| Médailles de groupe | `GroupMedalService`, `app:match-medals:groups`, `POST /admin/medals/seasons/{season}/groups` | `MatchMedalsSeason2027Test.php` (MED-92 à 94) |
| Collection | `Stats/MedalsCollectionStat` | MED-99 |
| app4 | `pages/medals/index.vue` (colonne Étoiles, tri, badge, liste, bouton groupes), `components/MedalSortButton.vue` | `tests/unit/medals.spec.ts` (MED-88, 97, 98) |
| app3 | `components/medal/MedalStars.vue`, `MedalSportSpiritBadge.vue`, `pages/medals/index.vue`, `TeamMatchMedals.vue`, `MedalStatView.vue` | `tests/unit/medals.spec.ts`, `tests/nuxt/medals.spec.ts` (MED-89, 91, 97) |
| app2 | `MedalPill.vue` (étoiles), `MedalSportSpiritBadge.vue`, `GameMedals.vue`, `pages/team/[[team]].vue` | lint |
| Réglages par saison (§ 13.9, 14/12/2026) | `MedalSeasonSettings`, `MedalCatalog::updateSeason`, `GroupMedalService::groups` / `saveSelection`, migration `Version20261215100000` ; app4 `pages/medals/index.vue`, `components/MedalGroupSelection.vue` | `MatchMedalsSeasonSettingsTest.php` (MED-100 à 103), `tests/unit/medals.spec.ts` (MED-103) |
| Lisibilité publique (§ 13.10, 15/12/2026) | app3 `MedalShield.vue` / `MedalStars.vue` (étoiles au-dessus), `MedalPill.vue` (nom accessible), `MedalStatView.vue` (en-têtes, sujet, collection, délai), `utils/medals.ts` (`statSubject`, `statSubjectKind`, `formatStatCell`) ; app2 `MedalShield.vue`, `MedalPill.vue` | app3 `tests/unit/medals.spec.ts`, `tests/nuxt/medals.spec.ts` (MED-105 à 107) |
| Catalogue allégé, « Attribuée à » (§ 13.11, 15/12/2026) | app4 `utils/medals.ts` (`audiences`, `hasAudience`, tri `audience`), `pages/medals/index.vue` (colonne, filtre, seuils sous le nom, icône Modifier) | app4 `tests/unit/medals.spec.ts` (MED-108) |
| Saisies irréalistes (§ 13.12, 15/12/2026) | `TimelineIssue::Compressed` / `UntimedCompetition`, `MatchTimeline::hasCompressedPeriod`, seuils `compressedMinEvents`, `compressedMaxGapSeconds`, `untimedCompetitions`, `rules_version` 5, `MedalAudit::reliabilityByCompetition`, route `GET /admin/medals/seasons/{season}/reliability` ; app4 `components/MedalReliability.vue`, `utils/medals.ts` (`toggledCode`) | `EligibilityTest.php` (MED-109, 110), `MatchMedalsSeasonSettingsTest.php` (MED-110, 111), app4 `tests/nuxt/medal-reliability.spec.ts`, `tests/unit/medals.spec.ts` (MED-112) |
| Administration au profil 1 (§ 13.13, 15/12/2026) | `AdminMedalsController` (`ROLE_SUPER_ADMIN` sur toute la classe) ; app4 `components/admin/Header.vue`, `pages/medals/index.vue` (plus de mode lecture seule) | `MatchMedalsEndpointsTest.php` (MED-40) |
| Tri des médailles des joueurs (§ 13.14, 15/12/2026) | `AbstractMedalStat::ranked` (départage), `MedalsPlayersStat` (`distinct`) | `RankedStatTest.php` (MED-113) |
| Minutes des buts en graphique, publication groupée (§ 13.15, 15/12/2026) | `GoalTimingStat` (tranches par mi-temps, `period`), `MedalCatalog::publishAll`, route `PATCH /admin/medals/catalog` ; app3 `MedalGoalTimingChart.vue`, `utils/medals.ts` (`goalTimingGroups`) ; app4 `pages/medals/index.vue` (case d'en-tête, confirmation), `utils/medals.ts` (`publicationState`) | `MatchMedalsEndpointsTest.php` (MED-114, 116), app3 `tests/unit/medals.spec.ts`, `tests/nuxt/medals.spec.ts` (MED-115), app4 `tests/unit/medals.spec.ts` (MED-116) |
| Lisibilité des statistiques, 2e passe (§ 13.16, 15/12/2026) | `AbstractMedalStat::ranked` (`ascending`, valeur absente en dernier), `AbstractRefereeStat::refereeRows` (`sortKey`), `OpenerWinsStat`, `DisciplineStat`, `RefereeSmoothRateStat`, `GoalTimingStat` + `MedalStatsData::hasKnockoutCompetition`, `RefereeCardTimingStat` (`period_seconds`) ; app3 `MedalStatView.vue` (lien app2, étiquettes, mini barres), `MedalMiniBars.vue`, `MedalGoalTimingChart.vue`, `utils/medals.ts` (`periodLabel`, `histogramRows`, sujet `pair`) | `MatchMedalsEndpointsTest.php` (MED-117, 118), `RankedStatTest.php`, app3 `tests/unit/medals.spec.ts`, `tests/nuxt/medals.spec.ts` (MED-119) |
| Motifs des cartons (§ 13.17) ; rubriques et cartons par match (§ 13.18), 15/12/2026 | `RefereeCardReasonsStat` (répartition, motif précisé), `RefereePairsStat` (`summary.min_games`) ; app3 `results/tab/Stats.vue` (rubriques), `MedalStatView.vue` (répartition, moyenne et contexte, note des binômes), `utils/medals.ts` (`statSections`) | `MatchMedalsEndpointsTest.php` (MED-120), app3 `tests/unit/medals.spec.ts` (MED-122), `tests/nuxt/medals.spec.ts` (MED-121 à 123) |
| Noms des seuils (§ 13.19, 15/12/2026) | app4 `i18n` (`medals.threshold_names`), `pages/medals/index.vue` (`thresholdLabel`) | app4 `tests/unit/medals.spec.ts` (MED-124) |
| Compétitions exclues (§ 13.20, 15/12/2026) | api2 `MedalThresholds` (`excludedCompetitions`), `MatchTimeline` (éligibilité), `match_medals.yaml` ; app4 `pages/medals/index.vue` (`COMPETITION_LISTS`), `i18n` | api2 `EligibilityTest` (MED-125) ; app4 `tests/unit/medals.spec.ts` (MED-125) |
| Points et lisibilité des médailles des équipes et des joueurs (§ 13.21, 15/12/2026) | api2 `AbstractMedalStat::rankedTallies` (`points`, `total`, `distinct`), `MedalStatQuery::points` (étoiles de la saison), `MedalsTeamsStat`, `MedalsPlayersStat` ; app3 `MedalStatView.vue` (case ★, en-têtes blasons, familles, légende, noms au clic), `MedalPill.vue` (`size`), `utils/medals.ts` (`tallyColumns`, `rarestMedals`, `hiddenCommonCount`) | `MatchMedalsEndpointsTest.php` (MED-126), app3 `tests/unit/medals.spec.ts`, `tests/nuxt/medals.spec.ts` (MED-127 à 129) |
| Saisons de la fiche équipe (§ 13.22, 15/12/2026) | app3 `team/TeamMatchMedals.vue` (saisons calculées, message sans médaille) | app3 `tests/nuxt/medals.spec.ts` (MED-130) |

Écart : sur app2, les étoiles sont celles de la saison la plus récente calculée (le catalogue d'app2 n'a pas de
saison) ; sur app3, celles de la saison affichée.


## 13. Saison 2027 : rareté, paliers, esprit sportif, groupes, collection (amendement du 11/12/2026)

Décisions Q1 à Q19 de l'[étude de calibrage](../../developer/archive/features/MATCH_MEDALS_CALIBRATION_STUDY.md) (§ 10).
Les règles changent : `rules_version` passe à **4** ; chaque saison concernée se recalcule depuis l'admin (§ 6.3).

### 13.1 Seuils 2027

Les seuils du fichier deviennent ceux arrêtés pour 2027 (§ 5.4) : *Série* 5 buts, *Réplique* 15 s, *Entrée express*
15 s, *Suspense* 2 changements de leader, *Chassé-croisé* 5 égalisations ; *Remontée* reste à 3 buts, *Large
victoire* à 5. Les remplacements déjà enregistrés dans l'admin gardent la priorité. Les nouveaux seuils (paliers,
*Jeu collectif*, groupes, liste « Esprit sportif ») s'ajoutent à la même liste, se modifient au même endroit
(profil 1) et sont copiés avec les autres dans `kp_medal_season`. Une saison calculée avant leur existence les prend
dans les seuils actuels tant qu'elle n'est pas recalculée.

Les seuils d'une même échelle doivent rester **ordonnés** (sinon 400, rien n'est enregistré) :
`scoringRunGoals < scoringRunGoals2 < scoringRunGoals3`, `bounceBackSeconds > bounceBackSeconds2 > bounceBackSeconds3`,
`fastStartSeconds > fastStartSeconds2`, `penaltyKillExclusions < penaltyKillExclusions2`,
`hatTrickGoals < quadrupleGoals < quintupleGoals`.

### 13.2 Paliers (piste B)

Une médaille à paliers a **un code par palier** (chacun son nom, son explication, ses étoiles, ses surfaces) ; pour
une même occurrence (une série, un but, une équipe dans un match, un joueur dans un match), **seul le plus haut palier
atteint est attribué**, une fois. Les paliers ne se cumulent pas.

| Échelle | Palier 1 | Palier 2 | Palier 3 | Occurrence |
|---|---|---|---|---|
| *Série* | `scoring_run` **Série · Scoring Run** (*5* buts) | `scoring_run_2` **Grande série · Big Run** (*7*) | `scoring_run_3` **Série record · Epic Run** (*9*) | une série de buts consécutifs d'une équipe ; repère : le but qui atteint le palier |
| *Réplique* | `bounce_back` **Réplique · Bounce Back** (< *15* s) | `bounce_back_2` **Réplique éclair · Quick Response** (< *10* s) | `bounce_back_3` **Réplique immédiate · Instant Response** (< *5* s) | un but (équipe et buteur) |
| *Entrée express* | `fast_start` **Entrée express · Fast Start** (< *15* s) | `fast_start_2` **Entrée fulgurante · Lightning Start** (< *10* s) | — | un but (buteur) |
| *Résistance* | `penalty_kill` **Résistance · Penalty Kill** (*2* exclusions) | `penalty_kill_2` **Grande résistance · Heroic Penalty Kill** (*3*) | — | une équipe dans un match |
| *Buteur* | `hat_trick` **Triplé** (*3* buts) | `quadruple` **Quadruplé** (*4*) | `quintuple` **Quintuplé · Five-goal Haul** (*5*) | un joueur dans un match |
| *Buteur consécutif* | `natural_hat_trick` **Triplé consécutif** (*3*) | `natural_quadruple` **Quadruplé consécutif** (*4*) | — | une suite de buts d'un même joueur |

- *Remontée* (*3* buts) et *Large victoire* (*5* buts) n'ont **pas** de palier.
- Un palier **non attribuable** (retiré, ou retenu dans une compétition « Esprit sportif », § 13.4) laisse la place
  au plus haut palier attribuable : une série de 9 buts en N15 donne *Série*.
- Les pictogrammes des paliers 2 et 3 reprennent celui du palier 1 (`icon`), *Quintuplé* celui de *Quadruplé*.

### 13.3 Jeu collectif

| Code | Nom FR · EN | Portée | Explication | Famille | Données |
|---|---|---|---|---|---|
| `team_play` | **Jeu collectif · Team Play** | É | Au moins *5* joueurs différents marquent dans le match (hors entraîneur, buts sans joueur exclus). | Esprit sportif | S |

Attribuée **partout**, compétitions « Esprit sportif » comprises (★★, 10 à 12 % des équipes-matchs).

### 13.4 Compétitions « Esprit sportif »

- **Liste par saison** de codes de compétition (`sportSpiritCompetitions`, § 5.4), réglée par le profil 1 dans
  l'onglet **Saisons**, à côté des seuils, copiée avec eux (une saison passée garde sa liste). 2027 et valeur du
  fichier : N15, N15A, N18, N18A, N21, CF15, UNSS, N2D (N15A et N18A, championnats U15 et U18, ajoutés le
  15/12/2026 : N15 et N18 ne sont que leurs finales). Codes de 1 à 12 caractères (lettres, chiffres, `_`, `-`), sans doublon.
- **Médailles retenues** dans ces compétitions (valeur initiale : paramètre `match_medals.sport_spirit_withheld` ;
  réglables par saison et par médaille depuis le 14/12/2026, § 13.9) : `big_win`, `scoring_run_2`, `scoring_run_3`, `quadruple`, `quintuple`,
  `natural_quadruple`. *Cage inviolée* reste attribuée (Q16). Une médaille retenue n'est **jamais** calculée pour un
  match d'une compétition de la liste, pour aucune des deux équipes.
- **Badge « Esprit sportif »** sur ces compétitions dans toutes les rubriques médailles : feuille de match et page
  équipe d'app2, statistiques de médailles d'app2 et d'app3, page `/medals` d'app3 (liste des compétitions
  concernées), catalogue de l'admin (sur les médailles retenues) et statistiques de l'admin. Au survol (au toucher sur
  mobile), son explication, **générée** depuis les noms des médailles retenues : « Compétition Esprit sportif : pas de
  médaille Large victoire, Grande série, Série record, Quadruplé, Quintuplé ni Quadruplé consécutif. On y récompense
  le jeu, pas l'écart. » (même chose en anglais).
- API : `GET /medals/catalog` et `GET /admin/medals/catalog` renvoient `sport_spirit: { competitions, withheld,
  explanation_fr, explanation_en }` pour la saison ; chaque élément du catalogue porte `sport_spirit_withheld`
  (booléen). La feuille de match (`medals.sport_spirit`), les médailles d'équipe d'app2 et les statistiques
  (`summary.sport_spirit`) disent si leur périmètre est « Esprit sportif » : vrai quand **toutes** ses compétitions
  sont dans la liste.

### 13.5 Médailles de groupe (piste C)

Distinctions d'**équipe** sur un **groupe** (toutes les compétitions d'un `Code_ref` d'une saison, toutes phases
comprises), stockées à part (`kp_group_medal`), type de catalogue **`group`**, données **S**.

| Code | Nom FR · EN | Explication | Mesure 2024–2026 (jeunes / autres) |
|---|---|---|---|
| `group_fair_play` | **Fair-play du groupe · Group Fair Play** | Aucun carton sur tous ses matchs du groupe (au moins *4* matchs). | 35 % / 11 % |
| `group_wall` | **Muraille · The Wall** | Au moins *3* cages inviolées sur ses matchs du groupe (au moins *4* matchs). | 14 % / 9 % |
| `group_unbeaten` | **Invaincu · Unbeaten** | Aucune défaite sur ses matchs du groupe (au moins *4* matchs). | 8 % / 5 % |

- Une équipe = un numéro d'équipe (`kp_competition_equipe.Numero`) ; ses matchs = les matchs **éligibles calculés**
  du groupe (§ 5.1).
- **Groupe terminé seulement** : un groupe n'est calculé que si tous les matchs de ses journées publiées sont validés.
- **Calcul** : bouton *Calculer les médailles de groupe* de l'onglet **Saisons** (profil 1, après confirmation),
  `POST /admin/medals/seasons/{season}/groups` (synchrone, journalisé), ou commande
  `app:match-medals:groups --season=AAAA` (cible `make api2_match_medals_groups season=AAAA`), en fin de saison ou
  après la fin d'un groupe. Le calcul **remplace** les médailles de groupe de la saison (groupes terminés) ; il n'est
  ni lancé par `sync`, ni par le calcul complet. *Supprimer les calculs* d'une saison les efface aussi.
- **Affichage** : avec les médailles d'équipe, compteur 1, sans lien vers des matchs : fiche équipe d'app3 (saison) et
  page équipe d'app2 (périmètre du groupe ou de l'événement : celles des groupes des compétitions du périmètre).
- Pas d'étoiles pour les médailles de groupe en 2027 (une par groupe : pas comparable à une médaille de match).

### 13.6 Étoiles de rareté (piste A)

- **Échelle** (p = part des attributions possibles qui la reçoivent) : ★ p ≥ 25 %, ★★ 8 à 25 %, ★★★ 2,5 à 8 %,
  ★★★★ 0,8 à 2,5 %, ★★★★★ < 0,8 %.
- **Mesure** : sur les matchs éligibles des **trois saisons précédentes**, compétitions de niveau national
  (`kp_competition.Code_niveau = 'NAT'`), **recalculés en mémoire avec les seuils et la liste « Esprit sportif » de la
  saison mesurée** (rien n'est écrit pour ces saisons). Médaille d'équipe ou de joueur : équipes-matchs qui la
  reçoivent (au moins une fois) / équipes-matchs possibles (matchs à timeline fiable pour une médaille T ; sans les
  matchs des compétitions où elle est retenue). Étiquette : matchs étiquetés / matchs. Médaille d'arbitre : arbitres
  désignés qui la reçoivent / couples match-arbitre désigné. Sans aucun match possible : pas d'étoiles. *Festival*
  (décidé à la lecture), statistiques et médailles de groupe : pas d'étoiles.
- **Quand** : au **calcul complet** d'une saison (§ 6.3), stockées dans `kp_medal_season.stars` (`{ code: { stars,
  rate } }`) avec la période mesurée (`stars_source`, ex. « 2024–2026 »). Ni `sync` ni la validation d'un match ne les
  changent : une médaille ne perd pas une étoile en mars. Pour 2027, le calcul de la saison mesure 2024–2026.
- **Affichage** : au-dessus du blason depuis le 15/12/2026, § 13.10 (« ★★★ », `aria-label` « 3 étoiles sur 5, obtenue par 4 % des équipes »), dans la
  page `/medals`, sur la feuille de match et la page équipe d'app2, la fiche équipe d'app3 et le catalogue de l'admin.
  Les listes de médailles d'une équipe, d'un joueur ou d'un match se trient **de la plus rare à la plus commune**
  (étoiles, puis nombre, puis ordre du catalogue). `GET /medals/catalog` et `GET /admin/medals/catalog` renvoient
  `stars` et `rate` par élément (null sans mesure).
- **Catalogue de l'admin** : colonne **Étoiles** ; tri **croissant ou décroissant** (clic sur l'en-tête) sur *Type*,
  *Données*, *Attributions {saison}*, *Statut* et *Étoiles* ; tri par défaut : *Attributions*, décroissant (Q2).

### 13.7 Collection (piste D)

| Kind | Nom FR · EN | Explication (calcul) |
|---|---|---|
| `medals_collection` | **Collection · Collection** | Par équipe : nombre de médailles **différentes** obtenues (médailles de match de l'équipe et de ses joueurs, publiées sur la surface) sur le nombre de médailles qui existent dans ses compétitions (« 9 / 19 » : sans celles retenues quand toutes ses compétitions du périmètre sont « Esprit sportif »). |

Colonnes `collected` et `available` ; chaque ligne porte aussi `medals` (`{ code: nombre de fois }`, ordre du
catalogue), comme les autres statistiques de médailles, pour afficher les blasons de la collection.

Calculée à la lecture, comme les autres statistiques ; **publiée en fin de saison** depuis l'admin (une collection en
cours de saison n'a pas de sens). Équipes seulement (corrélation 0,87 à 0,89 entre collection et buts pour les
joueurs : rien de plus que le classement des buteurs).

### 13.8 Publication 2027

Les vagues sont des **réglages de publication** de l'admin (§ 9.3), sans code : vague 1 (★★★ et ★★★★) à la
révélation, vague 1 bis (★★★★★ « à débloquer », visibles dans `/medals` même sans titulaire), vague 2 (★★, paliers,
*Jeu collectif*) à la J2, arbitres en mai-juin, médailles de groupe et collection en fin de groupe et de saison
([plan de communication § 3.4](../../developer/in-progress/PLAN_COMMUNICATION_SAISON_2027.md)). Les ★ (*Premier
but*, *But de la victoire*, *Triplé* seul, *Fair-play* de match) et *But de la délivrance* restent calculées mais ne
sont pas publiées en 2027.

### 13.9 Réglages par saison : étoiles, « Esprit sportif », groupes (amendement du 14/12/2026)

Trois réglages se font **par saison**, par le **profil 1** (le profil 2 les lit), journalisés (`kp_journal`, action
« Seuils médailles ») ; le formulaire des seuils par défaut (onglet Saisons) ne change pas.

- **Étoiles** (onglet **Catalogue**, saison du contexte de travail) : la valeur **mesurée** au calcul complet (§ 13.6)
  est proposée avec sa part (`rate`, « obtenue par 4 % ») ; le profil 1 la **remplace** par 1 à 5 étoiles, ou revient à
  la mesure. Le remplacement vaut **tout de suite** (affichage seulement, aucun recalcul) et survit au recalcul de la
  saison. Pas de remplacement pour une statistique. Les réponses donnent `stars` (en vigueur : remplacement, sinon
  mesure), `rate` et, dans l'admin, `stars_measured` et `stars_manual`.
- **Retenue en « Esprit sportif »** (onglet **Catalogue**) : une case par **médaille** (type `medal`) ; la valeur
  initiale est la liste du fichier (`match_medals.sport_spirit_withheld`, § 13.4), que la saison remplace médaille par
  médaille. Comme les seuils, le réglage joue **au calcul** : le calcul complet copie la liste de la saison dans
  `kp_medal_season.sport_spirit_withheld` et `sync` comme la validation d'un match utilisent cette copie. Tant que la
  copie diffère du réglage, la carte de la saison l'indique (« Esprit sportif modifié : recalculer la saison »). Le
  badge, `sport_spirit.withheld`, `sport_spirit_withheld` et la collection suivent la copie d'une saison calculée (ce
  que disent les attributions), le réglage d'une saison qui ne l'est pas ; une saison calculée avant ce réglage suit
  la liste du fichier. Les étoiles d'une saison se mesurent avec sa liste.
- **Groupes concernés par les médailles de groupe** (onglet **Saisons**, carte de la saison calculée) : la liste des
  groupes de la saison (code, libellé, niveau, terminé ou non), cases à cocher ; par défaut (aucune sélection
  enregistrée) **tous les groupes terminés**. *Calculer les médailles de groupe* ne traite que les groupes **cochés et
  terminés** (§ 13.5). La sélection est stockée dans `kp_medal_season.group_codes` (JSON, `null` = tous) ; *Supprimer
  les calculs* l'efface avec la saison.

API (profil 1 en écriture, profils 1 et 2 en lecture) :

| Méthode | Chemin | Rôle |
|---|---|---|
| `PATCH` | `/admin/medals/seasons/{season}/elements/{code}` | `{ stars: 1..5 \| null, sport_spirit_withheld: bool \| null }` (`null` = revenir à la mesure / au fichier) |
| `GET` | `/admin/medals/seasons/{season}/groups` | `{ selection: list \| null, groups: [{ code, label, level, finished, selected }] }` |
| `PUT` | `/admin/medals/seasons/{season}/groups/selection` | `{ groups: list \| null }` (`null` = tous les groupes terminés) |

Données : table `kp_medal_season_element` (`season`, `code`, `stars`, `sport_spirit_withheld`, une ligne par élément
réglé), colonnes `kp_medal_season.sport_spirit_withheld` et `group_codes` (migration Doctrine).

Critères :

- **MED-100** — Étant donné `hat_trick` mesurée ★ (25,3 %) en 2998, quand le profil 1 règle 3 étoiles, alors
  `GET /medals/catalog?season=2998` et le catalogue de l'admin renvoient `stars = 3`, `rate = 25.3`, l'admin
  `stars_measured = 1` et `stars_manual = true` ; `stars: null` revient à 1 ; 0, 6 ou une statistique : 400 ; le
  profil 2 : 403 ; le changement est journalisé.
- **MED-101** — Étant donné une saison sans réglage, alors `sport_spirit_withheld` de chaque médaille vaut sa présence
  dans la liste du fichier ; décocher `big_win` puis recalculer la saison attribue `big_win` à un match de compétition
  « Esprit sportif » ; avant le recalcul, la saison renvoie `sport_spirit_differs = true` et le catalogue public dit
  encore `big_win` retenue. Une étiquette ou une statistique : 400.
- **MED-102** — `GET /admin/medals/seasons/{season}/groups` liste les groupes de la saison, terminés ou non, cochés par
  défaut s'ils sont terminés ; une sélection enregistrée coche ses seuls groupes ; un code inconnu de la saison : 400 ;
  une saison non calculée : 404.
- **MED-103** — Étant donné un groupe terminé absent de la sélection, alors le calcul des médailles de groupe ne lui
  attribue rien et ne le compte pas (`groups`) ; coché, ou avec `groups: null` (tous), il reçoit ses médailles.
- **MED-104** — Dans le catalogue d'app4, le profil 1 choisit les étoiles d'une médaille (« Mesurée : ★★★ · 4 % » ou 1
  à 5) et coche « Esprit sportif » sur une médaille ; le profil 2 les voit sans pouvoir les changer. Dans la carte
  d'une saison, le profil 1 coche les groupes concernés avant de calculer les médailles de groupe.

### 13.10 Lisibilité publique : étoiles au-dessus du blason, statistiques explicites (amendement du 15/12/2026)

- **Étoiles au-dessus du blason**, comme les étoiles au-dessus de l'écusson d'un club, et **partout** où un blason
  apparaît dans app2 et app3 (pastilles, page `/medals`, fiche équipe, en-têtes et lignes des statistiques) : le
  blason les porte lui-même, à une taille proportionnelle à la sienne. Le nom accessible de la pastille les dit
  (« 3 étoiles sur 5 … »). Remplace « sous le blason » du § 13.6.
- **Statistiques d'app3** : toute statistique en tableau a une **ligne d'en-tête** : sujet de la ligne (Équipe,
  Match, Tranche de jeu, Arbitre) puis le nom de chaque colonne. Chaque ligne dit **son sujet** : l'équipe, le match
  (« n° 79 · Vertou I 3-4 Saint-Domineuc I », avec l'équipe concernée en tête quand il y en a une), la tranche de jeu
  (« 0–2′ ») ou l'arbitre. Les durées s'écrivent en minutes et secondes (« 1:53 »), les parts en %.
- **Collection** : par équipe, « 9 / 19 » (médailles différentes obtenues / existantes) et les blasons obtenus.
- **Délai du premier but** : délai moyen et médian du périmètre en tête, puis les matchs.

Critères :

- **MED-105** — Étant donné `hat_trick` à 3 étoiles, alors son blason porte « ★★★ » au-dessus de lui sur la page
  `/medals`, la fiche équipe et dans une pastille ; une médaille sans étoiles n'en porte pas.
- **MED-106** — La statistique *Minutes des buts* a pour en-têtes « Tranche de jeu » et « Buts », et sa première ligne
  « 0–2′ » ; *Délai du premier but* a pour en-têtes « Match » et « Délai », une ligne dit l'équipe et le match
  (« n° 79 · Vertou I 3-4 Saint-Domineuc I ») et sa durée « 0:04 », et la tête donne la moyenne et la médiane.
- **MED-107** — La *Collection* d'une équipe affiche « 1 / 19 » et ses blasons obtenus, sous un en-tête « Équipe »,
  « Collection ».

### 13.11 Catalogue de l'admin allégé, « Attribuée à » (amendement du 15/12/2026)

- Colonne **Attribuée à** : Équipe, Joueur, Arbitre (portées T, P, R d'une médaille ; une médaille TP est des deux),
  Match pour une étiquette, Équipe pour une médaille de groupe, rien pour une statistique ; le type s'affiche en
  mention discrète pour ce qui n'est pas une médaille. **Filtre** « Attribuée à » à côté du filtre Type ; **tri** sur
  la colonne (Équipe, Joueur, Arbitre, Match, puis les statistiques), qui remplace le tri par type.
- Allègement sans perte de fonction : les seuils actuels passent sous le nom (petit texte) ; les attributions tiennent
  sur une ligne (« 2 / match », le nombre de matchs de la mesure en info-bulle) ; la liste des étoiles affiche
  « ★★ » (« auto » pour la mesure) et la part mesurée en dessous ; l'en-tête *Retirée en Esprit sportif* devient
  « ES » (info-bulle) ; *Modifier* devient une icône ; blasons de 32 px, lignes resserrées.
- **MED-108** — Étant donné le filtre « Joueur », alors seuls les éléments de portée P sont listés (`bounce_back`, TP,
  compris) ; trier sur « Attribuée à » range les éléments d'équipe, puis de joueur, d'arbitre, les étiquettes, enfin
  les statistiques, et un second clic inverse l'ordre (les statistiques restent à la fin).

### 13.12 Saisies irréalistes : chrono comprimé, compétitions sans chrono, fiabilité par compétition (amendement du 15/12/2026)

Constat (saison 2026) : des feuilles sont remplies **après** le match, avec un chrono fictif qui ne sert qu'à garder
l'ordre des faits (ex. REG05, match 79295397 : tous les faits de chaque période dans les 80 premières secondes, à 4 à
12 s d'écart). Ces timelines passent les règles 4 à 8 du § 5.1 et faussent les médailles T : sur 139 matchs de ce
type, 50 des 202 *Réplique éclair*, 46 des 115 *Entrée fulgurante*, 27 des 78 *Entrée express*. La date
d'enregistrement de la feuille ne les distingue pas (une feuille saisie juste après un match peut avoir des temps
réels) ; l'écart entre les faits, si.

Deux règles s'ajoutent à la fiabilité de la timeline (§ 5.1) :

0. la compétition du match n'est pas déclarée **sans chrono réel** (`untimedCompetitions`, liste de codes réglée par le
   profil 1 comme `sportSpiritCompetitions`, copiée dans la saison à son calcul) → sinon `untimed_competition`. Elle
   passe **avant** les autres : c'est une décision de l'administrateur, elle prime sur le motif mesuré ;
9. aucune période n'est **comprimée** : une période d'au moins `compressedMinEvents` instants distincts (temps
   restants des buts et cartons hors `TB`, 4 par défaut ; plusieurs cartons à la même seconde, une échauffourée, font
   un seul instant) dont l'écart moyen, (plus grand temps restant − plus petit) / (nombre − 1), est inférieur à
   `compressedMaxGapSeconds` (20 s par défaut) → sinon `compressed`. Quatre moments de jeu en moins d'une minute, sur
   toute une période, n'existent pas en kayak-polo.

Comme les autres motifs, un match écarté garde ses médailles S et ses étiquettes S ; il compte dans les « Écartés » de
la carte de la saison, motif par motif. `rules_version` passe à 5 : les saisons calculées avant sont signalées à
recalculer.

**Fiabilité de la saisie par compétition** (onglet Saisons, carte de chaque saison calculée) : un
tableau replié, chargé à l'ouverture, liste les compétitions de la saison, **les moins fiables d'abord** : matchs
éligibles, part de timelines fiables, matchs écartés par motif, et si la compétition est déclarée sans chrono (dans la
copie de la saison, et dans la liste actuelle). Le profil 1 **déclare** une compétition sans chrono réel (ou la retire)
d'un clic : la liste actuelle change, la carte rappelle de recalculer la saison.

- **MED-109** — Étant donné 4 faits de `M1` entre 09:54 et 09:00 (écart moyen 18 s), alors `timeline_issue =
  compressed`, sans `fast_start` ni `bounce_back`, et les médailles S restent ; 4 faits entre 09:54 et 08:30 (28 s)
  ou 3 faits en 10 s, ou 5 cartons à la même seconde suivis d'un but 30 s plus tard, ne l’écartent pas ; avec `compressedMaxGapSeconds: 30`, les 4 faits à 28 s l’écartent.
- **MED-110** — Étant donné `untimedCompetitions: [REG05]`, alors un match de REG05 à la timeline réaliste a
  `timeline_issue = untimed_competition` (même s'il a aussi un autre défaut) ; un match de REG03 n'est pas touché.
- **MED-111** — `GET /admin/medals/seasons/{season}/reliability` renvoie `competitions` : `code`, `label`, `games`
  (éligibles), `reliable`, `unreliable_percent`, `issues` (motif → nombre), `listed` (liste actuelle), `applied`
  (copie de la saison), triées par `unreliable_percent` décroissant puis `games` ; saison non calculée → 404 ; profil
  1 seul (§ 13.13).
- **MED-112** — Dans la carte d'une saison (app4), « Fiabilité de la saisie » liste ces compétitions ; le profil 1
  clique *Déclarer sans chrono* sur REG05, alors `untimedCompetitions` contient REG05 et la carte signale que les
  seuils ont changé depuis le calcul ; *Retirer* l'enlève.

Mesure après recalcul de 2026 en dev (15/12/2026) : 17 matchs de REG05 écartés pour `compressed` (les 122 autres
matchs au chrono comprimé l'étaient déjà par les règles 4 à 8) ; fiables 1 467 sur 1 799 au lieu de 1 484.

### 13.13 Administration des médailles réservée au profil 1 (amendement du 15/12/2026)

La page **Médailles** d'app4 (entrée de menu comprise) et tous les endpoints `/admin/medals/*` sont réservés au
**profil 1** ; le profil 2, qui la lisait jusque-là (§ 9.3), reçoit 403. La page n'a donc plus de mode lecture seule :
les mentions « le profil 2 lit / voit sans pouvoir changer » des § 9.3, § 10 et § 13.9 sont caduques. Les statistiques
publiées restent visibles de tous sur app2 et app3. Critère : MED-40.

### 13.14 Classement des médailles des joueurs (amendement du 15/12/2026)

*(Remplacé par le classement aux points du § 13.21.)* *Médailles des joueurs* (`medals_players`, app2, app3 et admin) est triée par **nombre de médailles** décroissant,
puis, à égalité, par **nombre de médailles différentes** décroissant (`distinct` dans chaque ligne), puis par nom.
Deux joueurs ne partagent un rang que s'ils sont à égalité sur les deux nombres.

- **MED-113** — Étant donné Cid (7 médailles, 1 différente), Bob (5, 4), Ana et Dan (5, 2), alors l'ordre est Cid,
  Bob, Ana, Dan, aux rangs 1, 2, 3, 3.

### 13.15 Minutes des buts en graphique, publication groupée (amendement du 15/12/2026)

**Minutes des buts** (`goal_timing`) : les tranches sont découpées **dans chaque mi-temps** (aucune tranche à cheval
sur la pause) et chaque ligne porte sa période : `M1`, `M2`, `P` pour la prolongation (dernière ligne, comme avant). Sur
app3, un **graphique à barres** précède le tableau : une barre par tranche, hauteur proportionnelle aux buts, le nombre
au-dessus et la tranche dessous, les barres groupées par période (« 1re mi-temps », « 2e mi-temps »,
« Prolongation ») et séparées par un espace et un trait. Le tableau reste (lecteurs d'écran, valeurs exactes).

**Publication groupée** (catalogue de l'admin) : l'en-tête des colonnes *app2* et *app3* porte une case « tout
cocher » (cochée si tous les éléments affichés sont publiés, indéterminée si une partie l'est). Un clic demande
confirmation (« Publier sur app2 les 12 éléments affichés ? » / « Retirer d'app2… ») puis publie ou retire **les
éléments affichés** (filtres et recherche compris), hors éléments retirés. api2 :
`PATCH /admin/medals/catalog` `{ codes: [...], published_app2|published_app3: bool }`, une seule ligne de journal.

- **MED-114** — Avec des tranches de 4 minutes, `goal_timing` renvoie `M1` 0–4′, 4–8′, 8–10′, puis `M2` 10–14′,
  14–18′, 18–20′, puis `P` 20′ + ; un but à 9:30 de jeu compte dans 8–10′ de `M1`.
- **MED-115** — Sur app3, *Minutes des buts* affiche le graphique (`data-testid="goal-timing-chart"`) avec un groupe
  par période présente et une barre par tranche, la plus haute à 100 %, puis le tableau.
- **MED-116** — `PATCH /admin/medals/catalog` avec deux codes et `published_app3: true` les publie sur app3, ignore un
  élément retiré, renvoie `changed`, et écrit une ligne de journal ; un code inconnu, une liste vide ou un champ autre
  que `published_app2` / `published_app3` → 400 ; profil 1 seulement. Dans le catalogue, la case d'en-tête demande
  confirmation avant d'envoyer les codes des éléments affichés.

### 13.16 Lisibilité des statistiques, deuxième passe (amendement du 15/12/2026)

- **Premier but gagnant** (`opener_wins`) : équipes triées par **pourcentage** décroissant, puis par premiers buts.
- **Minutes des buts** (`goal_timing`) : les prolongations n'apparaissent que si le périmètre compte une compétition
  **à élimination** (`Code_typeclt = 'CP'`) ; elles sont **détaillées** comme les mi-temps : chaque prolongation jouée
  (`P1`, `P2`…, au moins `P1`) est découpée en tranches de `goalTimingSliceSeconds`, bornées à `extraPeriodSeconds`.
  Le graphique d'app3 les nomme « Prolongation 1 », « Prolongation 2 »….
- **Discipline** : les **bons élèves d'abord** : cartons par match croissants, puis cartons croissants.
- **Matchs à revoir** (`highlights`) : chaque match ouvre sa **feuille de match sur app2** (nouvel onglet) et affiche
  ses étiquettes (*Suspense*, *Chassé-croisé*, *Festival*).
- **Matchs fluides** (`referee_smooth_rate`) : arbitres triés par **pourcentage** décroissant, puis par matchs ; ceux qui
  n'ont pas assez de matchs pour un pourcentage viennent ensuite.
- **Moment des cartons** (`referee_card_timing`) : un graphique à barres du périmètre (comme *Minutes des buts*), puis,
  pour chaque arbitre, un **mini graphique** des tranches au lieu de la liste brute des nombres.
- **Binômes** (`referee_pairs`) : chaque ligne nomme les **deux arbitres** (« NOM Prénom & NOM Prénom »), sous l'en-tête
  « Binôme ».

- **MED-117** — `opener_wins` met une équipe à 2 premiers buts sur 2 gagnés (100 %) avant une équipe à 3 sur 4 (75 %) ;
  `discipline` met l'équipe à 0,5 carton par match avant celle à 2 ; `referee_smooth_rate` trie par `percent` puis
  `games`, les arbitres sans `percent` en dernier.
- **MED-118** — Sur une compétition CP avec des tranches de 4 minutes, `goal_timing` se termine par `P1` 20–24′ et
  24–25′ (le but en or de 9462 y compte) ; sur une compétition sans CP, aucune ligne de prolongation.
- **MED-119** — Sur app3, *Matchs à revoir* lie chaque match à `{app2}/game/{id}` et montre ses étiquettes ;
  *Binômes* affiche les deux noms ; *Moment des cartons* affiche `goal-timing-chart` et une ligne de mini barres par
  arbitre.

### 13.17 Motifs des cartons : répartition et taux de motifs précisés (amendement du 15/12/2026)

*Motifs des cartons* (`referee_card_reasons`) :

- `recorded` est la part des cartons dont le motif est **précisé** : un motif vide ou `unknown` (« Autre / Non
  précisé », valeur par défaut de la console) n'en est pas un. Colonne « Motif précisé ».
- Le résumé (`summary.reasons`) donne la **répartition des cartons du périmètre par motif**, les motifs précisés du
  plus fréquent au moins fréquent, puis `none` et `unknown` : `{ code, cards, percent }` (part de tous les cartons), les cartons sans motif sous le code `none`, puis
  `summary.recorded` et `summary.cards`. Chaque ligne d'arbitre garde `reasons` (motif → nombre).
- app3 affiche cette répartition au-dessus du tableau : une barre horizontale par motif, son nom (libellés de la
  console : *Pagaie*, *Éperonnage*…), le nombre et la part ; puis « Motif précisé pour N % des cartons ».

- **MED-120** — Étant donné 4 cartons (2 *Pagaie*, 1 `unknown`, 1 sans motif) dans le périmètre, alors
  `summary.recorded` vaut 50 et le résumé liste `r_pad` (2, 50 %), puis `none` et `unknown` (1, 25 % chacun).
- **MED-121** — Sur app3, l'en-tête de la colonne est « Motif précisé » et la répartition
  (`data-testid="card-reasons"`) nomme « Pagaie » avec 2 et 50 %.

### 13.18 Statistiques groupées par rubrique, cartons par match sans palmarès (amendement du 15/12/2026)

- L'onglet *Stats* d'app3 range ses liens en **rubriques**, dans cet ordre, chacune titrée et sans rubrique vide :
  **Joueurs** (`scorers`, `medals_players`), **Équipes** (`medals_teams`, `medals_collection`, `opener_wins`,
  `powerplay_rate`, `penalty_kill_rate`, `comebacks`, `discipline`), **Matchs** (`goal_timing`, `first_goal_time`,
  `overtimes`, `highlights`), **Arbitres** (`medals_referees` et tout `referee_*`). Une statistique publiée plus tard et
  absente de cette liste va dans **Autres**. L'ordre des liens dans une rubrique est celui d'api2.
- **Cartons par match** (`referee_cards`) reste trié par matchs arbitrés : ce n'est pas un palmarès des arbitres
  « sévères » ou « laxistes ». La moyenne du périmètre s'affiche en tête (« 2,4 cartons par match en moyenne ») avec
  une phrase de contexte : le nombre de cartons dépend d'abord des équipes et des matchs arbitrés, ce n'est pas une
  note de l'arbitre.

- La colonne `per_game` (*Discipline*, *Cartons par match*, *Binômes*) est titrée **« Cartons par match »** : c'est
  ce qu'elle compte. *Binômes* l'affiche à partir de `refereeMinGames` matchs arbitrés **ensemble**
  (`summary.min_games`) ; en dessous « — », expliqué sous le tableau.

- **MED-122** — Étant donné les statistiques `scorers`, `discipline`, `goal_timing`, `referee_cards` et `future_kind`,
  alors l'onglet affiche les rubriques Joueurs, Équipes, Matchs, Arbitres, Autres, une statistique chacune.
- **MED-123** — *Cartons par match* affiche « 2,4 cartons par match en moyenne » et la phrase de contexte
  (`data-testid="medal-summary"`), et garde l'ordre des lignes d'api2.

### 13.19 Noms des seuils dans l'admin (amendement du 15/12/2026)

Dans app4 (seuils par défaut, seuils de chaque saison, seuils sous le nom d'une médaille), chaque seuil porte un nom
dans la langue de l'interface (`medals.threshold_names`, ex. « Réplique : délai (s) » / « Bounce Back: delay (s) ») ;
son code (`bounceBackSeconds`) reste en info-bulle et dans la recherche. Un seuil sans traduction garde son code
lisible (« Bounce back seconds »).

- **MED-124** — Chacun des seuils de `match_medals.yaml` a un nom français et un nom anglais ; en français, le champ
  `bounceBackSeconds` du formulaire s'intitule « Réplique : délai (s) ».

### 13.20 Compétitions exclues de toute médaille (amendement du 15/12/2026)

Un seuil de plus, `excludedCompetitions` (liste de codes, réglée par le profil 1 dans les seuils par défaut comme
`sportSpiritCompetitions`, copiée dans la saison à son calcul) : les matchs de ces compétitions ne sont **pas
éligibles** (§ 5.1) ; ils n'attribuent aucune médaille (S ou T), aucune étiquette, et ne comptent dans aucune
statistique ni dans la mesure de rareté. Usage : compétitions de démonstration, amicales ou de test. Le changement
s'applique au prochain calcul de la saison, comme tout seuil.

- **MED-125** — Étant donné `excludedCompetitions: [AMI]`, alors un match validé de AMI gagné 3-0 avec un triplé
  n'est pas éligible et n'a aucune médaille ; un match de N1H n'est pas touché. Dans app4, le champ s'intitule
  « Compétitions exclues de toute médaille » et se saisit comme les autres listes de compétitions.

### 13.21 Médailles des équipes et des joueurs : points, lisibilité (amendement du 15/12/2026)

Avec toutes les médailles publiées, les deux vues étaient surchargées : 26 colonnes chez les équipes, trois lignes par
joueur, et les médailles les plus courantes (★) occupaient le plus de place pour le moins d'information.

**Points (api2).** Chaque ligne de *Médailles des équipes* (`medals_teams`) et de *Médailles des joueurs*
(`medals_players`) porte `points` (somme des étoiles de ses médailles, celles de la saison du périmètre, § 13.6 ; une
médaille sans étoiles vaut 1 point), `total` (nombre de médailles) et `distinct` (médailles différentes). Le
classement se fait par **points**, puis nombre de médailles, puis médailles différentes, puis nom ; il remplace celui
du § 13.14. Colonnes : `points`, `total`, `distinct`, dans cet ordre.

**Affichage (app3).**
- Les médailles **★** (les plus courantes, `stars = 1`) sont **masquées par défaut** dans les deux vues ; la case
  « Afficher aussi les médailles courantes (★) » les montre. Les points et les totaux comptent toujours toutes les
  médailles publiées.
- Seules les médailles obtenues par au moins une ligne affichée ont une colonne (équipes) ; les médailles sont
  ordonnées **de la plus rare à la plus courante** (étoiles décroissantes, sans étoiles en dernier, puis ordre du
  catalogue).
- **Équipes** : en-têtes réduits au **blason** avec ses étoiles (nom en info-bulle et en nom accessible), colonnes
  **regroupées par famille** (ordre du catalogue) avec un filet coloré entre deux familles, les plus rares d'abord dans
  chaque famille ; une légende repliable « Voir les noms des médailles » sous le tableau ; à droite *Points*,
  *Médailles*, *Différentes*, les points en premier et en gras.
- **Joueurs** (et arbitres) : une ligne par personne, nom et équipe à gauche, **blasons seuls** à droite puis les
  points ; un clic sur la personne (bouton, `aria-expanded`, pointeur « main » et petite flèche vers le bas qui se
  retourne une fois dépliée) déplie le **nom de chacune de ses médailles**. Une personne
  dont toutes les médailles sont masquées affiche « + N ★ ».
- Le regroupement des paliers en une colonne (Série, Réplique, Buteur, Résistance) n'est pas retenu en 2027.

- **MED-126** — Étant donné une équipe A avec 1 médaille ★★★★★ et une équipe B avec 3 médailles ★, alors A
  (5 points) est classée avant B (3 points), chaque ligne portant `points`, `total` et `distinct`. Une médaille sans
  étoiles compte 1 point.
- **MED-127** — Étant donné une médaille ★ et une ★★★ publiées, alors le tableau des équipes n'a pas de colonne pour la
  ★ ; une fois la case cochée, il en a une. Les en-têtes sont des blasons sans nom écrit, et la légende donne leurs noms.
- **MED-128** — Étant donné les colonnes Premier but (Élan) et Cage inviolée (Défense), alors un filet sépare les deux
  familles. Les en-têtes Points, Médailles, Différentes suivent, dans cet ordre.
- **MED-129** — Étant donné un joueur avec un Triplé, alors sa ligne montre le blason sans le nom ; un clic sur le
  joueur affiche « Triplé · Hat-trick ». Un joueur dont toutes les médailles sont ★ affiche « + N ★ » tant que la case
  n'est pas cochée.

### 13.22 Saisons proposées sur la fiche équipe (correctif du 15/12/2026)

La fiche équipe d'app3 ne propose que les saisons de l'équipe **calculées par api2** (`seasons` du catalogue), la
plus récente d'abord. Une saison calculée sans médaille pour l'équipe garde la section et le choix des autres
saisons, avec « Aucune médaille de match en AAAA. ». Quand une seule saison est proposée, son année est
affichée sans choix (pastille à côté du titre) ; la section reste masquée si cette saison n'a pas de médaille.

- **MED-130** — Étant donné une équipe des saisons 2998, 2997 et 2996, et 2998 seule calculée, alors aucun choix de
  saison n'est proposé, mais l'année 2998 est affichée. Si 2997 est aussi calculée sans médaille pour l'équipe, alors sur 2997 les choix 2998 et 2997
  restent, avec le message « Aucune médaille de match ».
