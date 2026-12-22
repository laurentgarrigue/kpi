# Classement national des clubs

**Statut** : ✅ Validée (16/11/2026) — 🛠 Implémentée, à déployer (§ 14) — 2027 : barème pré-rempli d'après le projet
d'annexe (14/12/2026, § 1.2, § 4.5) — **Surfaces** : app4 (calcul, revue, publication), PDF
(api2 + Gotenberg) ; page publique app3 plus tard (§ 11) — **Données** : api2, données KPI + saisies manuelles
**Remplace** : le classeur `ClassementNationalClubs<AAAA>.xlsx` (onglet de calcul, onglets d'extraction
`7_1_1`, `7_1_2`, `7_1_3`, `7_1_4_EdF`, `Délégués_-_Chefs_arbitres`, `Arbitres`) et les requêtes
[`SQL/classement_clubs.sql`](../../SQL/classement_clubs.sql), [`SQL/activite_arbitres.sql`](../../SQL/activite_arbitres.sql)

**Références**

- Règlement sportif kayak-polo, article **RP KAP 66 — Classement national des clubs** (2026), **RP KAP 57** (2027).
- Annexes au règlement sportif, **article 7** : barème de la saison (annexes 2026, p. 16-17, reproduit au § 4 ;
  annexes 2027, « Annexe 7 — Classement national des clubs », en cours de validation, § 4.5 et § 10.4).
- Règles d'interprétation **non officielles** du rédacteur du classement :
  « Rétributions et classement national des clubs », kayak-polo.info, page 2849 (mise à jour du 19/01/2023).
  Elles ne s'appliquent qu'**à défaut de règle explicite** dans les annexes de la saison.
- Archives des calculs 2017 → 2025 (onglets `Classement_<AAAA>` du classeur).

## 1. Objectif

Chaque fin de saison, la CNA kayak-polo publie le classement national des clubs : chaque club reçoit des points
pour sa participation aux compétitions nationales (7.1), l'organisation d'événements (7.2), l'implication de ses
licenciés dans la vie fédérale (7.3) et ses résultats (7.4). Le total donne le classement ; les 40 premiers sont
publiés (PDF), après validation en bureau CNA.

Aujourd'hui, le calcul se fait à la main dans un classeur : une dizaine de requêtes SQL copiées dans des onglets,
des comptages reportés colonne par colonne, des listes saisies (Équipe de France, membres CNA, délégués), puis un
tri et une copie vers l'onglet public. C'est long, peu traçable (un nombre dans une case, sans justificatif) et
fragile (requêtes à adapter chaque année aux codes de compétition, oublis, doublons).

KPI doit permettre de :

1. **décrire le barème de chaque saison** tel que l'annexe le définit, sans développement quand il change ;
2. **calculer** automatiquement toutes les rubriques calculables à partir des données KPI ;
3. **compléter** à la main ce que KPI ne connaît pas (Équipe de France, membres de la CNA, formations…) ;
4. **justifier chaque point** (quel club, quelle rubrique, à cause de quelle équipe / quel licencié / quel
   événement) pour la relecture en bureau CNA ;
5. **figer et publier** le classement (PDF, puis page publique), et **archiver** chaque saison avec son barème.

### 1.1 Décisions de cadrage

| Sujet | Décision |
|---|---|
| Barème | **Un barème par saison**, saisi depuis l'annexe de la saison, copiable depuis la saison précédente puis ajusté (§ 3). Les points et libellés ne sont **jamais** codés en dur. |
| Moteur | Un petit nombre de **types de calcul paramétrables** (§ 3.3). Une nouvelle rubrique de l'annexe se configure ; seul un **nouveau type** demande du code. |
| Interprétation | Quand l'annexe est muette, la règle appliquée est **un paramètre visible de la rubrique** (ex. : cumul 7.1.1 + 7.1.2, bénéficiaire des points 7.4). Chaque choix est affiché dans le détail et dans le PDF de travail. |
| Club d'un licencié | Club du licencié **à la date de référence** du calcul (§ 5.1), figé dans l'instantané. |
| Traçabilité | Chaque point est une **ligne de détail** (club, rubrique, motif, objet source). Le total d'un club est la somme de ses lignes. |
| Corrections | Ajout ou retrait manuel d'une ligne, **avec motif obligatoire**, conservé et visible (jamais une modification silencieuse d'un total). |
| Cycle de vie | `Brouillon` → `Calculé` → `Validé` (bureau CNA) → `Publié`. Une saison publiée est **figée** : un recalcul ultérieur ne la modifie pas. |
| Publication | **Top 40** (paramètre) en PDF Gotenberg, comme aujourd'hui ; tableau complet et détail dans un PDF/export de travail. |
| Application du règlement (16/11/2026) | **Le texte de l'annexe prime** sur la pratique du classeur et sur les règles non officielles. |
| Bénéficiaire 7.4 (16/11/2026) | **Chaque club d'origine des joueurs** de l'équipe, **sélections CR/CD comprises** (lecture littérale de l'annexe 2026) — I-7. |
| Licencié dans une équipe (16/11/2026) | **Joueur ayant disputé au moins un match** validé de l'équipe dans la catégorie ; **entraîneurs exclus** — I-4. |
| Unité 7.3 (16/11/2026) | **Une fois par licencié et par rubrique**, quel que soit le nombre de compétitions ou de journées — I-16. |
| Arbitres, OTM, JO (16/11/2026, corrigé) | Comptent s'ils sont **licenciés pour la saison** et selon leur **qualification et niveau** à la date de référence ; **aucune condition d'arbitrage effectif** (7.3.5 → 7.3.7). Seul 7.3.3 exige, par son libellé, d'avoir officié en compétition nationale — I-18. |
| Compétitions nationales (16/11/2026) | Codes **`N…`** et **`CF…`** (et non `Code_niveau = 'NAT'`, qui inclut UNSS, OPEND… hors animation nationale) — I-15. |
| Points d'interprétation (16/11/2026) | Les propositions du § 10.1 sont **retenues**. |
| Égalité (16/11/2026) | **Même rang** pour les clubs à égalité de points — I-21. |
| Première saison (16/11/2026) | **2026**, calculée dans KPI **en parallèle du classeur** pour comparaison (CNC-32). |
| Historique (16/11/2026) | Saisons 2017 → 2025 **non importées** : elles restent dans le classeur. |
| Accès (16/11/2026) | **Profil 1 uniquement** : barème, calcul, saisies, validation, publication. |

### 1.2 Décisions 2027 (14/12/2026)

Projet d'annexe 7 2027, complété par les réponses du rédacteur. Elles s'appliquent à la saison 2027 ; le barème
2026 et ses décisions (§ 1.1) restent inchangés pour la saison 2026.

| Sujet | Décision 2027 | Écart avec 2026 |
|---|---|---|
| 7.1.2 | **Joueurs** (au moins un match validé, entraîneurs exclus) d'une **équipe départementale ou régionale** (sélection CD / CR) ; une fois par sélection et par club. Pas d'entente interrégionale. Les équipes U21 sont toujours des sélections CR. | 2026 : toute équipe, club de l'équipe compris (I-1, I-3) |
| 7.1.1, 7.1.3 | Une fois par équipe et par **division** (groupe KPI), toutes phases confondues (poules, demi, finale). Forfait général : retrait manuel (ajustement) sur décision CNA. Pas de bi-club ni d'entente dans les divisions de 7.1.3. | Catégories N2D et U13 ajoutées ; N4 et NEM retirées |
| Divisions | **N2 devient mixte** (code KPI `N2`), distincte de **N2D** ; la **Coupe de France Hommes devient mixte** (« CFM ») ; **U13** est un nouveau championnat (code KPI `N13` ou `CF13`, à confirmer) ; « CFU15 » = code KPI `CF15`. | — |
| 7.1.4 | Une fois par club ; sélections en compétition officielle de la saison. | Inchangé |
| 7.2 | Organisation par un CD / CR : non attribuée à un club, aucun point. | Inchangé (I-14) |
| 7.3.5, 7.3.6 | **Officiant en compétition nationale** : arbitre principal ou secondaire d'au moins un match validé d'une compétition `N…` / `CF…`. Sans match : **aucun point** (pas de report en 7.3.7). | 2026 : aucune condition d'activité (I-18) |
| 7.3.7 | Arbitre stagiaire ou régional, OTM, JO : **aucune condition d'activité** (suivi d'activité trop imprécis). | Inchangé |
| 7.3.3 | Un arbitre international ne compte pas aussi comme national A. | Inchangé (I-17) |
| 7.4 | **Club de l'équipe**, ou chacun des deux clubs d'une équipe bi-club, qui reçoit **la totalité** des points ; pas d'entente à 3 clubs. Une sélection CD / CR ne rapporte rien. Saison régulière et play-off ont chacun leurs points ; pas d'ex æquo sur ces classements. | 2026 : clubs des joueurs, sélections comprises (I-7) |
| Club d'un licencié | Club de la licence **de la saison de calcul**. | Précisé (I-19) |

## 2. Vocabulaire

| Terme | Définition |
|---|---|
| **Barème** | Ensemble des rubriques et points d'une saison, tel que défini par l'article 7 des annexes de cette saison. |
| **Rubrique** | Une ligne d'un tableau de l'article 7 (ex. « Arbitre national catégorie A — 15 pts »). Identifiée par son article (7.1 … 7.4) et son rang dans le tableau (7.3.5). |
| **Type de calcul** | Algorithme générique, paramétré par la rubrique, qui produit des lignes de détail (§ 3.3). |
| **Unité d'attribution** | Ce qui déclenche une fois les points : par équipe, par licencié, par événement, une fois par club. |
| **Catégorie** | Libellé de l'annexe (N1D, U15, CFH, Play Off H…) associé, pour la saison, à une liste de **codes de compétition KPI** (N15, N15A, N15B, N15_2…). |
| **Club bénéficiaire** | Club qui reçoit les points d'une ligne. Seuls les **clubs** comptent : pas les sélections régionales/départementales ni les clubs étrangers (§ 5.3). |
| **Équipe de club** | Équipe engagée dont le `Code_club` est un club (pas une sélection). |
| **Entente (bi-club)** | Équipe représentant officiellement plusieurs clubs. KPI ne porte qu'un `Code_club` par équipe : les clubs associés sont **déclarés à la main** (§ 7). |
| **Date de référence** | Date à laquelle on lit le club des licenciés et les qualifications d'arbitre (§ 5.1). |
| **Ligne de détail** | Un point attribué : club, rubrique, nombre d'unités, points, motif, référence de l'objet source, origine (`auto` ou `manuel`). |
| **Instantané** | Copie figée des lignes de détail et du classement au moment du calcul. |

## 3. Barème par saison

### 3.1 Structure d'une rubrique

| Champ | Exemple | Rôle |
|---|---|---|
| `article` | `7.3` | Regroupement (colonnes du tableau, sous-totaux) |
| `rang` | `5` | Ordre dans l'article → code `7.3.5` |
| `libelle` | « Arbitre national catégorie A » | **Texte exact de l'annexe** |
| `libelle_court` | « Arb. nat. A » | En-tête de colonne |
| `points` | `15` | Points par unité |
| `type_calcul` | `REFEREE_QUALIFICATION` | § 3.3 |
| `parametres` | `{ "qualifications": [["Nat","A"]], "activite_min": 0 }` | Propres au type |
| `unite` | `par_licencie` | § 2 |
| `source` | `auto` / `manuel` / `mixte` | `manuel` : aucune ligne calculée, saisie seule |
| `note_interpretation` | « 1 fois par licencié, quel que soit le nombre de journées » | Affichée dans le détail et le PDF de travail |

### 3.2 Catégories de la saison

Table de correspondance **par saison** : catégorie de l'annexe → codes de compétition KPI, avec pour chacune :

- les codes **d'engagement** (toutes les phases, tours préliminaires compris : `N15`, `N15A`, `N15B`, `N15_2`…) ;
- le code **de classement final** (compétition dont le classement publié donne les places 7.4) ;
- pour N1H / N1D : le code de **saison régulière** et le code de **play-off**.

Pré-remplissage proposé à partir de la saison précédente et des groupes de compétitions (`kp_competition.Code_ref`
→ `kp_groupe`), **à vérifier** par l'utilisateur : les codes changent d'une saison à l'autre (N1F → N1D, N4 qui
disparaît, NEM…).

### 3.3 Types de calcul

| Type | Produit | Paramètres principaux |
|---|---|---|
| `TEAM_OF_CLUB` | 1 unité par **équipe de club** engagée dans une des catégories | catégories, `team_club` (le club de l'équipe reçoit, défaut oui), `ententes` (clubs partenaires, défaut oui), `selections` (la sélection CD / CR reçoit les points, défaut non), `require_played` |
| `LICENSEE_IN_TEAM` | 1 unité par **(équipe, club)** pour chaque club ayant au moins un licencié dans l'équipe | catégories, `rôles` (joueurs ; entraîneurs exclus par défaut), `présence` (feuille de match validée par défaut / composition), `include_team_club` (club de l'équipe, défaut oui), `teams` (`all` par défaut / `selections` : sélections CD / CR seulement, 2027), `selections` (sélections CD / CR comptées, défaut oui), `ententes` (équipes à entente déclarée comptées, défaut **non**) |
| `RANKING` | 1 unité par équipe classée à une place donnée | catégories, `classement` (`final` / `saison_reguliere`), `places` (ex. `[2]` pour un championnat, `[1]` pour une coupe), `beneficiary` (`team_club` par défaut : club de l'équipe et clubs de son entente déclarée, sélection exclue / `licensee_clubs` : clubs des joueurs, sélections comprises), `ententes` (avec `team_club` : clubs partenaires, défaut oui) |
| `EVENT_ORGANISER` | 1 unité par **événement** organisé par le club | `nature` (international, finale multi, finale mono / finale CdF, journée multiple, journée simple), `niveaux` |
| `JOURNEE_OFFICIAL` | 1 unité par **licencié** ayant tenu le rôle sur au moins une journée nationale | `roles` (`Delegue`, `ChefArbitre`) |
| `COMPETITION_MANAGER` | 1 unité par **licencié** responsable d'au moins une compétition nationale (`kp_rc`) | `phases_preliminaires` (oui) |
| `REFEREE_QUALIFICATION` | 1 unité par **licencié** ayant la qualification | `qualifications` (couples `arbitre`/`niveau`), `activite_min` (matchs arbitrés en compétition nationale ; défaut 0 = aucune condition, 1 pour 7.3.3) |
| `MANUAL_LIST` | Lignes saisies (§ 7) | `unite` |

**Aide à la saisie** : l'éditeur de rubrique (app4, onglet Barème) affiche, pour le type choisi, le tableau des paramètres
(valeurs possibles, défaut, effet), insère le modèle du type ou ajoute un paramètre, et signale un paramètre inconnu.
La source unique est `RuleParamSpecs` (api2), servie dans `param_specs` de la vue d'ensemble de la saison. Un
paramètre inconnu rend le barème invalide (une faute de frappe, ex. `entente`, n'aurait sinon aucun effet).

**Ententes de plus de deux clubs** (dérogations) : une équipe peut avoir autant de clubs partenaires que nécessaire (une ligne
par club dans `kp_club_ranking_entente`) ; chacun reçoit les points « équipe du club » (7.1.1) et, avec
`beneficiary: team_club`, ceux de 7.4. ✅ **Décidé (2026-12-20)** : tous les clubs de l'entente reçoivent tous les
points, sans limite à deux clubs ; la mention « pas d'entente à 3 clubs » du projet d'annexe 2027 (7.4) n'est pas
appliquée.

**Alerte « entente non déclarée »** : une équipe de club (hors sélection) sans entente déclarée, ayant au moins 1 joueur
d'un autre club (seuil `MIN_PLAYERS_OF_ANOTHER_CLUB`), est signalée à l'onglet Alertes (`multi_club_team`) ; elle ne
change aucun point. ✅ **Décidé (2026-12-21)** : seuil abaissé de 2 à 1 joueur, pour voir aussi les mutations et prêts
(un joueur seul) ; remplace la décision initiale « un seul joueur étant plutôt une mutation ».
L'alerte ne dépend pas des paramètres `teams`, `selections` et `ententes` de la règle : une équipe de club est contrôlée
même quand elle ne rapporte pas de points 7.1.2 (par exemple avec `teams: selections`).

**Périmètre des données (2026-12)** : seules les compétitions **publiques** (publiées, hors section Privé) et leurs
journées **publiées** sont lues ; matchs, joueurs, responsables et organisateurs des autres ne rapportent aucun point.

Un barème est **valide** quand chaque rubrique a un type, des points et, pour les types automatiques, des
catégories ou paramètres résolus. Le calcul est refusé sur un barème invalide.

## 4. Barème 2026 (annexes 2026, article 7)

Proposition de configuration ; la colonne « Interprétation » renvoie aux points du § 10 à trancher.

### 4.1 Participation aux compétitions officielles (7.1)

| Code | Libellé (annexe) | Pts | Type | Unité | Interprétation |
|---|---|---|---|---|---|
| 7.1.1 | Équipe du club en N1D, U15, U18, CFD, CF15 (par équipe de club engagée) | 20 | `TEAM_OF_CLUB` | équipe × catégorie | I-1, I-2, I-5, I-6, I-23 |
| 7.1.2 | Un ou plusieurs licenciés dans une équipe N1D, U15, U18, CFD, CF15, U21D, U21H | 15 | `LICENSEE_IN_TEAM` | équipe × club | I-1, I-3, I-4 |
| 7.1.3 | Équipe du club en N1H, N2, N3, NEM, CF | 10 | `TEAM_OF_CLUB` | équipe × catégorie | I-2, I-24 |
| 7.1.4 | Un ou plusieurs licenciés en Équipe de France (Joueur(euse), Entraîneur, Staff…) | 5 | `MANUAL_LIST` | une fois par club | I-20, N-1 |

### 4.2 Implication dans l'organisation d'évènements (7.2)

| Code | Libellé (annexe) | Pts | Type | Unité | Interprétation |
|---|---|---|---|---|---|
| 7.2.1 | Club organisateur d'une compétition internationale officielle (ECA Cup, Championnats d'Europe ou du Monde) | 55 | `EVENT_ORGANISER` (mixte) | événement | N-4 |
| 7.2.2 | Club organisateur d'une finale de championnats (plusieurs divisions / catégories) | 45 | `EVENT_ORGANISER` | événement | I-12, I-13 |
| 7.2.3 | Club organisateur d'une finale de Championnat (une division/catégorie) ou d'une finale de Coupe de France | 35 | `EVENT_ORGANISER` | événement | I-12, I-13 |
| 7.2.4 | Club organisateur d'une journée multiple de compétitions nationales (plusieurs divisions / catégories) | 20 | `EVENT_ORGANISER` | événement | I-12, I-14 |
| 7.2.5 | Club organisateur d'une ou plusieurs formations d'arbitre national | 15 | `MANUAL_LIST` | une fois par club | N-3 |
| 7.2.6 | Club organisateur d'une journée simple de compétition nationale (une seule division / catégorie) | 10 | `EVENT_ORGANISER` | événement | I-12, I-14 |

**Nature confirmée** ([FEATURE_EVENT_NATURE.md](FEATURE_EVENT_NATURE.md) NAT-10) : quand une journée d'un événement
organisé appartient à un événement KPI dont la nature est confirmée, cette nature choisit la rubrique
(`EventNatureRules` : finale des Championnats de France en 7.2.2, finale de Coupe de France en 7.2.3) ; un tournoi international non
officiel ou un « autre » événement ne rapporte aucun point. Sans nature confirmée, le regroupement ci-dessus s'applique.

### 4.3 Implication dans la vie fédérale (7.3) — « points par licencié du club »

| Code | Libellé (annexe) | Pts | Type | Unité | Interprétation |
|---|---|---|---|---|---|
| 7.3.1 | Délégué CNA ou Juge arbitre sur une ou plusieurs journées de compétition nationale | 50 | `JOURNEE_OFFICIAL` | licencié | I-16, N-5 |
| 7.3.2 | Responsable de compétition | 40 | `COMPETITION_MANAGER` | licencié | I-16 |
| 7.3.3 | Arbitre international officiant en compétition nationale | 35 | `REFEREE_QUALIFICATION` (`Int`, `activite_min = 1`) | licencié | I-17 |
| 7.3.4 | Autre membre de la CNA (Hors RC, délégué CNA, juge arbitre) | 20 | `MANUAL_LIST` | licencié | I-17, N-2 |
| 7.3.5 | Arbitre national catégorie A | 15 | `REFEREE_QUALIFICATION` (`Nat`/`A`) | licencié | I-17, I-18 |
| 7.3.6 | Arbitre national catégorie B ou C | 10 | `REFEREE_QUALIFICATION` (`Nat`/`B`, `Nat`/`C`) | licencié | I-18 |
| 7.3.7 | Arbitre national stagiaire ou régional, Officiel de table de marque, Jeune Officiel | 3 | `REFEREE_QUALIFICATION` (`Nat`/`S`, `Reg`/*, `OTM`, `JO`) | licencié | I-18 |

### 4.4 Résultats aux compétitions nationales (7.4) — « club ayant un ou plusieurs licenciés dans une équipe »

Toutes les rubriques 7.4 : `beneficiaire = clubs_des_licencies` — chaque club ayant au moins un joueur de
l'équipe (au sens du § 5.5) reçoit les points **une fois par équipe**, que l'équipe soit une équipe de club, une
entente ou une sélection CR/CD.

| Code | Libellé (annexe) | Pts | Type | Places / classement | Interprétation |
|---|---|---|---|---|---|
| 7.4.1 | Champion de France (U15, U18, Play Off D, Play Off H) | 40 | `RANKING` | 1re, final | I-7 à I-11 |
| 7.4.2 | Vainqueur de la saison régulière (N1H, N1D, N2, N3) | 35 | `RANKING` | 1re, saison régulière | I-7, I-8, I-11 |
| 7.4.3 | 2ème de championnat de France / Vainqueur Coupe de France (CF15, CFD, CFH) | 30 | `RANKING` | 2e championnat, 1re coupe | I-9 |
| 7.4.4 | 2ème de la saison régulière (N1H, N1D, N2, N3) | 25 | `RANKING` | 2e, saison régulière | |
| 7.4.5 | 3ème de championnat de France / 2ème Coupe de France | 25 | `RANKING` | 3e / 2e | |
| 7.4.6 | 3ème de la saison régulière (N1H, N1D, N2, N3) | 20 | `RANKING` | 3e, saison régulière | |
| 7.4.7 | 4ème de championnat de France / 3ème Coupe de France | 15 | `RANKING` | 4e / 3e | |
| 7.4.8 | 5ème de championnat de France / 4ème Coupe de France | 12 | `RANKING` | 5e / 4e | |
| 7.4.9 | 6ème de championnat de France / 5ème Coupe de France | 10 | `RANKING` | 6e / 5e | |
| 7.4.10 | 7ème de championnat de France | 8 | `RANKING` | 7e | |
| 7.4.11 | 8ème de championnat de France | 6 | `RANKING` | 8e | |

### 4.5 Barème 2027 (projet d'annexe 7 2027, décisions du § 1.2)

Pré-rempli par la migration `Version20261214100000` (sans effet si la saison 2027 existe déjà). Libellés : texte du
projet d'annexe, 7.1.2 dans sa rédaction modifiée.

| Code | Libellé (projet d'annexe) | Pts | Type | Paramètres clés |
|---|---|---|---|---|
| 7.1.1 | Équipe du club ou bi-club en N1D, N2D, U13, U15, U18, CFD, CFU15 | 20 | `TEAM_OF_CLUB` | ententes, au moins un match joué |
| 7.1.2 | Un ou plusieurs licenciés joueurs dans une équipe départementale ou régionale engagée en N1D, N2D, U13, U15, U18, CFD, CFU15, U21D, U21H | 15 | `LICENSEE_IN_TEAM` | `teams: selections`, `presence: played` |
| 7.1.3 | Équipe du club en N1H, N2, N3, CFM | 10 | `TEAM_OF_CLUB` | sans entente |
| 7.1.4 | Un ou plusieurs licenciés en Équipe de France (Athlète, Entraîneur, Staff…) | 5 | `MANUAL_LIST` | une fois par club |
| 7.2.1 → 7.2.6 | Inchangées (7.2.1 cite aussi l'ECC) | 55, 45, 35, 20, 15, 10 | comme 2026 | |
| 7.3.1 | Personne chargée de représenter la CNA ou Juge arbitre sur une ou plusieurs journées de compétition nationale | 50 | `JOURNEE_OFFICIAL` | |
| 7.3.2 | Responsable de compétition | 40 | `COMPETITION_MANAGER` | |
| 7.3.3 | Arbitre international officiant en compétition nationale | 35 | `REFEREE_QUALIFICATION` | `Int`, `min_national_games: 1` |
| 7.3.4 | Autre membre de la CNA (Hors RC, personne chargée de représenter la CNA, juge arbitre) | 20 | `MANUAL_LIST` | exclut 7.3.1, 7.3.2 |
| 7.3.5 | Arbitre national catégorie A officiant en compétition nationale | 15 | `REFEREE_QUALIFICATION` | `Nat`/`A`, `min_national_games: 1` |
| 7.3.6 | Arbitre national catégorie B ou C officiant en compétition nationale | 10 | `REFEREE_QUALIFICATION` | `Nat`/`B`, `Nat`/`C`, `min_national_games: 1` |
| 7.3.7 | Arbitre national stagiaire ou régional, Officiel de table de marque, Jeune Officiel | 3 | `REFEREE_QUALIFICATION` | sans condition d'activité |
| 7.4.1 → 7.4.11 | Mêmes points qu'en 2026 ; championnat : U13, U15, U18, Play Off D, Play Off H ; coupe : CFU15, CFD, CFM ; saison régulière : N1H, N1D, N2, N2D, N3 | 40 … 6 | `RANKING` | `beneficiary: team_club` |

Catégories 2027 (codes relevés sur les compétitions 2026, **à vérifier** dans l'onglet Barème une fois les
compétitions 2027 créées) :

| Catégorie | Codes d'engagement | Classement final | Saison régulière |
|---|---|---|---|
| N1H / N1D | `N1H`, `NPOH` / `N1D`, `NPOF` | — | `N1H` / `N1D` |
| Play Off H / D | `NPOH` / `NPOF` | `NPOH` / `NPOF` | — |
| N2 (mixte) | `N2` (exact : `N2*` engloberait N2D, N21D, N21H), `N2M*` | — | `N2` |
| N2D | `N2D*` | — | `N2D` |
| N3 | `N3*` | — | `N3` |
| U13 | `N13*`, `CF13*` | `N13` ⚠️ code à confirmer | — |
| U15 / U18 | `N15*` / `N18*` | `N15` / `N18` | — |
| U21 D / U21 H | `N21D*` / `N21H*` | — | — |
| CFU15 / CFD | `CF15*` / `CFD*` | `CF15` / `CFD` | — |
| CF Mixte | `CFM*`, `CFH*` | `CFH` ⚠️ `CFM` si la compétition est renommée | — |

> ⚠️ **Barème 2026** : plusieurs codes pré-remplis par la migration de 2026 ne correspondent pas aux compétitions
> 2026 réelles et sont à corriger dans l'onglet Barème avant le calcul 2026 : N2 (`N2H*` → `N2`), U21 (`U21F*,U21D*`
> / `U21H*` → `N21D*` / `N21H*`), saison régulière N1D (`N1F` → `N1D`), classement final CFD (`CFF` → `CFD`).

## 5. Règles de calcul communes

### 5.1 Saison et date de référence

- Le calcul porte sur la saison KPI `Code_saison = AAAA` (année civile).
- Le **club d'un licencié** est `kp_licence.Numero_club` et sa **qualification d'arbitre** `kp_arbitre`
  (`arbitre`, `niveau`). KPI ne conserve **que la valeur courante** (mise à jour quotidienne depuis le PCE,
  `REPLACE INTO` pour `kp_arbitre`) : il n'y a pas d'historique.
- D'où la règle déjà appliquée dans le classeur (« faire les calculs avant la fin de l'année ») : la **date de
  référence** est la date du calcul ; elle est affichée, et l'instantané (§ 8) fige clubs et qualifications lus.
  Un calcul lancé après le basculement des mutations de la saison suivante affiche un **avertissement**.
- Un licencié ne compte que si sa licence couvre la saison (`kp_licence.Origine >= AAAA`) : règle générale, et
  exigence explicite pour les arbitres (I-18).

### 5.2 Compétitions nationales

Une compétition est nationale (animation nationale officielle) si son code commence par **`N`** ou **`CF`**,
comme dans les requêtes actuelles. On n'utilise **pas** `kp_competition.Code_niveau = 'NAT'` : ce niveau contient
aussi des compétitions hors animation nationale (UNSS, OPEND…). Les préfixes sont un **paramètre de la saison**
(préfixes inclus, codes exclus), pour suivre une évolution des codes sans développement.

Ce périmètre sert en 7.2 (journées organisées), 7.3.1 (délégués, juges arbitres), 7.3.2 (responsables de
compétition) et 7.3.3 (arbitres internationaux officiant). Les compétitions internationales (`INT`) n'interviennent
qu'en 7.2.1.

### 5.3 Clubs bénéficiaires

Reçoivent des points : les clubs (`kp_club`) rattachés à un CD français. Sont exclus :

- les **sélections** régionales (code CR) et départementales (code CD) : leurs équipes ne rapportent rien au titre
  de « équipe du club » (7.1.1, 7.1.3), mais **leurs joueurs rapportent à leur club** en 7.1.2 et en 7.4 ;
- les **clubs et licenciés étrangers** (`Numero_comite_reg = '98'`, `Matric >= 2000000`).

### 5.4 Équipe et dédoublonnage

Une équipe est identifiée par `kp_competition_equipe.Numero` (→ `kp_equipe`). Une même équipe engagée dans
plusieurs compétitions **d'une même catégorie** (tours préliminaires, phases, `N15A` + `N15`) compte **une fois**
par catégorie. Les requêtes actuelles la comptent plusieurs fois (« compte plusieurs fois les qualifiés ») et
le dédoublonnage se fait à la main.

### 5.5 Licenciés d'une équipe (7.1.2, 7.4)

Décision (I-4) : sont « licenciés dans une équipe » les **joueurs** figurant sur la feuille d'au moins un
**match validé** de l'équipe dans la catégorie (`kp_match_joueur`), **entraîneurs exclus** (`Capitaine = 'E'`).
Une simple inscription sur la composition (`kp_competition_equipe_joueur`, règle des requêtes actuelles) ne suffit
pas. Le paramètre `présence = composition` reste disponible pour une saison dont l'annexe le demanderait.

### 5.6 Classements (7.4)

- Classement **final** : classement **publié** de la compétition de classement final de la catégorie
  (`Clt_publi` pour un championnat, `CltNiveau_publi` pour une coupe / tournoi).
- **Saison régulière** N1H / N1D : classement publié de la compétition de saison régulière, avant play-off.
  N2 / N3 : classement publié de la compétition (pas de play-off).
- Un classement **non publié** ou **non verrouillé** bloque le calcul de la rubrique (message explicite).
- **Ex æquo** de classement (ex. 5e ex æquo sans match de placement) : chaque équipe reçoit les points de la place
  (proposition, I-10).
- Bénéficiaires : clubs des joueurs de l'équipe (§ 4.4, § 5.5), une ligne par (équipe, club).

### 5.7 Événements organisés (7.2)

- Un **événement organisé** = ensemble des journées nationales ayant le même `Code_organisateur`, des dates qui se
  chevauchent et le même lieu. Proposition : s'appuyer d'abord sur `kp_evenement` quand les journées y sont
  rattachées, sinon sur ce regroupement.
- Un événement rapporte **une seule rubrique** : la plus élevée applicable (finale multi > finale mono / CdF >
  journée multiple > journée simple). « Multiple » = plusieurs catégories (codes de compétition de catégories
  différentes) dans l'événement.
- Une journée est une **finale** si elle porte la phase finale de la compétition de classement final de sa
  catégorie (play-off N1H/N1D, finale U15/U18, finale de Coupe de France) — voir I-13 et N-6.
- `Code_organisateur` vide, ou code d'un CD/CR, ou d'un club étranger : aucune ligne automatique ; l'événement est
  signalé dans la liste « à vérifier » (I-14).

### 5.8 Cumul entre rubriques

- Les rubriques se **cumulent** (une équipe de club en N1D rapporte 7.1.1 et 7.1.2 ; un club champion de la saison
  régulière puis des play-off reçoit 7.4.2 et 7.4.1), sauf exclusion écrite dans l'annexe (7.3.4 « hors RC,
  délégué CNA, juge arbitre »). Voir I-1, I-8, I-17.

### 5.9 Total et rang

- Total d'un club = somme des points de ses lignes (automatiques + manuelles − retraits).
- Rang : ordre décroissant du total ; **à égalité, même rang** et le rang suivant est sauté (décision, I-21).
- Seuls les clubs ayant au moins un point apparaissent.

## 6. Données KPI utilisées et limites

| Rubrique | Source KPI | Fiabilité |
|---|---|---|
| 7.1.1, 7.1.3 | `kp_competition_equipe` (`Code_compet`, `Code_club`, `Numero`), `kp_competition` | ✅ Fiable, sauf ententes (N-7) |
| 7.1.2 | + `kp_match_joueur` / `kp_competition_equipe_joueur`, `kp_licence.Numero_club` | ✅ Fiable à la date de référence |
| 7.1.4 | — (sélections Équipe de France : site FFCK) | ❌ Saisie (N-1) |
| 7.2.1 | `kp_competition` (`INT`), `kp_journee.Code_organisateur` si saisis | ⚠️ Partiel, à confirmer (N-4) |
| 7.2.2 → 7.2.4, 7.2.6 | `kp_journee` (`Code_organisateur`, dates, lieu), `kp_evenement` | ⚠️ Heuristique de regroupement et de « finale » à vérifier (N-6) |
| 7.2.5 | — | ❌ Saisie (N-3) |
| 7.3.1 | `kp_journee.Delegue`, `kp_journee.ChefArbitre` (**texte libre**) | ⚠️ Rapprochement nom → licencié (N-5) |
| 7.3.2 | `kp_rc` (`Matric`, `Code_competition`, `Code_saison`) | ✅ Fiable (si `kp_rc` est tenue à jour) |
| 7.3.3 (activité des arbitres internationaux) | `kp_arbitre` + `kp_match.Matric_arbitre_principal/secondaire` sur les matchs validés des compétitions nationales | ✅ Fiable si les arbitres sont désignés nominativement |
| 7.3.4 | — (composition de la CNA) | ❌ Saisie (N-2) |
| 7.3.5 → 7.3.7 (qualification) | `kp_arbitre` (`arbitre`, `niveau`) | ⚠️ Valeur courante seulement (§ 5.1) |
| 7.4 | `kp_competition_equipe` (`Clt_publi`, `CltNiveau_publi`) + catégories § 3.2 | ✅ Fiable si classements publiés |
| Département / région (publication) | `kp_club.Code_comite_dep` → `kp_cd` → `kp_cr` | ✅ Remplace la colonne saisie du classeur (`LEFT(N°, 2)` donnait des départements faux, ex. Mandelieu, Muret) |

## 7. Saisies manuelles et corrections

Écran de saisie par rubrique `manuel` / `mixte` :

- **Liste de licenciés** (7.1.4 EdF, 7.3.4 membres CNA) : recherche de licencié (autocomplete existant, cf.
  [PAGE_RC.md](PAGE_RC.md) § 4.2) → club lu à la date de référence ; ou club saisi directement pour un staff non
  licencié/non trouvé. Champ « précision » (ex. « U21 F », « chargé de mission »).
- **Liste de clubs** (7.2.5 formations, 7.2.1 compétitions internationales) : club + libellé + date.
- **Ententes** : pour une équipe engagée, clubs associés. Utilisé par `TEAM_OF_CLUB` (`ententes = oui`) et
  `RANKING` (`beneficiaire = club_de_l_equipe`).
- **Rapprochements** (7.3.1) : pour chaque nom de délégué ou de juge arbitre
  non rapproché automatiquement, choisir le licencié (mémorisé pour les saisons suivantes).
- **Ajustement** : ajout ou retrait de points à un club pour une rubrique, motif obligatoire, auteur et date
  conservés, affiché en italique dans le détail.
- **Copie N-1** : les listes 7.3.4 (CNA) et les rapprochements sont proposés depuis la saison précédente, à
  confirmer ligne par ligne.

## 8. Cycle de vie d'une saison

1. **Barème** : créer la saison (copie du barème N-1), ajuster rubriques, points et catégories selon l'annexe.
2. **Calcul** : lance tous les types automatiques ; remplace les lignes `auto` de la saison, conserve les lignes
   `manuel` et ajustements. Affiche la date de référence et les **alertes** : classements non publiés, journées
   sans organisateur, délégués non rapprochés, équipes de sélection, catégorie sans compétition, licences non
   renouvelées.
3. **Revue** : tableau clubs × rubriques (comme l'onglet de calcul) ; clic sur une case → lignes de détail
   (équipe, licencié, événement, classement), une ligne d'équipe renvoyant à la composition de l'équipe (CNC-38).
   Export tableur du tableau et du détail. Les alertes d'une rubrique sont regroupées sous son code (CNC-37).
4. **Validation** (bureau CNA) : statut `Validé`, instantané figé (lignes + clubs + qualifications lus).
5. **Publication** : PDF « Classement national des clubs — Saison AAAA » (rang, club, N°, département, région,
   points ; top N = 40) via api2 + Gotenberg ([PDF_GOTENBERG.md](PDF_GOTENBERG.md)) ; PDF de travail complet
   (toutes rubriques, barème et notes d'interprétation en annexe).
6. **Archive** : saison consultable en lecture seule avec son barème. Repasser en brouillon (profil 1) crée une
   nouvelle version, l'ancienne publication reste consultable.

## 9. Données (api2) — esquisse

| Table | Contenu |
|---|---|
| `kp_club_ranking_season` | saison, statut, date de référence, top N publié, auteur/dates de validation et de publication |
| `kp_club_ranking_rule` | barème : saison, article, rang, libellé, libellé court, points, type, paramètres (JSON), unité, source, note d'interprétation |
| `kp_club_ranking_category` | saison, catégorie, codes d'engagement, code de classement final, codes saison régulière / play-off |
| `kp_club_ranking_line` | saison, rubrique, club, unités, points, motif, type et id de l'objet source, Matric éventuel, origine (`auto`/`manuel`/`ajustement`), auteur |
| `kp_club_ranking_entente` | saison, équipe (`Numero`), club associé |
| `kp_club_ranking_alias` | nom saisi (délégué / juge arbitre) → Matric |

Endpoints `/api2/admin/club-ranking/{saison}/…` : barème (CRUD + copie), catégories, calcul, lignes, saisies,
validation, publication, PDF. Le moteur vit dans `src/ClubRanking/` (un service par type de calcul, testé seul).
Un endpoint public en lecture seule (classement publié) sera ajouté pour app3 (§ 11).

## 10. Points sujets à interprétation, non calculables, à reformuler

C'est la partie à arbitrer avant d'implémenter, et à faire remonter pour la rédaction des **annexes 2027**.

### 10.1 Interprétations (l'annexe ne tranche pas)

| # | Rubrique | Question | Pratique actuelle (classeur / règles non officielles) | Proposition KPI |
|---|---|---|---|---|
| I-1 | 7.1.1 / 7.1.2 | Une équipe du club rapporte-t-elle **aussi** 7.1.2 (ses propres licenciés) ? | Oui : ex. 2025 Avranches 5 × 7.1.1 et 7 × 7.1.2 (les 5 équipes du club + U21D/H) | Cumul (paramètre `inclure_club_de_l_equipe = oui`) |
| I-2 | 7.1.1, 7.1.3 | Une équipe engagée dans plusieurs compétitions d'une catégorie (préliminaires, phases `N15A`/`N15`/`N15_2`) compte-t-elle plusieurs fois ? | Une fois (dédoublonnage manuel) ; règles non officielles : « inclure les tours préliminaires » | Une fois par équipe et par catégorie |
| I-3 | 7.1.2 | Par **club** ou par **équipe** ? | Par club en 2022, par équipe depuis 2023 | Par (équipe, club) |
| I-4 | 7.1.2, 7.4 | « Licencié dans une équipe » : inscrit sur la composition, ou ayant joué ? Les entraîneurs comptent-ils ? | Composition (`kp_competition_equipe_joueur`) ; TODO des règles non officielles : « matchs joués et verrouillés » | ✅ **Décidé** : joueur ayant disputé au moins un match validé, entraîneurs exclus |
| I-5 | 7.1.1 | Ententes (bi-club) : points pour chaque club ? | « 1 point pour chaque club pour les équipes bi-club » | Oui, via la déclaration d'entente (§ 7) |
| I-6 | 7.1.1, 7.1.3, 7.4 | Sélections régionales / départementales | « 0 point pour aucun club » au titre de l'équipe | ✅ **Décidé** : 0 au titre de l'équipe (7.1.1, 7.1.3) ; leurs joueurs rapportent à leur club en 7.1.2 et 7.4 |
| I-7 | 7.4 | **Qui reçoit les points de résultat ?** L'annexe 2026 dit « club ayant un ou plusieurs licenciés du club dans une équipe » ; les règles non officielles et le classeur : le **club de l'équipe** (1 point par club et par équipe, 0 pour les sélections). Avec la lecture littérale, un CD champion U18 rapporte 40 pts à chacun des clubs de ses joueurs. | Club de l'équipe | ✅ **Décidé** : application du texte, chaque club d'origine des joueurs, sélections comprises. **Changement de pratique** : à signaler lors de la publication 2026. |
| I-8 | 7.4 | Cumul saison régulière + play-off / championnat (ex. 1er saison régulière et champion) ? | Oui (2025 Avranches : 3 × 7.4.1 et 3 × 7.4.2) | Cumul |
| I-9 | 7.4.3 → 7.4.11 | « Championnat de France » désigne-t-il uniquement U15, U18, Play Off D, Play Off H (liste de 7.4.1) ? La « Coupe de France » uniquement CF15, CFD, CFH (liste de 7.4.3) ? | Implicitement oui | Oui, listes de 7.4.1 et 7.4.3 reprises dans les lignes suivantes |
| I-10 | 7.4 | Places ex æquo (pas de match de placement) | Non rencontré / manuel | Chaque équipe reçoit les points de la place |
| I-11 | 7.4.2, 7.4.4, 7.4.6 | N2, N3 sans play-off : seule la saison régulière compte (pas de « champion de France » N2/N3) ? | Oui | Oui |
| I-12 | 7.2 | Unité : par **événement** (week-end, lieu) ou par **journée** KPI ? Un événement donne-t-il une ou plusieurs rubriques ? | Par événement, une rubrique | Par événement, rubrique la plus élevée (§ 5.7) |
| I-13 | 7.2.2, 7.2.3 | Qu'est-ce qu'une « finale de championnat » ? Play-off N1H/N1D, finale U15/U18 ; la dernière journée de N2/N3 (sans play-off) en est-elle une ? « Plusieurs divisions » = play-off H et D ensemble ? | Règles non officielles : « inclut Championnats de France et PlayOffs », 1 point quel que soit le nombre de terrains | Finale = phase finale des catégories de 7.4.1 et 7.4.3 ; dernière journée N2/N3 = journée simple/multiple |
| I-14 | 7.2 | Organisation par un CD/CR, co-organisation par deux clubs, journée nationale organisée par une structure hors club | Au cas par cas | Pas de points automatiques ; liste « à vérifier » + saisie manuelle |
| I-15 | 7.2 | Périmètre « compétition nationale » : U21, NEM, CF comptent-ils ? | Codes `N%` et `CF%` | ✅ **Décidé** : codes `N…` et `CF…` (le niveau `NAT` inclut UNSS, OPEND…) |
| I-16 | 7.3.1, 7.3.2 | Un licencié RC de 3 compétitions : 40 pts ou 120 pts ? Un délégué sur 4 journées ? | Délégué : une fois (« sur une ou plusieurs journées ») ; RC : « 1 point par club d'origine de chaque responsable » | ✅ **Décidé** : une fois par licencié et par rubrique |
| I-17 | 7.3 | **Cumul pour une même personne** : un arbitre international aussi délégué et RC ; un arbitre international est-il aussi « arbitre national catégorie A » ? | Cumul, sauf 7.3.4 (exclusion écrite) ; `Int` non compté en `Nat A` | ✅ **Confirmé** : idem |
| I-18 | 7.3.5 → 7.3.7 | Faut-il une **activité** (avoir arbitré dans la saison) et une **licence de la saison** ? Un jeune officiel aussi arbitre régional compte-t-il deux fois ? | Aucune condition d'activité ; une seule qualification par licencié dans KPI | ✅ **Décidé** : licence de la saison et qualification/niveau à la date de référence, **sans condition d'arbitrage effectif** (arbitres, OTM, JO). Une seule qualification par licencié, donc pas de double compte. Pas d'arbitre interrégional en kayak-polo. |
| I-19 | 7.1.2, 7.3, 7.4 | Club d'un licencié ayant muté pendant ou après la saison | Club au moment de l'extraction (« avant la fin de l'année ») | Club à la date de référence, figé (§ 5.1) |
| I-20 | 7.1.4 | Une fois par club, ou par sélection (Senior F, Senior H, U21 F, U21 H) / par licencié ? Quelles sélections (stages, entraînements exclus ; compétitions officielles seulement ?) | Une fois par club ; entraînements exclus | Une fois par club, sélections en compétition officielle de la saison |
| I-21 | Total | Égalité de points | Rangs distincts (2025 : 24e et 25e à 96 pts) | ✅ **Décidé** : même rang |
| I-22 | Tout | Clubs / licenciés étrangers | Exclus de fait | Exclus (§ 5.3) |
| I-23 | 7.1.1, 7.1.3 | Équipe engagée puis forfait général / retirée | Comptée si inscrite | Comptée si au moins un match joué (paramétrable) |
| I-24 | 7.1.3 | « CF » = CFH (CFD est déjà en 7.1.1) ? N4 (encore présente en 2025) et NEM : quelles compétitions KPI ? | N4 compté en 7.1.3 en 2025 (onglet `7_1_3`) | Catégories à configurer (§ 3.2) ; « CF » lu comme CFH |

### 10.2 Non calculables à partir des seules données KPI

| # | Donnée manquante | Contournement proposé | Évolution possible |
|---|---|---|---|
| N-1 | Sélections en **Équipe de France** (joueurs, entraîneurs, staff) | Saisie manuelle (§ 7), à partir des listes FFCK | Pré-remplissage depuis les compositions des équipes de France saisies dans KPI pour les compétitions internationales |
| N-2 | Composition de la **CNA** (membres, chargés de mission) | Saisie manuelle, copie N-1 | Table des membres de commission par saison |
| N-3 | **Formations d'arbitre national** organisées | Saisie manuelle | — |
| N-4 | Organisation de **compétitions internationales** (ECA Cup, Europe, Monde) | Pré-remplissage si la compétition `INT` et son organisateur sont dans KPI, sinon saisie | — |
| N-5 | **Délégué** et **juge arbitre** des journées : noms en **texte libre** (`kp_journee.Delegue`, `ChefArbitre`), rapprochés par nom/prénom (homonymes, fautes, ordre nom-prénom) | Rapprochement automatique + validation manuelle mémorisée (§ 7) | Saisir un licencié (Matric) dans l'admin des journées ; renommer « Chef arbitre » en « Juge arbitre » (vocabulaire 2026) |
| N-6 | Notion de **finale** et d'**événement** (week-end organisé) | Heuristique § 5.7 + liste « à vérifier » | Marqueur « finale » sur la journée/phase ; rattachement systématique des journées à un événement |
| N-7 | **Ententes** (équipes bi-club) : un seul `Code_club` par équipe | Déclaration manuelle (§ 7) | Clubs associés sur l'équipe |
| N-8 | **Historique** du club d'un licencié et de sa qualification d'arbitre | Date de référence + instantané (§ 5.1) | Historiser club et qualification par saison |
| N-9 | Données jamais saisies dans KPI (compositions incomplètes, `kp_rc` non tenue, organisateur vide) | Alertes du calcul (§ 8) | — |

### 10.3 À reformuler / clarifier dans les annexes 2027

1. **Numéroter les rubriques** (7.1.1 … 7.4.11) pour pouvoir s'y référer (justificatifs, PDF, contestations).
2. **7.1 ligne 3** : écrire « CFH » au lieu de « CF » ; dire si N4 / NEM existent et sont concernées ; harmoniser
   « N2 » / « N2H ».
3. **7.1.1** : préciser « une fois par équipe et par catégorie, tours préliminaires et phases compris » et le sort
   des équipes forfait.
4. **7.1.2** : écrire « par équipe » ; dire si l'équipe du club elle-même rapporte aussi ces points (cumul avec
   7.1.1) ; définir « licencié dans une équipe » (joueur ayant disputé au moins un match ? entraîneur ?).
5. **Ententes et sélections** : une phrase générale (points à chaque club d'une entente ; aucun point au titre
   de l'équipe pour une sélection CR/CD, mais ses joueurs comptent pour leur club en 7.1.2).
6. **7.1.4** : « une fois par club » ou « par licencié » ; quelles sélections (compétitions officielles de la
   saison, hors stages).
7. **7.2** : préciser que l'unité est l'**événement** et qu'un événement ne rapporte que la rubrique la plus
   élevée ; définir « finale de championnat » (play-off, finales U15/U18) et « plusieurs divisions » ; cas d'une
   organisation par un CD/CR ou de plusieurs clubs.
8. **7.3** : préciser « une fois par licencié et par rubrique, quel que soit le nombre de journées / compétitions »
   (RC notamment) ; règle de cumul pour une même personne ; écrire la condition retenue pour 2026 (« licencié de la
   saison, selon sa qualification, sans condition d'arbitrage effectif », sauf l'arbitre international qui doit
   avoir officié en compétition nationale) ; préciser que l'arbitre international ne compte pas aussi comme
   national A.
9. **7.4 — bénéficiaire** : le texte 2026 est appliqué (chaque club ayant au moins un joueur dans l'équipe,
   sélections comprises) ; le confirmer en toutes lettres, avec « une fois par équipe » et la définition du
   joueur (au moins un match disputé), pour lever toute ambiguïté avec l'ancienne pratique (club de l'équipe).
10. **7.4 — listes** : répéter dans chaque ligne les catégories concernées (championnat : U15, U18, Play-off D/H ;
    coupe : CF15, CFD, CFH ; saison régulière : N1H, N1D, N2, N3) ; dire que saison régulière et play-off se
    cumulent ; traitement des ex æquo.
11. **7.1.2 / 7.4 — « licencié dans une équipe »** : écrire « joueur ayant disputé au moins un match, entraîneurs
    exclus ».
12. **Club d'un licencié** : club de la licence de la saison considérée (ou à une date fixée, ex. 31 décembre).
13. **Compétition nationale** : définir le périmètre (championnats et coupes de France de l'animation nationale,
    hors UNSS, OPEN…).
14. **Classement** : écrire « à égalité de points, même rang » ; règle d'égalité de points ; nombre de clubs publiés (40) ; validation en bureau CNA ; délai
    de réclamation éventuel.
15. **Vocabulaire** : « Juge arbitre » (2026) a remplacé « Chef des arbitres » ; aligner le règlement, les annexes
    et KPI.

### 10.4 Proposition de rédaction de l'annexe 7 (2027)

Tableaux proposés pour remplacer ceux du projet d'annexe 2027 : rubriques numérotées, colonne **Unité de compte**
et colonne **Précisions**, d'après les décisions du § 1.2.

**Dispositions communes** (à placer en tête de l'annexe 7)

- Le club d'un licencié est le club de sa licence pour la saison du classement.
- Une compétition nationale est un championnat ou une coupe de France de l'animation nationale (hors UNSS, Open…).
- « Joueur » d'une équipe : licencié ayant disputé au moins un match de l'équipe (feuille de match validée) ; les
  entraîneurs ne sont pas des joueurs.
- Les rubriques se cumulent, sauf exclusion écrite dans la rubrique.
- Une division compte une fois par équipe sur la saison, toutes phases confondues (poules, demi-finales, finales).
- Classement par ordre décroissant des points ; à égalité de points, même rang. Les 40 premiers clubs sont publiés
  après validation par le bureau de la CNA.

**1. Participation aux compétitions officielles**

| N° | Désignation | Points | Unité de compte | Précisions |
|---|---|---|---|---|
| 7.1.1 | Équipe du club ou bi-club en N1D, N2D, U13, U15, U18, CFD, CFU15 | 20 | Par équipe et par division | Chaque club d'une équipe bi-club reçoit les points. En cas de forfait général, la CNA peut retirer les points. |
| 7.1.2 | Un ou plusieurs licenciés joueurs dans une équipe départementale ou régionale engagée en N1D, N2D, U13, U15, U18, CFD, CFU15, U21D, U21H | 15 | Par équipe et par club | Chaque club ayant au moins un joueur dans l'équipe reçoit les points une fois pour cette équipe. |
| 7.1.3 | Équipe du club en N1H, N2, N3, CFM | 10 | Par équipe et par division | |
| 7.1.4 | Un ou plusieurs licenciés en Équipe de France (Athlète, Entraîneur, Staff…) | 5 | Une fois par club | Sélection en compétition officielle de la saison (stages et entraînements exclus). |

**2. Implication dans l'organisation d'évènements**

Un évènement est l'ensemble des journées organisées par un même club au même lieu, sur des dates consécutives ; il
ne rapporte que la rubrique la plus élevée qui lui correspond.

| N° | Désignation | Points | Unité de compte | Précisions |
|---|---|---|---|---|
| 7.2.1 | Club organisateur d'une compétition internationale officielle (ECA Cup, ECC, Championnats d'Europe ou du Monde) | 55 | Par compétition | |
| 7.2.2 | Club organisateur d'une finale de championnats (plusieurs divisions / catégories) | 45 | Par évènement | Finale : phase finale d'un championnat ou d'une coupe de France de l'article 7.4 (U13, U15, U18, Play Off D, Play Off H, CFU15, CFD, CFM). |
| 7.2.3 | Club organisateur d'une finale de Championnat (une division / catégorie) ou d'une finale de Coupe de France | 35 | Par évènement | |
| 7.2.4 | Club organisateur d'une journée multiple de compétitions nationales (plusieurs divisions / catégories) | 20 | Par évènement | |
| 7.2.5 | Club organisateur d'une ou plusieurs formations d'arbitre national | 15 | Une fois par club | |
| 7.2.6 | Club organisateur d'une journée simple de compétition nationale (une seule division / catégorie) | 10 | Par évènement | |

**3. Implication dans la vie fédérale** — points par licencié du club

| N° | Désignation | Points | Unité de compte | Précisions |
|---|---|---|---|---|
| 7.3.1 | Personne chargée de représenter la CNA ou Juge arbitre sur une ou plusieurs journées de compétition nationale | 50 | Une fois par licencié | Quel que soit le nombre de journées. |
| 7.3.2 | Responsable de compétition | 40 | Une fois par licencié | Quel que soit le nombre de compétitions. |
| 7.3.3 | Arbitre international officiant en compétition nationale | 35 | Une fois par licencié | Officiant : arbitre principal ou secondaire d'au moins un match d'une compétition nationale de la saison. Ne compte pas aussi en 7.3.5. |
| 7.3.4 | Autre membre de la CNA (hors RC, personne chargée de représenter la CNA, juge arbitre) | 20 | Une fois par licencié | Un membre déjà compté en 7.3.1 ou 7.3.2 ne compte pas ici. |
| 7.3.5 | Arbitre national catégorie A officiant en compétition nationale | 15 | Une fois par licencié | Officiant : comme 7.3.3. Sans match arbitré, aucun point. |
| 7.3.6 | Arbitre national catégorie B ou C officiant en compétition nationale | 10 | Une fois par licencié | Officiant : comme 7.3.3. Sans match arbitré, aucun point. |
| 7.3.7 | Arbitre national stagiaire ou régional, Officiel de table de marque, Jeune Officiel | 3 | Une fois par licencié | Licencié de la saison titulaire de la qualification ; pas de condition d'activité. |

**4. Résultats aux compétitions nationales** — points par équipe de club, ou à chacun des deux clubs d'une équipe
bi-club

| N° | Désignation | Points | Unité de compte | Précisions |
|---|---|---|---|---|
| 7.4.1 | Champion de France (U13, U15, U18, Play Off D, Play Off H) | 40 | Par équipe | Chaque club d'une équipe bi-club reçoit la totalité des points. |
| 7.4.2 | Vainqueur de la saison régulière (N1H, N1D, N2, N2D, N3) | 35 | Par équipe | Cumulable avec le classement des play-off. |
| 7.4.3 | 2ème de championnat de France (U13, U15, U18, Play Off D, Play Off H) / Vainqueur de la Coupe de France (CFU15, CFD, CFM) | 30 | Par équipe | |
| 7.4.4 | 2ème de la saison régulière (N1H, N1D, N2, N2D, N3) | 25 | Par équipe | |
| 7.4.5 | 3ème de championnat de France / 2ème de Coupe de France | 25 | Par équipe | Mêmes compétitions qu'en 7.4.3. |
| 7.4.6 | 3ème de la saison régulière (N1H, N1D, N2, N2D, N3) | 20 | Par équipe | |
| 7.4.7 | 4ème de championnat de France / 3ème de Coupe de France | 15 | Par équipe | Mêmes compétitions qu'en 7.4.3. |
| 7.4.8 | 5ème de championnat de France / 4ème de Coupe de France | 12 | Par équipe | Mêmes compétitions qu'en 7.4.3. |
| 7.4.9 | 6ème de championnat de France / 5ème de Coupe de France | 10 | Par équipe | Mêmes compétitions qu'en 7.4.3. |
| 7.4.10 | 7ème de championnat de France | 8 | Par équipe | Championnats de 7.4.1. |
| 7.4.11 | 8ème de championnat de France | 6 | Par équipe | Championnats de 7.4.1. |

## 11. Hors périmètre (pour l'instant)

- **Page publique app3** (classement publié, détail par club, historique) : après validation du calcul sur une
  saison réelle ; spec à écrire dans [public/](public/README.md).
- **Rétributions** (même page de règles non officielles) : non traitées ici.
- Saisons 2017 → 2025 : ni import ni recalcul ; elles restent dans le classeur (barèmes et données de l'époque non
  reproductibles, notamment les clubs des licenciés).

## 12. Questions

Toutes tranchées le 16/11/2026.

| # | Question | Décision |
|---|---|---|
| Q-1 | Qui calcule, valide, publie ? | **Profil 1 uniquement** |
| Q-2 | Bénéficiaire des points 7.4 (I-7) | **Règlement appliqué** : chaque club d'origine des joueurs, sélections comprises |
| Q-3 | « Licencié dans une équipe » (I-4) | **Joueur ayant disputé au moins un match**, entraîneurs exclus |
| Q-4 | Unité 7.3 (I-16) | **Une fois** par licencié et par rubrique |
| Q-5 | Arbitres 7.3.5 → 7.3.7 (I-18) | **Licenciés de la saison**, selon qualification et niveau, **sans condition d'arbitrage effectif** (corrigé) |
| Q-6 | Égalité de points (I-21) | **Même rang** |
| Q-8 | Première saison / historique | **2026** en parallèle du classeur ; **pas d'import** de 2017 → 2025 |
| Q-7 | Activité des OTM / JO | **Sans objet** : pas de condition d'activité (Q-5) |
| Q-9 | Périmètre de l'activité d'arbitrage | **Sans objet** (Q-5) ; seul 7.3.3 exige d'avoir officié en compétition nationale |
| Q-10 | Arbitre interrégional | **Sans objet** : il n'y en a pas en kayak-polo |
| Q-11 | Autres points du § 10.1 | **Propositions retenues** ; périmètre national = codes `N…` / `CF…` (I-15) ; cumul 7.3 confirmé (I-17) |

## 13. Critères d'acceptation

**Barème**

- **CNC-01** — Étant donné une saison 2027 sans barème, quand on copie le barème 2026, alors toutes les rubriques,
  points, paramètres et catégories sont dupliqués pour 2027, et le barème 2026 est inchangé.
- **CNC-02** — Étant donné une rubrique dont on change les points de 15 à 12 et un nouveau calcul, alors les lignes
  de la rubrique valent 12 par unité, sans modification de code.
- **CNC-03** — Étant donné une rubrique automatique dont une catégorie n'a aucun code de compétition, alors le
  calcul est refusé avec le nom de la catégorie en cause.

**7.1 Participation**

- **CNC-04** — Étant donné une équipe de club engagée en `N15A`, `N15B` et `N15` (catégorie U15), quand on calcule
  7.1.1, alors le club reçoit **une** ligne de 20 pts pour cette équipe.
- **CNC-05** — Étant donné deux équipes du même club en U18, alors le club reçoit deux lignes 7.1.1.
- **CNC-06** — Étant donné une équipe de sélection CR en U18 comptant des joueurs de 3 clubs, alors aucune ligne
  7.1.1 et une ligne 7.1.2 par club (15 pts chacun).
- **CNC-07** — Étant donné une équipe de club en N1D dont 2 joueurs sont licenciés dans un autre club, alors le club
  de l'équipe reçoit 7.1.1 (20) **et** 7.1.2 (15), et l'autre club 7.1.2 (15) une seule fois.
- **CNC-08** — Étant donné un entraîneur (`Capitaine = 'E'`) seul licencié de son club dans une équipe, alors son
  club ne reçoit pas 7.1.2.
- **CNC-09** — Étant donné un joueur inscrit sur la composition mais absent de toute feuille de match validée, alors
  il ne rapporte pas 7.1.2 (paramètre par défaut) ; avec `présence = composition`, il rapporte.
- **CNC-10** — Étant donné une entente déclarée entre deux clubs pour une équipe N1D, alors chacun reçoit 7.1.1.
- **CNC-11** — Étant donné un licencié étranger (`Matric >= 2000000`) dans une équipe, alors il ne rapporte rien.

**7.2 Organisation**

- **CNC-12** — Étant donné un club organisateur, le même week-end au même lieu, de journées N1H et N1D, alors il
  reçoit une ligne 7.2.4 (20) et non deux lignes 7.2.6.
- **CNC-13** — Étant donné un club organisateur des play-off H et D le même week-end, alors une ligne 7.2.2 (45),
  sans ligne 7.2.4.
- **CNC-14a** — Étant donné une journée d'une compétition `OPEND` (niveau `NAT`) organisée par un club, alors aucune
  ligne 7.2 ; une journée `N2H` organisée par ce club donne une ligne.
- **CNC-14** — Étant donné une journée nationale dont `Code_organisateur` est vide ou un code de CD, alors aucune
  ligne et la journée apparaît dans les alertes.

**7.3 Vie fédérale**

- **CNC-15** — Étant donné un délégué présent sur 4 journées nationales, alors son club reçoit **une** ligne 7.3.1.
- **CNC-16** — Étant donné un nom de délégué non rapproché d'un licencié, alors il apparaît dans les alertes ; après
  rapprochement manuel, le recalcul attribue la ligne, et le rapprochement est réutilisé la saison suivante.
- **CNC-17** — Étant donné un licencié RC de 3 compétitions nationales (`kp_rc`), alors une ligne 7.3.2.
- **CNC-18** — Étant donné un arbitre `Int` sans aucun match arbitré en compétition nationale de la saison, alors
  pas de ligne 7.3.3 ; avec un match, une ligne.
- **CNC-19** — Étant donné un arbitre `Nat`/`A` dont la licence n'est pas renouvelée pour la saison, alors pas de
  ligne 7.3.5, même s'il a arbitré.
- **CNC-19b** — Étant donné un arbitre `Nat`/`B` licencié pour la saison sans aucun match arbitré dans la saison,
  alors une ligne 7.3.6 ; de même pour un `OTM` ou un `JO` licencié sans activité (ligne 7.3.7).
- **CNC-19c** — Étant donné un arbitre `Int` qui a officié en compétition nationale, alors une ligne 7.3.3 et
  aucune ligne 7.3.5.
- **CNC-20** — Étant donné un licencié saisi en 7.3.4 qui est aussi RC, alors la saisie est refusée (exclusion de
  l'annexe) avec un message.

**7.4 Résultats**

- **CNC-21** — Étant donné une équipe 1re de la saison régulière N1H puis championne des play-off, alors son club
  reçoit 7.4.2 (35) et 7.4.1 (40).
- **CNC-22** — Étant donné une équipe classée 2e de la Coupe de France CFH, alors 7.4.5 (25).
- **CNC-23** — Étant donné une compétition de classement final non publiée, alors le calcul de 7.4 est bloqué pour
  sa catégorie avec une alerte.
- **CNC-24** — Étant donné deux équipes classées 5e ex æquo d'un championnat, alors chacune reçoit 7.4.8.
- **CNC-25** — Étant donné une sélection CD championne U18 dont les joueurs ayant disputé au moins un match viennent
  de 4 clubs, alors 4 lignes 7.4.1 (40 pts chacune) ; un joueur de la composition n'ayant joué aucun match ne fait
  pas entrer son club.
- **CNC-25b** — Étant donné une équipe de club N1H championne des play-off dont 3 joueurs viennent de 2 autres clubs,
  alors le club de l'équipe et les 2 autres clubs reçoivent chacun 7.4.1 une seule fois.

**2027** (§ 1.2)

- **CNC-33** — Étant donné une rubrique 7.1.2 avec `teams = selections`, une équipe de club N1D et une équipe de club
  étranger, une sélection CD U15 et une sélection CR U18 dont les joueurs viennent de plusieurs clubs, alors seules
  les sélections rapportent : une ligne par (sélection, club des joueurs ayant joué), rien pour le club d'un
  entraîneur seul ou d'un joueur n'ayant pas joué.
- **CNC-34** — Étant donné un arbitre `Nat`/`A` licencié pour 2027 sans aucun match validé arbitré en compétition
  nationale, alors ni ligne 7.3.5 ni ligne 7.3.7 ; avec un match (principal ou secondaire), une ligne 7.3.5
  (`min_national_games = 1`, couvert par CNC-18 sur le moteur).
- **CNC-35** — Étant donné une sélection CR championne U18 en 2027, alors aucune ligne 7.4 ; une équipe bi-club
  championne des play-off donne 40 pts à chacun de ses deux clubs (`beneficiary = team_club`, couvert par le moteur).
- **CNC-36** — Étant donné la migration 2027 sur une base sans saison 2027, alors le barème 2027 (§ 4.5) est créé en
  brouillon ; rejouée, ou sur une base où la saison 2027 a été créée dans l'admin, elle ne modifie rien.

**Revue (2026-12-21)**

- **CNC-37** — Étant donné des alertes « équipes de sélection » émises par la rubrique 7.1.1, alors l'onglet Alertes
  les regroupe sous un titre qui nomme la rubrique (« 7.1.1 Équipe N1D, U15… — Équipes de sélection CD / CR : aucun
  point au titre de l'équipe (7) ») ; les alertes de deux rubriques différentes forment deux groupes. Une alerte sans
  rubrique (entente non déclarée, délégué, saison…) garde un titre sans rubrique.
- **CNC-38** — Étant donné une ligne de détail au titre d'une équipe (7.1.1, 7.1.2, 7.4), alors le justificatif
  affiche un lien vers la composition de l'équipe (`/presence/team/{id}`) pour chacun de ses engagements de la saison
  dans les compétitions de la catégorie (ex. N18 et N18A), libellé du code de la compétition. Une ligne qui ne vient
  pas d'une équipe (licencié, événement, saisie, ajustement) n'a pas de lien.

**Saisies, cycle de vie, publication**

- **CNC-26** — Étant donné un ajustement de −10 pts sans motif, alors il est refusé ; avec motif, il apparaît dans le
  détail avec auteur et date et le total du club baisse de 10.
- **CNC-27** — Étant donné un recalcul, alors les lignes `auto` sont remplacées et les lignes `manuel` /
  `ajustement` conservées.
- **CNC-28** — Étant donné une saison `Publiée`, alors calcul, saisie et ajustement sont refusés tant qu'elle n'est
  pas repassée en brouillon (profil 1).
- **CNC-28b** — Étant donné un utilisateur de profil 2 ou plus, alors la page et les endpoints du classement national
  des clubs lui sont refusés (403).
- **CNC-29** — Étant donné deux clubs à 96 pts aux rangs 24-25, alors ils sont tous deux 24e et le suivant 26e.
- **CNC-30** — Le PDF public liste les N premiers rangs (N = 40 par défaut), le rang en première colonne, puis club,
  numéro, département, région (lus via `kp_cd` / `kp_cr`) et points ; en texte compact, les 40 rangs tiennent sur
  2 pages au plus ; le PDF de travail contient toutes les rubriques, le barème et les
  notes d'interprétation.
- **CNC-31** — Pour tout club, la somme des lignes de détail est égale au total affiché.
- **CNC-32** — Étant donné le barème 2026 et les données 2026, le calcul KPI et le classeur 2026 (tenu en parallèle)
  donnent les mêmes totaux aux écarts près **listés et expliqués** (décisions du 16/11/2026 qui changent la
  pratique : 7.4 aux clubs des joueurs, joueurs ayant joué), écarts relus avant publication.

## 14. Implémentation (16/11/2026)

| Brique | Emplacement |
|---|---|
| Migration (tables `kp_club_ranking_*`, barème 2026 pré-rempli) | [`SQL/migrations/2026-11-16_club_ranking.sql`](../../SQL/migrations/2026-11-16_club_ranking.sql), chargée aussi par les fixtures de test (`make api2_test_fixtures`, CI) |
| Modèle et moteur (types de calcul, § 3.3) | `sources/api2/src/ClubRanking/` : `Model/`, `Data/`, `Calculator/` (un calculateur par type), `ClubRankingEngine`, `Standings` |
| Données KPI de la saison (§ 6) | `ClubRanking/SeasonDataLoader.php` |
| Cycle de vie (§ 8) | `ClubRanking/ClubRankingService.php`, `ClubRankingRepository.php` |
| Endpoints `/admin/club-ranking/*` (profil 1) | `src/Controller/AdminClubRankingController.php` |
| PDF `club-ranking` (`view=public` top N de la dernière publication, `view=work` détail + barème) | `src/Pdf/Document/ClubRankingDocument.php` |
| Page app4 « Classement des clubs » (menu Opérations, profil 1) | `sources/app4/pages/club-ranking/index.vue`, `utils/clubRanking.ts` |
| Tests | api2 `tests/Unit/ClubRanking/` (critères CNC-02 à CNC-31 sur le moteur), `tests/Integration/ClubRankingEndpointsTest.php` ; app4 `tests/unit/clubRanking.spec.ts` |

Choix d'implémentation à connaître :

- **Catégories 2026 pré-remplies à vérifier** avant le premier calcul (onglet Barème) : les codes de compétition
  (`N1F`/`N1D`, `NPOH`/`NPOF`, `N15*`, `CFF`…) sont repris des saisons précédentes ; la page signale les codes
  absents des compétitions de la saison. N1H et N1D couvrent aussi leurs play-off (une équipe ne compte qu'une fois
  en 7.1) ; les catégories `PO_H` / `PO_D` ne servent qu'au classement final 7.4.
- **Classement « publié et verrouillé »** (§ 5.6) : `kp_competition.Publication = 'O'` avec une date de publication du
  calcul, et `Verrou = 'O'`.
- **Événement** (§ 5.7) : journées du même organisateur, au même lieu, à des dates qui se chevauchent ou se suivent
  (samedi + dimanche). `kp_evenement` n'est pas utilisé.
- Les saisies manuelles et les rapprochements de noms ne produisent leurs lignes qu'au **calcul suivant** (bandeau
  « relancez le calcul ») ; les **ajustements** comptent tout de suite.

Mise en production : `make db_migrate file=SQL/migrations/2026-11-16_club_ranking.sql`, `make api2_restart`, build
d'app4 ; puis, profil 1 : vérifier les catégories 2026, calculer, traiter les alertes, saisir 7.1.4, 7.2.5, 7.3.4.

### 14.1 Saison 2027 (14/12/2026)

| Brique | Emplacement |
|---|---|
| Paramètre `teams: selections` de `LICENSEE_IN_TEAM` (7.1.2) ; drapeau `selection` des structures (sélection CD / CR, distincte d'un club étranger) | `Calculator/LicenseeInTeamCalculator.php`, `Data/Club.php`, `Data/SeasonData::isSelection()`, `SeasonDataLoader` |
| Barème 2027 pré-rempli (§ 4.5) | `sources/api2/migrations/Version20261214100000.php` |
| Test | `tests/Unit/ClubRanking/ParticipationCalculatorsTest::testCnc33…` |

Mise en place : `make api2_migrations_migrate`, `make api2_restart` ; puis, profil 1, onglet Barème 2027 : remplacer
le libellé de 7.1.2 si la rédaction validée diffère, vérifier les codes U13 et CF mixte une fois les compétitions
2027 créées. Une saison 2027 déjà créée par copie de 2026 n'est pas modifiée par la migration : appliquer alors le § 4.5 à la
main dans l'onglet Barème.
