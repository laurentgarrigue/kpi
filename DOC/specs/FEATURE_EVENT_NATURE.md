# Spécification - Nature des événements

> **Statut** : 🚧 lots 1 à 4 implémentés sur `claude/event-nature` (lot 1 le 2026-12-06, lots 2 à 4 le 2026-12-19) ;
> deux points à confirmer par le propriétaire (Q4, Q5).
> **Données** : colonne `kp_evenement.nature` (migration Doctrine). **Règles métier** (ADR-0004), versionnées par
> saison et décrites dans l'état PDF « Règles métier » ([FEATURE_RULES_CATALOG_PDF.md](FEATURE_RULES_CATALOG_PDF.md)) :
> `App\Event\EventNatureRules` (nature) et `App\Designation\AppealJuryRules` (jury d'appel, RG 12.2).
> **Droits** : confirmer ou changer la nature = profils 1–2 (page Événements, `ROLE_ADMIN`) ; lecture = tous les
> écrans qui lisent l'événement.
> **Consommateurs** : composition du jury d'appel (RG 12.2, feuille d'instances), classement national des clubs
> (art. 7.2, [PAGE_CLASSEMENT_NATIONAL_CLUBS.md](PAGE_CLASSEMENT_NATIONAL_CLUBS.md)), relevé des faits pour les
> rétributions (annexe 8, [FEATURE_DESIGNATIONS.md](FEATURE_DESIGNATIONS.md) § 6).

---

## 1. Besoin

KPI devine aujourd'hui à trois endroits, chacun à sa façon, si un événement est une compétition internationale
officielle, une finale ou une journée ordinaire :

- le classement des clubs (7.2) regroupe les journées par organisateur, lieu et dates et en déduit la nature (§ 5.7) ;
  les questions I-13 (« qu'est-ce qu'une finale ? ») et N-4 (internationaux) restent ouvertes, et toute compétition de la
  section International vaut aujourd'hui 7.2.1, tournoi non officiel compris ;
- le relevé des faits (annexe 8) ne sait qu'une journée accueillait une finale que si le bilan de journée le déclare ;
- la feuille d'instances propose toujours un jury de trois membres, alors que le règlement RG 12.2 en prévoit quatre,
  avec une autre composition, aux Championnats de France.

Une **nature**, proposée par KPI et confirmée par un profil 1–2, donne une réponse unique à ces trois questions.

## 2. Décisions

| # | Sujet | Décision |
|---|---|---|
| N1 | Où | Une colonne `nature` sur `kp_evenement` (`VARCHAR(30) NULL`, `NULL` = non confirmée). Les **codes** stables et leurs libellés sont dans `App\Event\EventNature` ; tout ce qui découle du règlement est dans des catalogues de règles métier **versionnés par saison** (ADR-0004, N9). app4 les reçoit par l'API et ne les réimplémente pas. |
| N2 | Valeurs | Voir § 3 : elles reprennent les rubriques 7.2, plus le tournoi international non officiel, la finale de Coupe de France et « autre ». |
| N3 | Proposition | Sans nature confirmée, KPI en **propose** une d'après les compétitions des journées de l'événement (§ 4). La proposition n'est pas enregistrée : elle est recalculée à chaque lecture. |
| N4 | Confirmation | Un profil 1–2 confirme la proposition ou choisit une autre valeur dans la page Événements ; il peut revenir à « non confirmée ». |
| N5 | Nature effective | La nature confirmée, sinon la proposée. Une journée prend la nature effective de son événement ; rattachée à plusieurs événements, celle qui vient en premier dans l'ordre du § 3. Toutes les journées ne sont pas rattachées à un événement (les journées simples notamment) : **sans événement, une journée de compétition nationale est `DAY_SINGLE` par défaut** (2026-12-19) ; plus précisément, elle reçoit la proposition du § 4 appliquée à sa seule compétition (`DAY_SINGLE` pour une journée ordinaire, `OTHER` hors périmètre national). Règle `EventNatureRules::ofGameday`. |
| N6 | Championnats de France (RG 12.2) | Deux finales seulement reçoivent le jury des Championnats de France (2026-12-19) : la **finale des Championnats de France** (`FRENCH_CHAMPIONSHIP`, généralement début juillet : playoffs, finales U15 et U18…) et la **finale de Coupe de France** (`CUP_FINAL`, plusieurs divisions : H, D, U15, peut-être U13 en 2027). Les autres finales de championnat national (`FINAL_MULTI`, `FINAL_SINGLE`) gardent le jury de leur niveau (N7). Liste `frenchChampionships` de `EventNatureRules`. |
| N7 | Niveau du jury hors Championnats de France | Déduit de la compétition de la journée (2026-12-06) : nationale (`N…`, `CF…`) = jury national et interrégional ; sinon régional. |
| N8 | Tournoi international | Un tournoi international non officiel est une nature à part ; il ne rapporte pas de points en 7.2.1 (2026-12-06). |
| N9 | Évolutions du règlement | Une saison peut changer l'ordre de priorité, la proposition (préfixe `CF` de la Coupe de France), les natures qui valent un Championnat de France, la rubrique 7.2 de chaque nature (`EventNatureRules`) ou la composition du jury d'appel (`AppealJuryRules`) : on ajoute une **version qui commence à cette saison**, les saisons antérieures gardent la leur (même modèle que `FairPlayRules`). Le périmètre national et les compétitions finales des catégories restent ceux de l'échelle du classement des clubs de la saison (`kp_club_ranking_category`). La saison d'un événement est la plus récente de ses journées. Demande du 2026-12-06. |
| N10 | Finale des Championnats de France | Elle accueille au moins les playoffs (`NPOH`, `NPOF` ou `NPOD`), depuis plusieurs années et au moins jusqu'en 2027 (2026-12-19) : un événement dont une journée est d'une de ces compétitions est proposé `FRENCH_CHAMPIONSHIP`. La liste est `frenchChampionshipCompetitions` de `EventNatureRules`, à changer par une nouvelle version si les playoffs changent de code. |

## 3. Valeurs

Dans l'ordre de priorité (N5) :

Version 1 (toutes les saisons) :

| Code | Libellé | Classement 7.2 | Jury d'appel |
|---|---|---|---|
| `INTERNATIONAL_OFFICIAL` | Compétition internationale officielle (ECA Cup, Championnats d'Europe ou du Monde) | 7.2.1 | selon le niveau (N7) |
| `FRENCH_CHAMPIONSHIP` | Finale des Championnats de France (playoffs, finales U15, U18…) | 7.2.2 | Championnats de France |
| `CUP_FINAL` | Finale de Coupe de France (une ou plusieurs divisions) | 7.2.2 | Championnats de France |
| `FINAL_MULTI` | Finale de championnats nationaux (plusieurs divisions ou catégories) | 7.2.2 | selon le niveau (N7) |
| `FINAL_SINGLE` | Finale de championnat national (une division ou catégorie) | 7.2.3 | selon le niveau (N7) |
| `DAY_MULTI` | Journée multiple de compétitions nationales | 7.2.4 | selon le niveau (N7) |
| `DAY_SINGLE` | Journée simple de compétition nationale | 7.2.6 | selon le niveau (N7) |
| `INTERNATIONAL_OTHER` | Tournoi international non officiel | aucun point | selon le niveau (N7) |
| `OTHER` | Autre (régional, tournoi, divers) | aucun point | selon le niveau (N7) |

Libellés anglais dans le catalogue.

## 4. Proposition (N3)

Mêmes règles que le classement des clubs (§ 5.7), sur les journées de l'événement et les catégories de la saison
(`kp_club_ranking_category`, compétition finale de chaque catégorie) :

1. une compétition de la section « International » (`kp_groupe.section = 1` du groupe de la compétition, comme le
   classement ; pas le niveau `INT`, que portent aussi des tournois) → `INTERNATIONAL_OFFICIAL` ;
2. sinon, une compétition des playoffs (`NPOH`, `NPOF`, `NPOD`) → `FRENCH_CHAMPIONSHIP` (N10) ;
3. sinon, les compétitions finales de catégories : toutes de Coupe de France (code de catégorie `CF…`) → `CUP_FINAL` ;
   sinon deux catégories ou plus → `FINAL_MULTI` ; une seule → `FINAL_SINGLE` ;
4. sinon, les compétitions nationales (`N…`, `CF…`) : deux catégories ou plus → `DAY_MULTI` ; une → `DAY_SINGLE` ;
5. sinon `OTHER`. Un événement sans journée n'a pas de proposition.

## 5. Critères d'acceptation

Les tests portent le code du critère dans leur nom.

**Lot 1 — donnée, proposition, page Événements**

- **NAT-01** — Étant donné le catalogue, alors chaque nature a un code, un libellé français et anglais et son ordre de
  priorité ; `GET /admin/events/natures` le rend.
- **NAT-02** — Étant donné un événement dont une journée est d'une compétition de la section International, alors la nature proposée est
  `INTERNATIONAL_OFFICIAL`.
- **NAT-03** — Étant donné un événement sans playoffs dont les journées sont les finales de deux catégories, alors
  `FINAL_MULTI` ; d'une seule, `FINAL_SINGLE` ; de catégories toutes `CF…` (une ou plusieurs),
  `CUP_FINAL` ; de catégories `CF…` et d'autres, `FINAL_MULTI`.
- **NAT-04** — Étant donné un événement de journées nationales de deux catégories, alors `DAY_MULTI` ; d'une seule,
  `DAY_SINGLE` ; sans compétition nationale, `OTHER` ; sans journée, aucune proposition.
- **NAT-05** — `GET /admin/events` et `GET /admin/events/{id}` rendent `nature` (confirmée ou `null`),
  `proposedNature` et `effectiveNature`.
- **NAT-06** — Étant donné un profil 1–2, quand il enregistre une nature du catalogue sur un événement
  (`PUT /admin/events/{id}` avec `nature`), alors elle est confirmée et journalisée ; `null` la retire ; une valeur
  hors catalogue → `400` ; un profil 3 et plus → `403` (droit de la page).
- **NAT-07** — app4, page Événements : une colonne « Nature » affiche la nature effective, en italique avec la mention
  « proposée » tant qu'elle n'est pas confirmée ; le formulaire de modification offre « Non confirmée (proposée : …) »,
  qui laisse la proposition s'appliquer, puis la liste du catalogue. Enregistrer l'événement sans toucher à la nature
  ne la confirme pas.
- **NAT-12** — Les règles de la nature (`EventNatureRules`) et la composition du jury d'appel (`AppealJuryRules`) sont
  des catalogues versionnés par saison (`forSeason`) ; chacun a son descripteur (`event-natures`, `appeal-jury`) dans
  l'état PDF « Règles métier ».
- **NAT-13** — Étant donné une journée rattachée à des événements, alors elle prend la première de leurs natures
  effectives dans l'ordre du § 3 ; sans événement, une journée de compétition nationale ordinaire est `DAY_SINGLE`,
  une journée hors périmètre national `OTHER` (`EventNatureRules::ofGameday`).
- **NAT-14** — Étant donné un événement dont une journée est d'une compétition des playoffs (`NPOH`, `NPOF` ou `NPOD`),
  alors la nature proposée est `FRENCH_CHAMPIONSHIP`, sauf compétition de la section International (NAT-02).

**Lot 2 — jury d'appel (après la feuille d'instances modifiable, INST-01 à 05)**

La composition vient de `AppealJuryRules::forSeason(saison)` ; le catalogue et ses tests sont livrés avec le lot 1
(NAT-12), son branchement sur la feuille d'instances au lot 2.

- **NAT-08** — Étant donné une journée dont la nature (NAT-13) est `FRENCH_CHAMPIONSHIP` ou `CUP_FINAL` (N6), alors la composition
  proposée du jury (INST-02) a quatre lignes : membre du Bureau exécutif ou son représentant (président du jury, voix
  double en cas de blocage), président du comité régional d'accueil ou son représentant, membre du Conseil fédéral
  ou son représentant nommé par le président du Conseil fédéral, président de la Commission nationale d'activité ou
  son représentant ; les noms viennent des Désignations `JURY_APPEL` dans l'ordre, puis restent vides.
- **NAT-09** — Sinon (autres finales nationales comprises), trois lignes : président de la Commission nationale d'activité (niveau national et
  interrégional) ou régionale de l'activité (niveau régional, N7) ou son représentant, président du jury ; responsable
  de l'organisation ou son représentant, non compétiteur (R1) ; représentant des chefs d'équipe, entraîneurs ou
  compétiteurs. *Implémenté avec, en plus, la 4ᵉ ligne d'INST-02 (premier `JURY_APPEL`) tant que Q4 n'est pas
  tranchée.*

**Lot 3 — classement national des clubs (7.2)**

- **NAT-10** — Étant donné un événement organisé (§ 5.7) dont une journée appartient à un événement KPI de nature
  confirmée, alors il prend cette nature ; `INTERNATIONAL_OTHER` et `OTHER` ne rapportent pas de point ;
  `FRENCH_CHAMPIONSHIP` et `CUP_FINAL` valent 7.2.2. Sans nature confirmée, la règle actuelle s'applique (les alertes « à vérifier » restent).
  Plusieurs natures confirmées dans un même événement organisé : la première dans l'ordre de priorité (NAT-05).

**Lot 4 — relevé des faits (annexe 8)**

- **NAT-11** — Étant donné une journée dont la nature est une finale (`FRENCH_CHAMPIONSHIP`, `CUP_FINAL`, `FINAL_MULTI`,
  `FINAL_SINGLE`),
  alors le fait « finale accueillie » est relevé sans attendre le bilan ; la case « finale » du bilan est
  pré-cochée et la réponse du bilan, si elle est donnée, l'emporte. *La pré-coche est la version 2 du bilan de journée
  (RAP-02 : un formulaire publié ne change pas) ; hors finale, la case n'est pas pré-remplie (ni cochée, ni décochée),
  pour que la nature reste prise en compte tant que le délégué n'a pas répondu.*

## 6. Questions ouvertes

- ~~Q1~~ — Tranchée le 2026-12-19 : la finale de Coupe de France reçoit le jury des Championnats de France et vaut
  7.2.2 (N6).
- ~~Q2~~ — Tranchée le 2026-12-19 : pas de rattachement systématique ; une journée nationale sans événement est
  `DAY_SINGLE` par défaut (N5). Le classement (lot 3) garde son regroupement propre pour elles.
- ~~Q3~~ — Tranchée le 2026-12-19 : l'événement qui accueille les playoffs (`NPOH`, `NPOF`, `NPOD`) est la finale des
  Championnats de France (N10).
- **Q4** — *À confirmer.* INST-02 (feuille d'instances validée, #471) ajoute une 4ᵉ ligne (premier `JURY_APPEL`) à
  tous les niveaux ; NAT-09 n'en prévoit que trois hors Championnats de France. Implémenté : 4ᵉ ligne gardée.
- **Q5** — *À confirmer.* La finale de Coupe de France vaut 7.2.2 (Q1), mais le texte de l'article 7.2.3 des barèmes
  2026 et 2027 cite « … ou d'une finale de Coupe de France ». Implémenté : 7.2.2 (une ligne de `EventNatureRules` v1).
