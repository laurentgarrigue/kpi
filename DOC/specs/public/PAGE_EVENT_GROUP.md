# Vues agrégées « événement » et « groupe »

**Phase** : 2 — **Statut** : ✅ Validée (08/10/2026, retours intégrés) — 🚀 Livrée (beta)
**Routes** : `/events` (liste, § 2.2) ;
- `/events/{id}` → `/events/{id}/{tab}`, `tab` ∈ `competitions` · `info` · `games` · `pitches` · `progress` · `ranking` · `stats` (+ `/en/…`)
- `/groups/{season}/{code}` → `/groups/{season}/{code}/{tab}`, mêmes onglets (+ `/en/…`)

**Remplace** : `kpmatchs.php` / `kpterrains.php` en mode `event=E` ou `Compet=*&Group=G` (choix « Tous »)


> **Règles d'affichage public** (profils Divers, MULTI, CP, CHPT, Privé ; onglets ; « Suivre en direct ») :
> [PUBLIC_DISPLAY_RULES.md](PUBLIC_DISPLAY_RULES.md), qui l'emporte en cas d'écart.

## 1. Objectif

Voir **tous les matchs** d'un événement (un tournoi réunissant plusieurs compétitions sur un même lieu) ou
d'un groupe de compétitions (par exemple toutes les poules d'une Nationale), et rejoindre la page de chaque
compétition. Les deux vues ne diffèrent que par leur **portée** (cf. `ResultsScope`, API_PUBLIC_RESULTS.md § 3) :
une seule implémentation de page, paramétrée.

## 2. Structure commune

```
Fil d'Ariane : Accueil › {événement}            (vue événement)
               Accueil › Compétitions {saison} › {groupe}   (vue groupe)
┌─────────────────────────────────────────────────────────────┐
│ [logo]  {libellé}   {lieu} · {dates}                         │  en-tête (ScopeHeader)
│ [Suivre en direct]  (bouton)                                  │
├─────────────────────────────────────────────────────────────┤
│ Compétitions : [Toutes] [N1H Poule A] [N1H Poule B] …        │  puces (ScopeCompetitions)
├─────────────────────────────────────────────────────────────┤
│ Matchs | Terrains                                            │  onglets (ResultsTabs, réutilisé)
├─────────────────────────────────────────────────────────────┤
│ contenu de l'onglet (composants de PAGE_COMPETITION, colonne « compétition » en plus) │
└─────────────────────────────────────────────────────────────┘
```

- **`/events/{id}`** redirige (302) vers l'onglet **`competitions`** (maquettes du 22/10/2026, § 2.3) ;
  **`/groups/{season}/{code}`** vers l'onglet `games`.
- **En-tête** :
  - événement : `libelle`, `place`, `logo`, dates de `GET /event/{id}/competitions` ;
    « Suivre en direct » → `{app2}/event/{id}` ;
  - groupe : libellé (`libelle_en` sous `/en` s'il existe) issu de `GET /groups/{season}`, saison ;
    « Suivre en direct » → `{app2}/group/{season}/{code}`.
- **Puces des compétitions** : « Toutes » (active sur cette vue), puis une puce par compétition publiée
  (libellé `soustitre2`, sinon `display_title`), dans l'ordre d'api2. Une puce mène à la page de la compétition
  sur le **même onglet** :
  - vue événement : **reste dans l'événement** : `/events/{id}/{tab}?competition={code}` (la vue est filtrée sur
    cette compétition ; la compétition de la puce est marquée courante) ;
  - vue groupe : `/competitions/{season}/{code}/{tab}`.
- **Onglets de la vue groupe** : seulement **Matchs** et **Terrains** (comme le legacy). Mêmes règles que
  PAGE_COMPETITION.md § 2 (liens, `aria-current`, mobile).
- **Onglets de la vue événement** : les six onglets d'une compétition — Infos, Matchs, Terrains, Déroulement,
  Classement, Stats — **sans quitter l'événement** (`/events/{id}/{tab}`). Matchs et Terrains couvrent tout
  l'événement, ou la compétition choisie (`?competition=`). Infos, Déroulement, Classement et Stats exigent une
  compétition : celle du paramètre, sinon **la première de l'événement** ; la puce « Toutes » est alors
  **grisée** (non cliquable, `aria-disabled`) car inapplicable. Les onglets conservent la compétition choisie
  explicitement. Le lien de compétition d'un match (colonne « Compétition ») mène lui aussi à
  `/events/{id}/games?competition={code}`.

### 2.0 Distinguer événement, groupe et compétition

Trois notions que le visiteur confond : un **événement** (lieu + dates, ex. un tournoi), qui réunit des journées de
**compétitions** ; un **groupe** (ex. Nationale 1) qui rassemble des compétitions d'une saison. Les en-têtes les
distinguent par un libellé (« Événement », « Groupe de compétitions », « Compétition ») **et** une couleur : bandeau
marine plein pour l'événement et le groupe (`data-kind`), filet bleu sur fond blanc pour la compétition. « Suivre en
direct » est un bouton rouge (point clignotant, nouvel onglet) dans les trois en-têtes.

*Remplacé par l'onglet Compétitions (§ 2.3, maquettes du 22/10/2026) ; règles conservées :* l'onglet
**Compétitions** liste chaque compétition avec
« {n} journée(s) sur {total} de la compétition » (ou « Toutes les journées »), un lien vers sa vue dans l'événement et
un lien **« Voir la compétition entière »** (`/competitions/{s}/{c}?event={id}`), utile quand l'événement ne
couvre que quelques journées.

**Événement d'un seul groupe** (décision du 13/10/2026). Un événement sert à deux choses : réunir sur un même lieu et
une même période des journées ou phases de compétitions de **groupes différents** (ex. finales des championnats de
France : PlayOff Hommes, PlayOff Dames, finales U18, U15, N3), ou réunir **toutes les compétitions d'un même groupe**
(même lieu, même période). Dans le second cas, l'événement est la meilleure vue du groupe : on y reste.
api2 indique `single_group` (toutes les compétitions publiées de l'événement ont le même groupe) ; alors :

- l'onglet Compétitions n'affiche **pas** « {n} journée(s) sur {total} » ni « Voir la compétition entière » ;
- l'onglet Infos propose l'abonnement et le lien du calendrier **de l'événement** (`/event/{id}/calendar.ics`) au
  lieu de ceux de la compétition sélectionnée ;
- le calendrier du site (PAGE_CALENDAR.md, CAL-11) et les fichiers ICS (`URL` des journées) mènent à l'événement.

Analyse d'impact : règle **calculée** à partir des données existantes (`kp_evenement_journee` → compétitions publiées
→ `Code_ref`), aucune colonne ni table ajoutée ; champs **ajoutés** aux réponses publiques (`group`, `single_group`)
et un nouvel endpoint ICS : app2 (qui n'utilise ni `/event/{id}/competitions` ni le calendrier public) et le legacy
(`kpmatchs.php`, `kpcalendrier.php`, inchangés) ne sont pas touchés. Les autres accès restent identiques : la page
compétition garde son bandeau « fait partie de l'événement », la liste des compétitions et le palmarès mènent
toujours aux compétitions. Cas limite assumé : un événement d'un seul groupe qui ne couvre qu'une partie d'une
compétition (ex. une journée de championnat) n'affiche plus le lien « Voir la compétition entière » ; la compétition
reste accessible depuis la liste des compétitions de la saison et la recherche.

### 2.3 Onglet Compétitions de l'événement (maquettes du 22/10/2026)

Premier onglet de la vue événement (`/events/{id}/competitions`), page d'arrivée de `/events/{id}`. En-tête : bandeau
marine (nom, lieu et dates, **nombre de compétitions** en grand, « Suivre en direct »). Onglets : **Compétitions**,
Infos, Matchs, Terrains, Déroulement, Classement, Stats ; pas de puces sur cet onglet.

Une ligne par compétition, dans l'ordre d'api2 :
- nom (`soustitre2`, sinon `display_title`) en Agency FB, lien vers son onglet Infos dans l'événement ; dessous
  `display_title` et, pour un événement de plusieurs groupes, « {n} journée(s) sur {total} » et « Voir la
  compétition entière » (§ 2.0) ;
- **podium** (médailles 1 à 3, logo, nom, lien vers l'équipe) d'après `GET /competition/{s}/{c}/ranking`, ou « Le
  classement sera publié à la fin de la compétition. » ;
- liens **Matchs** (principal), **Déroulement**, **Classement**, restant dans l'événement (`?competition=`).

Un classement indisponible n'empêche pas l'affichage de la ligne (état « publié à la fin »).

### 2.2 Liste des événements `/events[?year=YYYY]`

Entrée de menu « Événements ». Les événements publiés d'une année (`GET /events/all`, filtre côté app3 sur les
dates) ; année par défaut = l'année courante, sinon la plus récente. Chaque événement mène à `/events/{id}`.

**Maquettes du 22/10/2026** : texte d'introduction « Un événement réunit plusieurs compétitions ou catégories sur
un même lieu, le même week-end ou la même semaine. » ; outils : **liste déroulante de l'année** (`year=`) et
**recherche par nom ou lieu** (`q=`, sans accents ni casse), dans un formulaire GET (appliqué au changement, et à la
saisie avec JavaScript). **Liste par mois** (mois du premier jour, titre en Agency FB, collant sur grand écran), une
ligne par événement : dates courtes (« 3–5 juil. ») en Agency FB, nom, lieu. Les événements **à venir** (dernier jour
≥ aujourd'hui) d'abord, dans l'ordre chronologique, le premier marqué **« Prochain »** (fond pâle et étiquette) ; puis
**« Déjà joués »**, du plus récent au plus ancien. Aucun résultat : « Aucun événement ne correspond. Essayez un autre
nom ou une autre saison. »

### 2.1 Accès à ces pages

L'accès à l'événement doit être **direct** depuis les pages de résultats, sans passer par l'accueil :

| Depuis | Règle | Spec |
|---|---|---|
| Compétitions (groupe choisi) | événement couvrant **toutes** les journées du groupe → encart + bouton « Voir l'événement » ; sinon liste discrète des événements liés | PAGE_COMPETITIONS.md § 2.4, CPL-11 |
| Page d'une compétition | événement couvrant **≥ 75 %** de ses journées (ou `?event=`) → encart + fil d'Ariane ; autres événements listés | PAGE_COMPETITION.md § 2.3, CMP-16 |
| Vue groupe (cette page) | même règle que la page Compétitions, encart sous l'en-tête | GRP-05 |
| Accueil | cartes « Prochains » / « Récents » → `/events/{id}` | PAGE_HOME.md, § 8 ci-dessous |

La vue groupe est atteinte par « Tous les matchs du groupe » (PAGE_COMPETITIONS.md) ; la vue événement depuis
l'accueil et ces encarts. Les règles « couvre » s'appuient sur `events[].share` (API_PUBLIC_RESULTS.md § 5.6).

## 3. Onglets

Les onglets **réutilisent les composants** de PAGE_COMPETITION.md § 3.1 et § 3.2 (liste de matchs, grille des
terrains, filtres, statuts, score provisoire, liens `PAGE_LINKS`, rafraîchissement 60 s), avec deux différences :

1. chaque match affiche sa **compétition** (code court + libellé au survol / texte accessible), lien vers la page
   de la compétition (avec `?event=` en vue événement) ;
2. le filtre `gameday` n'existe pas (les journées sont propres à une compétition) ; les filtres `day` et
   `upcoming` s'appliquent à l'identique.

Ordre des matchs : celui d'api2 (date, heure, terrain), groupés par date.

Lien « Liste des matchs (PDF) » (API_PUBLIC_RESULTS.md D-P2-2) : `PdfListeMatchs.php?idEvenement={id}` pour un
événement, `PdfListeMatchs.php?S={season}&Compet={codes séparés par des virgules}` pour un groupe (`…EN.php` en
anglais).

## 4. Données

| Besoin | Endpoint |
|---|---|
| Événement : en-tête + compétitions | `GET /event/{id}/competitions` *(nouveau)* |
| Événement : matchs | `GET /event/{id}/games` *(existant, app2)* |
| Groupe : libellé | `GET /groups/{season}` *(existant, app2)* |
| Groupe : compétitions, événements liés | `GET /group/{season}/{code}/competitions` *(nouveau ; le classement compact n'est pas affiché ici)* |
| Groupe : matchs | `GET /group/{season}/{code}/games` *(existant, app2)* |

Cache : `routeRules` `cache: { maxAge: 60, swr: true }` sur `/events/**` et `/groups/**`.

## 5. SEO et accessibilité

- Titre : « {onglet} — {libellé} — kayak-polo.info » ; description : « Matchs et résultats de {libellé}. »
- Vue événement : données structurées `SportsEvent` (nom, lieu, dates).
- Puces : `<nav aria-label="Compétitions">`, `aria-current="page"` sur « Toutes ».
- Mêmes exigences de tableaux et de statuts que PAGE_COMPETITION.md § 5.

## 6. Critères d'acceptation

- **EVT-01** — `/events/{id}` redirige (302) vers `/events/{id}/competitions` (préfixe `/en` conservé).
- **EVT-02** — L'en-tête affiche libellé, lieu, dates, logo s'il existe, et le lien app2 `{app2}/event/{id}`.
- **EVT-03** — Une puce par compétition de l'événement, menant à `/events/{id}/{onglet}?competition={c}` (sans quitter l'événement).
- **EVT-06** — Avec `?competition=`, seuls les matchs de cette compétition sont listés (Matchs et Terrains), sa puce est courante, le PDF des matchs est celui de cette compétition ; un code inconnu est ignoré.
- **EVT-07** — La vue événement propose les onglets Infos, Déroulement, Classement et Stats d'une compétition (la première par défaut), « Toutes » grisée sur ces onglets.
- **EVT-04** — Les matchs de toutes les compétitions de l'événement sont listés, chacun avec sa compétition.
- **EVT-05** — Événement inconnu ou sans compétition publiée → page 404 du site.
- **EVT-08** — L'en-tête d'un événement est un bandeau marine (`data-kind="event"`) portant l'étiquette « Événement » et son pictogramme (décision du 19/12/2026, [FEATURE_EVENT_PICTOGRAM.md](FEATURE_EVENT_PICTOGRAM.md), EVI-02) ; celui d'une compétition est compact et sans libellé en capitales (« Compétition »), cf. maquettes du 22/10/2026 ; « Suivre en direct » est un bouton.
- **EVT-09** — L'onglet Compétitions indique « n journée(s) sur total » et lie la compétition entière, seulement si les compétitions viennent de **groupes différents**.
- **EVT-11** — Onglet Compétitions : une ligne par compétition avec son podium (médailles, logos, liens équipe) ou « publié à la fin », et les liens Matchs / Déroulement / Classement restant dans l'événement ; le bandeau affiche le nombre de compétitions.
- **EVT-10** — Événement d'un seul groupe : l'onglet Infos propose l'abonnement, le lien à copier et le téléchargement du calendrier **de l'événement** (`/event/{id}/calendar.ics`) ; sinon ceux de la compétition sélectionnée.
- **EVL-01** — `/events` liste les événements de l'année demandée, chacun menant à `/events/{id}`.
- **EVL-02** — Les années proposées sont celles des événements datés ; un événement à cheval sur deux années figure dans les deux.
- **EVL-03** — Les événements sont groupés par mois : à venir d'abord (chronologique, le premier étiqueté « Prochain »), puis « Déjà joués » (du plus récent au plus ancien).
- **EVL-04** — `q=` filtre par nom ou lieu, sans tenir compte des accents ni de la casse ; l'année est une liste déroulante d'un formulaire GET.
- **GRP-01** — `/groups/{s}/{c}` redirige (302) vers `/groups/{s}/{c}/games`.
- **GRP-02** — L'en-tête affiche le libellé du groupe (anglais sous `/en` s'il existe), la saison et le lien app2 `{app2}/group/{s}/{c}`.
- **GRP-03** — Une puce par compétition du groupe, menant à `/competitions/{s}/{c}/{onglet}` (sans paramètre `event`).
- **GRP-04** — Groupe inconnu ou sans compétition publiée pour la saison → page 404 du site.
- **GRP-05** — Un événement couvrant tout le groupe est mis en avant sous l'en-tête (même composant et même règle que CPL-11).
- **AGG-01** — Les vues événement et groupe partagent une seule page paramétrée par la portée et réutilisent les composants Matchs / Terrains de la page compétition (aucune copie).
- **AGG-02** — Les filtres `day` et `upcoming` fonctionnent comme sur la page compétition ; `gameday` est ignoré.
- **AGG-04** — Le lien PDF de la liste des matchs utilise `idEvenement` (événement) ou la liste des codes de compétition (groupe).
- **AGG-03** — Grille de parité : en préprod, mêmes matchs que `kpmatchs.php?…&event=E` et `kpmatchs.php?…&Compet=*&Group=G` sur un événement et un groupe réels.

## 7. Correspondance des anciennes URL (pour la phase 5)

| Ancienne URL | Nouvelle URL |
|---|---|
| `kpmatchs.php?…&event=E` (toutes compétitions) | `/events/E/games` |
| `kpterrains.php?…&event=E` | `/events/E/pitches` |
| `kpmatchs.php?Saison=S&Compet=*&Group=G` | `/groups/S/G/games` |
| `kpterrains.php?Saison=S&Compet=*&Group=G` | `/groups/S/G/pitches` |

## 8. Évolutions induites

- **Accueil** (PAGE_HOME.md, HOME-04) : à la livraison de cette page, les cartes d'événement mènent à
  `/events/{id}` au lieu de `{app2}/event/{id}` (critère HOME-04 mis à jour dans la même PR).

## 9. Hors périmètre

- Classement agrégé d'un événement : non prévu (le legacy ne l'offre pas).
