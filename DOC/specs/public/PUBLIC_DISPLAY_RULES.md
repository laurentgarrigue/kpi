# Règles d'affichage public des compétitions

**Phase** : transverse — **Statut** : ✅ Validée (06/12/2026) — 🛠 Implémentée (06/12/2026), à déployer — **Surfaces** : site public (app3),
application bord de terrain (app2), documents publics — **Catalogue** : `public-display`
([FEATURE_RULES_CATALOG_PDF.md](../FEATURE_RULES_CATALOG_PDF.md))

Cette spec est la **référence unique** pour décider où et comment une compétition, une journée ou un événement
apparaît en public. Les specs de page ([PAGE_HOME.md](PAGE_HOME.md), [PAGE_CALENDAR.md](PAGE_CALENDAR.md),
[PAGE_COMPETITION.md](PAGE_COMPETITION.md), [PAGE_EVENT_GROUP.md](PAGE_EVENT_GROUP.md),
[API_PUBLIC_TRANSVERSE.md](API_PUBLIC_TRANSVERSE.md)) décrivent la mise en page et renvoient ici pour ces règles. En
cas d'écart, cette spec l'emporte et la spec de page est corrigée.

## 1. Objectif

Fixer, par profil de compétition, ce que le public voit : cartes de l'accueil, calendrier, abonnements ICS, onglets
de la page compétition, liens « Suivre en direct », présence dans l'application bord de terrain. Les règles sont
codées **une seule fois** dans api2 ([ADR 0004](../../developer/reference/adr/0004-regles-metier-en-catalogues-api2.md))
et figurent dans l'état PDF des règles métier.

## 2. Vocabulaire

| Terme | Donnée | Valeurs |
|---|---|---|
| Section | `kp_groupe.section` | 1 internationales, 2 nationales, 3 régionales, 4 tournois internationaux, 5 continents, **100 Divers**, **999 Privé** (nouvelle, § 5.1) |
| Groupe | `kp_competition.Code_ref` → `kp_groupe.Groupe` | ex. `N2H`, `F` (Formation), `M` (Modèle) |
| Type | `kp_competition.Code_typeclt` | **CHPT** championnat par journées, **CP** tournoi à phases, **MULTI** classement agrégé sans match |
| Événement publié (site) | `kp_evenement.Publication = 'O'` | visible sur le site |
| Événement de l'application | `kp_evenement.app = 'O'` | visible dans l'application bord de terrain |

Une compétition, une journée ou un match n'est public que s'il est publié (`Publication = 'O'`) ; les journées de
type pause sont toujours exclues. Ces filtres existants s'appliquent avant les règles ci-dessous.

## 3. Profil d'affichage (ordre de priorité)

Chaque compétition reçoit **un seul profil**, le premier qui s'applique :

| Priorité | Profil (`display`) | Condition |
|---|---|---|
| 1 | `private` | section 999 (groupe M « Modèle » : modèles, bacs à sable, sauvegardes) |
| 2 | `misc` | section 100 « Divers » (stages, formations, plénières), **quel que soit le type** |
| 3 | `multi` | type MULTI |
| 4 | `phased` | type CP |
| 5 | `championship` | type CHPT |

Pour les rendez-vous (accueil, calendrier), **l'événement passe avant le profil** : une journée rattachée à un
événement retenu pour la surface (site : `Publication`, application : `app`) n'apparaît **que par cet événement**.
Les profils `private` et `multi` font exception : jamais affichés comme rendez-vous, même dans un événement. Une
journée d'une compétition de **type MULTI** est une erreur de saisie : elle est ignorée partout en public, quelle que
soit la section (filtre `SqlFilters::PUBLISHED_GAMEDAYS`).

## 4. Règles par profil

### 4.1 Rendez-vous (accueil, calendrier, ICS)

| Profil | Carte de l'accueil | Lien de la carte | Calendrier | ICS | « Suivre en direct » |
|---|---|---|---|---|---|
| événement | une par événement, à son nom | `/events/{id}` | ses journées, marquées de l'événement | oui | seulement si `app = 'O'` (AFF-12) |
| `misc` | une par journée, au **nom de la journée** (à défaut le titre de la compétition), bouton « Voir les infos » | `/competitions/{saison}/{code}/info` | oui | **oui** | non |
| `championship` | une par journée, au nom de la journée (à défaut le titre de la compétition) | `/competitions/{saison}/{code}` (onglet par défaut, § 4.2) | oui | oui | oui (groupe dans l'application) |
| `phased` | une par groupe, dates et lieu, au **libellé du groupe** (anglais s'il existe) | `/groups/{saison}/{groupe}` | oui | oui | oui (groupe dans l'application) |
| `multi` | jamais | — | jamais | jamais | non |
| `private` | jamais | — | jamais | jamais | non |

### 4.2 Page compétition : onglets

| Profil | Onglets | Onglet par défaut | « Suivre en direct » |
|---|---|---|---|
| `championship` | Infos, Matchs, Terrains, Déroulement, Classement, Stats | Classement si terminée, sinon Matchs | oui |
| `phased` | Infos, Matchs, Terrains, Déroulement, Classement, Stats | Classement si terminée, sinon Matchs | oui |
| `multi` | Infos, Classement | Classement | non |
| `misc` | Infos | Infos | non |
| `private` | page introuvable (404) | — | — |

- **Déroulement** : pour un CP, les phases et tableaux ; pour un CHPT, le classement de chaque journée pris
  isolément.
- **Classement publié** (règle existante, `CompetitionRules::isRankingPublished`) : CHPT dès qu'il a commencé, CP
  seulement une fois terminé, MULTI toujours.
- Un onglet absent du profil n'est ni affiché ni accessible : son URL redirige vers l'onglet par défaut.

### 4.3 Page groupe (`/groups/{saison}/{groupe}`)

- Groupe de la section Divers : pas de « Suivre en direct », pas d'onglets Matchs ni Terrains ; la page liste les
  compétitions du groupe, chacune vers sa page Infos.
- Groupe de la section Privé : page introuvable (404).

### 4.4 Application bord de terrain (app2)

- Listes (groupes, événements, « À venir ») : sections publiques seulement ; ni Divers ni Privé (règle existante
  pour Divers, étendue à Privé).
- Ouverture directe par URL d'un groupe Divers ou Privé : page introuvable.
- Événements : seuls ceux dont `app = 'O'` sont listés.

### 4.5 Autres surfaces

Le profil `private` est absent de **toutes** les surfaces publiques : recherche, historique et palmarès, fiches
équipe et club (compétitions, palmarès, effectifs), classement des clubs, documents PDF publics, abonnements ICS,
plan du site. Une URL directe répond 404. Les profils `misc` et `multi` restent dans la recherche et l'historique,
leur lien suivant l'onglet par défaut du § 4.2.

## 5. Données et catalogue

### 5.1 Section Privé

- Nouvelle section **999 « Privé »** (`GroupSections::PRIVATE`), libellée dans admin2 (liste des sections du
  formulaire de groupe).
- Migration Doctrine idempotente : `UPDATE kp_groupe SET section = 999 WHERE Groupe = 'M' AND section = 100`.
- Le code ne teste jamais la lettre `M` : seul le numéro de section compte. Un futur groupe de travail se rend privé
  en le rangeant dans cette section.

### 5.2 Catalogue `public-display` (api2)

- Classe `final` `src/PublicSite/PublicDisplayRules.php` et enum `DisplayProfile` : profil (`profile(type, section)`),
  onglets (`tabs`) et onglet par défaut (`defaultTab`) par profil, direct (`hasLiveView`), rendez-vous
  (`hasRendezVous`), application (`isInApp`), direct d'un événement (`eventHasLiveView`). La publication du
  classement reste dans `CompetitionRules::isRankingPublished`.
- Filtres SQL communs (`App\PublicResults\SqlFilters`) : `PUBLIC_COMPETITION` (publiée et hors section Privé),
  `PUBLISHED_GAMEDAYS` (sans les journées de MULTI), `outsidePrivateSection()` pour les tables sans alias de
  compétition (classement des clubs).
- Descripteur `PublicDisplayRulesDescriber` (code `public-display`, sans dépendance à la saison) : les tableaux des
  §§ 3 et 4 sont **lus dans la classe**, jamais recopiés, et figurent dans l'état PDF `rules-catalog`
  (admin2 › Opérations › Système › Règles métier). La ligne est ajoutée au § 2 de
  [FEATURE_RULES_CATALOG_PDF.md](../FEATURE_RULES_CATALOG_PDF.md) et au tableau de l'ADR 0004.
- api2 expose le résultat ; les clients ne le recalculent pas :
  - `display`, `tabs`, `default_tab`, `live` dans chaque en-tête de compétition (`GET /competition/{season}/{code}`,
    `GET /group/{season}/{code}/competitions`) ;
  - `group: { code, libelle, libelle_en, misc }` dans `GET /group/{season}/{code}/competitions` (le nom d'un groupe
    Divers, absent de `/groups/{season}`) ;
  - `live` dans `event` de `GET /event/{id}/competitions` et dans les rendez-vous « événement » de `/fixtures/*` ;
  - le champ `misc` des rendez-vous « compétition » de `/fixtures/site` reste calculé en SQL sur la même section.

## 6. Décisions

- **Q-AFF-1** (06/12/2026) — « Suivre en direct » d'un événement dont `app != 'O'` : **masqué** (AFF-12). Le bouton
  était jusque-là toujours affiché sur `/events/{id}`.
- **Q-AFF-2** (06/12/2026) — « Suivre en direct » d'une compétition **terminée** (statut END) : **gardé**
  (consultation des résultats dans l'application).

## 7. Critères d'acceptation

- **AFF-01** — Le profil d'une compétition suit l'ordre du § 3 : section 999 → `private`, section 100 → `misc` (CHPT,
  CP ou MULTI), puis MULTI → `multi`, CP → `phased`, CHPT → `championship` (test unitaire de la table complète).
- **AFF-02** — Accueil : une journée hors événement d'une compétition `misc`, même de type CP, donne une carte au nom
  de la journée, vers `/competitions/{saison}/{code}/info`, avec ICS et sans « Suivre en direct ».
- **AFF-03** — Accueil : une journée `championship` donne une carte au nom de la journée vers
  `/competitions/{saison}/{code}` ; une journée `phased` donne une carte de groupe au libellé du groupe vers
  `/groups/{saison}/{groupe}`.
- **AFF-04** — Une journée rattachée à un événement publié n'apparaît sur l'accueil que par cet événement.
- **AFF-05** — Une compétition de type MULTI n'apparaît ni sur l'accueil, ni dans le calendrier, ni dans un ICS
  (`/competition/{s}/{c}/calendar.ics` et `/gameday/{id}.ics` répondent 404), même si une journée lui est rattachée
  par erreur.
- **AFF-06** — Page compétition : les onglets affichés sont exactement ceux du § 4.2 pour chacun des profils ; l'URL
  d'un onglet absent redirige vers l'onglet par défaut.
- **AFF-07** — Page compétition `misc` ou `multi` : pas de bouton « Suivre en direct ».
- **AFF-08** — Page groupe d'un groupe Divers : ni « Suivre en direct », ni onglets Matchs et Terrains ; chaque
  compétition mène à sa page Infos.
- **AFF-09** — Une compétition ou un groupe `private` répond 404 à toutes les URL publiques (site et endpoints
  publics d'api2) et n'apparaît dans aucune liste : accueil, calendrier, ICS, recherche, historique, équipe, club,
  classement des clubs, PDF publics.
- **AFF-10** — Application bord de terrain : aucun groupe Divers ou Privé n'est listé ni ouvert par URL directe.
- **AFF-11** — La migration range le groupe `M` en section 999 et peut être rejouée sans effet.
- **AFF-12** — Page événement : « Suivre en direct » n'est affiché que si l'événement a `app = 'O'` ; une
  compétition terminée garde le sien (Q-AFF-2).
- **AFF-13** — L'état PDF `rules-catalog` contient le catalogue `public-display`, avec la table des profils et la
  matrice des onglets lues dans `PublicDisplayRules`.

## 8. Implémentation (06/12/2026, branche `feature/public-display-rules`)

| Règle | Où | Tests |
|---|---|---|
| AFF-01 | `PublicDisplayRules::profile` | `tests/Unit/PublicSite/PublicDisplayRulesTest.php` |
| AFF-02/03/04 | `PublicSiteRepository` (rendez-vous), app3 `utils/fixtures.ts` | `PublicSiteEndpointsTest` (api10), app3 `fixtures.spec.ts` |
| AFF-05 | `SqlFilters::PUBLISHED_GAMEDAYS`, `PublicSiteController::competitionIcs` | `PublicSiteEndpointsTest::testAff05…` (journée 9282 de RMU) |
| AFF-06/07 | en-tête de compétition (api2), app3 `pages/competitions/[season]/[code].vue`, `index.vue`, `ResultsCompetitionHeader` | `PublicCompetitionEndpointsTest::testAff06…`, app3 `display-rules.spec.ts` |
| AFF-08 | `GET /group/{s}/{c}/competitions` (`group`), app3 `pages/groups/[season]/[code].vue` | `PublicCompetitionEndpointsTest::testAff08…`, app3 `display-rules.spec.ts` |
| AFF-09 | `SqlFilters::PUBLIC_COMPETITION` (toutes les requêtes publiques), `SeasonDataLoader` (classement des clubs) | `PublicPrivateSectionTest`, `ClubRankingPrivateSectionTest` |
| AFF-10 | `GroupController` (vues de groupe de l'application : 404 hors sections publiques) | `PublicCompetitionEndpointsTest::testAff10…` |
| AFF-11 | migration `Version20261206200000`, section « Privé » dans admin2 | `AdminGroupsTest::testAff11…` |
| AFF-12 | `live` des événements (api2), app3 `ResultsScopeHeader`, `HomeNext` | `PublicCompetitionEndpointsTest::testAff12…`, `PublicSiteEndpointsTest` (api10), app3 `display-rules.spec.ts` |
| AFF-13 | `PublicDisplayRulesDescriber` | `RuleCatalogDescribersTest::testAff13…`, `RulesCatalogPdfTest` (RCAT-01) |
