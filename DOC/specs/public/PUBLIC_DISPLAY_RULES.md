# Règles d'affichage public des compétitions

**Phase** : transverse — **Statut** : ✅ Validée (06/12/2026, § 6 à confirmer) — **Surfaces** : site public (app3),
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
Les profils `private` et `multi` font exception : jamais affichés comme rendez-vous, même dans un événement.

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

- Classe `final` `src/PublicSite/PublicDisplayRules.php` : profil (`display(type, section)`), onglets et onglet par
  défaut par profil, présence par surface (accueil, calendrier, ICS, « Suivre en direct », application). Elle
  reprend `isRankingPublished` par délégation, sans copie.
- Descripteur `PublicDisplayRulesDescriber` (code `public-display`, sans dépendance à la saison) : les tableaux des
  §§ 3 et 4 sont **lus dans la classe**, jamais recopiés, et figurent dans l'état PDF `rules-catalog`
  (admin2 › Opérations › Système › Règles métier). La ligne est ajoutée au § 2 de
  [FEATURE_RULES_CATALOG_PDF.md](../FEATURE_RULES_CATALOG_PDF.md) et au tableau de l'ADR 0004.
- api2 expose le résultat ; les clients ne le recalculent pas : `display` et `tabs` dans le détail d'une compétition
  (`GET /competition/{season}/{code}`), `display` dans les rendez-vous de `/fixtures/*` (le champ `misc` actuel en
  devient une conséquence), `live` (booléen) dans le détail d'un événement.

## 6. Questions ouvertes

- **Q-AFF-1** — « Suivre en direct » d'un événement dont `app != 'O'` : aujourd'hui le bouton est **toujours**
  affiché sur `/events/{id}`, et l'application ouvre l'événement par son identifiant même s'il n'est pas listé.
  Proposé : bouton masqué (AFF-12). À confirmer.
- **Q-AFF-2** — « Suivre en direct » d'une compétition **terminée** (statut END) : il est affiché aujourd'hui (ex.
  N2H 2026 « Terminé »). Le garder (consultation des résultats dans l'application) ou le masquer ?

## 7. Critères d'acceptation

- **AFF-01** — Le profil d'une compétition suit l'ordre du § 3 : section 999 → `private`, section 100 → `misc` (CHPT,
  CP ou MULTI), puis MULTI → `multi`, CP → `phased`, CHPT → `championship` (test unitaire de la table complète).
- **AFF-02** — Accueil : une journée hors événement d'une compétition `misc`, même de type CP, donne une carte au nom
  de la journée, vers `/competitions/{saison}/{code}/info`, avec ICS et sans « Suivre en direct ».
- **AFF-03** — Accueil : une journée `championship` donne une carte au nom de la journée vers
  `/competitions/{saison}/{code}` ; une journée `phased` donne une carte de groupe au libellé du groupe vers
  `/groups/{saison}/{groupe}`.
- **AFF-04** — Une journée rattachée à un événement publié n'apparaît sur l'accueil que par cet événement.
- **AFF-05** — Une compétition `multi` n'apparaît ni sur l'accueil, ni dans le calendrier, ni dans un ICS, même si
  une journée lui est rattachée par erreur.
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
- **AFF-12** — Page événement : « Suivre en direct » n'est affiché que si l'événement a `app = 'O'` (sous réserve de
  Q-AFF-1).
- **AFF-13** — L'état PDF `rules-catalog` contient le catalogue `public-display`, avec la table des profils et la
  matrice des onglets lues dans `PublicDisplayRules`.

## 8. Écarts avec l'existant (à implémenter)

| Règle | Aujourd'hui | Cible |
|---|---|---|
| AFF-02 | ✅ fait le 06/12/2026 (branche `fix/accueil-libelle-journee-chpt`), via `misc` calculé en SQL | profil lu dans le catalogue |
| AFF-05 | les MULTI ne sont pas filtrées | exclues des rendez-vous |
| AFF-06/07 | les six onglets et « Suivre en direct » pour tous les profils | selon § 4.2 |
| AFF-08 | page groupe F avec « Suivre en direct », Matchs, Terrains | selon § 4.3 |
| AFF-09/11 | groupe M en section 100, `MCP` 2027 publiée donc visible | section 999, exclue partout |
| AFF-10 | Divers absent des listes de l'application, ouvert par URL directe | introuvable |
| AFF-12 | bouton toujours affiché | selon Q-AFF-1 |
| AFF-13 | `CompetitionRules` / `PublicSiteRules` sans descripteur | catalogue `public-display` décrit |
