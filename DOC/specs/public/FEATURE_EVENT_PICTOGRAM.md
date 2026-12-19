# Pictogramme de l'événement (« billet étoilé »)

**Phase** : transverse — **Statut** : ✅ Validée (19/12/2026, Q1 tranchée), implémentée le 19/12/2026 (branche `claude/event-pictogram-spec`) — **Surfaces** : app3, app2, app4, api2 (PDF), communication —
**Route(s)** : aucune nouvelle — **Remplace** : `heroicons:calendar-days` comme icône des Événements dans app4
**Maquettes** : canevas [KPI — Pictogramme événement](https://claude.ai/artifact/MFtGkhdkkkZ8jZ8vFcpaPD) (claude.ai,
19/12/2026 ; piste **B · Billet étoilé** retenue par le porteur du projet le 19/12/2026) —
**Prolonge** : [PAGE_EVENT_GROUP.md](PAGE_EVENT_GROUP.md) § 2.0 (distinguer événement, groupe et compétition) ;
**modifie** EVT-08 : l'étiquette « Événement » revient sur l'en-tête de l'événement (décision du 19/12/2026)

## 1. Objectif

Repérer **d'un coup d'œil** qu'on a affaire à un **événement** et non à une compétition ou à un groupe, dans les trois
applications et dans les supports de communication, comme le smartphone signale l'application de direct dans le
bouton « Suivre en direct ».

L'événement est la notion **la plus importante** (il porte le streaming des rencontres importantes et réunit des
compétitions de groupes différents, ex. les finales des championnats de France), mais il **n'est pas systématique**.
Aujourd'hui seule la couleur le distingue dans app3, et le **bandeau marine est le même pour l'événement et le
groupe** (PAGE_EVENT_GROUP.md § 2.0) : la couleur seule ne suffit pas.

### 1.1 Décisions de cadrage

| Sujet | Décision |
|---|---|
| Principe | **On marque l'exception, pas la règle** : seul l'événement porte un symbole. Compétition, groupe, journée et phase n'en reçoivent pas (et ne prennent jamais celui-ci). |
| Forme | **Billet étoilé** : contour du billet d'Heroicons (`ticket`, sans les pointillés) et étoile pleine au centre, grille 24 × 24, trait 1,5, `currentColor` (§ 2.1). |
| Pistes écartées | Billet seul (évoque une billetterie, peu propre à KPI), fanion (confondu avec le drapeau des Arbitres d'app4), étoile (déjà la notation d'app2, lue « favori »), calendrier (déjà Journées et Saison), rectangles empilés (confondus avec Groupes). |
| Place | Le pictogramme **précède** le nom de l'événement ou le mot « Événement » ; il ne remplace pas le texte, sauf dans une vignette où le texte suit immédiatement. |
| Couleur | Héritée du texte (`currentColor`) : marine sur fond clair, `sky` sur fond marine. Jamais le rouge `live`, réservé au direct. |
| Source unique | Un seul fichier SVG, `sources/kpi-layer/app/assets/icons/event.svg`, copié à l'identique dans app2, app4 et api2 (§ 3). app2 et app4 **ne consomment pas** `kpi-layer` (SITE_PLATFORM.md : layer réservé à app3 jusqu'à la phase 6) : ils reçoivent une copie vérifiée par un test. |
| Nom | Icône `kpi:event` dans les trois applications (collection Nuxt Icon personnalisée de préfixe `kpi`). |

## 2. Contenu et comportement

### 2.1 Le dessin

```svg
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"
  stroke-linecap="round" stroke-linejoin="round">
  <path d="M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 0 1 0 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 0 1 0-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375Z"/>
  <path fill="currentColor" stroke-width="0.6" d="M12 7.6 13.15 10.45 16.2 10.65 13.85 12.6 14.6 15.6 12 13.95 9.4 15.6 10.15 12.6 7.8 10.65 10.85 10.45Z"/>
</svg>
```

Le contour vient d'Heroicons (licence MIT, mention dans le fichier). Tailles d'usage : 18 à 24 px dans les
interfaces, jusqu'à 260 px en filigrane de visuel. En dessous de 18 px le pictogramme n'est pas utilisé
(minimum relevé de 14 à 18 px le 2026-12-19 : le pictogramme était trop petit pour être reconnu, toutes les tailles
d'interface ont pris environ 4 px).

### 2.2 app3 (site public)

| Endroit | Composant | Rendu |
|---|---|---|
| En-tête de la vue événement | `ResultsScopeHeader` (`kind="event"`) | Étiquette « Événement » (pictogramme 20 px + mot, couleur `sky` sur fond `sky` à 16 %) **au-dessus** du titre. Le bandeau d'un **groupe** n'a pas d'étiquette à pictogramme. |
| Encart de l'événement d'une compétition ou d'un groupe | `ResultsEventBanner` | Pictogramme 22 px **avant** « Voir l'événement » (la flèche reste après) ; pastille ronde `sky` de 30 px avec le pictogramme 18 px sur le coin de la vignette de dates. |
| Liens d'événement dans un texte | classe `kpi-event-link` (encart, calendrier `CalendarWeeks`) | Pictogramme 18 px avant le libellé, dans la pastille marine. |
| Recherche | `SearchCombobox` et page de résultats | Les résultats de la catégorie **événements** portent le pictogramme 22 px dans une vignette marine ; compétitions, équipes, clubs inchangés. |
| Agenda de l'accueil | `HomeAgenda` | Une ligne `kind === 'event'` porte le pictogramme 20 px avant son titre ; lignes `group` et `competition` inchangées. |
| Liste des événements `/events` | page `events/index` | Pictogramme 20 px avant le nom de chaque événement. |

« Suivre en direct » (`ResultsLiveButton`) ne change pas : rouge, smartphone.

### 2.3 app2 (suivi en direct)

| Endroit | Composant | Rendu |
|---|---|---|
| Choix de ce que l'on suit | `EventSelector` | Le bouton du mode **événement** (`std`) porte le pictogramme 20 px ; le mode groupe n'a pas de pictogramme. |
| Libellé « Événement suivi » | `EventSelector` | Pictogramme 20 px avant le libellé quand un événement est suivi. |
| Rappel de ce que l'on suit | `SecondaryNav` (`eventInfo`) | Pictogramme 20 px avant le libellé quand c'est un **événement** (`prefs.lastEvent`), aucun quand c'est un groupe (`prefs.lastGroup`). |

Aucune entrée de navigation n'est ajoutée (la barre d'onglets du bas des maquettes est une illustration, hors
périmètre).

### 2.4 app4 (administration)

| Endroit | Composant | Rendu |
|---|---|---|
| Menu Administration › Référentiels | `components/admin/Header.vue` | Entrée « Événements » : `kpi:event` au lieu de `heroicons:calendar-days`. |
| Bandeau de contexte de travail | `ContextBadge` | Quand `selectionType === 'event'`, pictogramme 20 px avant le libellé de l'événement. Les autres types de contexte (groupe, section, sélection, tout) sont inchangés. |
| Choix du contexte de travail | `WorkContextSelector`, `WorkContextSummary` | Le bouton radio « Événement » et le résumé d'un contexte événement portent le pictogramme 20 px ; les groupes non. La liste déroulante `EventGroupSelect` reste textuelle : une `<option>` native ne peut pas contenir d'icône. |
| Liste des événements | `pages/events/index.vue` | Pictogramme 20 px avant le libellé de chaque événement. |
| Association journées ↔ événement | `pages/events/[id]/gamedays.vue` | Pictogramme 20 px dans le titre de la page (l'icône `trophy`, qui désigne les compétitions, reste sur les compétitions). |

### 2.5 PDF (api2 + Gotenberg)

Les documents dont la **portée est un événement** (programme `scope=event`, QR codes de l'événement : PDF_GOTENBERG.md)
affichent le pictogramme 24 px, `sky` sur une vignette marine de 40 px, devant le nom de l'événement dans l'en-tête.
Les documents de portée compétition, journée ou matchs sont inchangés.
Le SVG est intégré tel quel dans la page (pas une image `<img>`) pour que ses traits prennent la couleur de la
charte (`currentColor`) ; un masque CSS sur un fichier local ne s'affiche pas dans Chromium.

### 2.6 Communication

Le fichier `sources/kpi-layer/public/img/brand/event.svg` (copie du § 2.1, servie par app3 à
`/img/brand/event.svg`) et ses exports PNG 512 px marine et blanc sont **le kit** pour les visuels (réseaux
sociaux, affiches, signalétique), avec la règle : le pictogramme accompagne le nom ou le mot « Événement », en marine
ou `sky`, jamais seul en rouge. Exemples : canevas des maquettes, planche « Communication, diffusion, PDF ».

## 3. Données et mise en œuvre

Aucune donnée ni endpoint : `kind`, `selectionType`, la catégorie de recherche et le mode d'`EventSelector` disent
déjà ce qui est un événement.

- **Source** : `sources/kpi-layer/app/assets/icons/event.svg`, collection `kpi` déclarée dans
  `sources/kpi-layer/nuxt.config.ts` (`icon.customCollections`), donc disponible dans app3.
- **Copies** : `sources/app2/assets/icons/event.svg`, `sources/app4/assets/icons/event.svg` (collection `kpi` dans
  leur `nuxt.config.ts`, avec `includeCustomCollections` déjà actif), `sources/kpi-layer/public/img/brand/event.svg`
  et `sources/api2/assets/pdf/img/event.svg` (ajouté à `PdfAssets::CHARTER_FILES`, recopié par
  `make pdf_tokens_sync`) ; `PdfCompetitions::eventHeader` l'ajoute à l'en-tête des deux documents de portée
  événement.
- **Synchronisation** : une cible `make event_icon_sync` recopie la source dans app2, app4, `public/img/brand/` et `api2/assets/pdf/img/` ;
  un test de `scripts/ci/` (lancé par `make ci_scripts_test`) échoue si une copie diffère de la source. Le test PDF
  existant (`ChartTokensTest`, qui parcourt `PdfAssets::CHARTER_FILES`) couvre la copie d'api2.
- **Composant** : un composant `EventPictogram` par application (pas `EventIcon`, déjà pris dans app4 par
  `components/scoring/EventIcon.vue`, l'icône d'un fait de match) (`<UIcon :name="EVENT_ICON" aria-hidden="true"
  data-event-icon />`, taille et couleur par les classes de l'appelant) ; la constante `EVENT_ICON = 'kpi:event'`
  évite la valeur magique. Les tests repèrent le pictogramme par `[data-event-icon]`.

## 4. SEO et accessibilité

- Le pictogramme est **décoratif** (`aria-hidden="true"`) partout où le mot « Événement » ou le nom de l'événement
  est à côté ; aucun texte alternatif en double.
- Dans une vignette sans le mot « Événement » (recherche, sélecteur d'app2), un texte `sr-only` « Événement » /
  « Event » précède le nom.
- Contraste ≥ 3:1 (élément graphique) : marine `#20265b` sur blanc, `sky` `#69b9e6` sur marine, et en thème sombre
  (DARK_MODE.md) la couleur du texte.
- Les tailles minimales du § 2.1 (18 px) sont respectées ; les cibles cliquables gardent leurs dimensions actuelles.

## 5. Critères d'acceptation

- **EVI-01** — Étant donné le fichier source `kpi-layer/app/assets/icons/event.svg`, quand le test de `scripts/ci/`
  tourne, alors il échoue si l'une des copies (app2, app4, `public/img/brand/`, api2 `assets/pdf/img/`) diffère.
- **EVI-02** — Étant donné la vue d'un événement sur app3, quand l'en-tête s'affiche, alors il contient l'étiquette
  « Événement » précédée du pictogramme `kpi:event` ; étant donné la vue d'un groupe, alors l'en-tête n'a ni
  l'étiquette ni le pictogramme.
- **EVI-03** — Étant donné une page compétition ou groupe liée à un événement principal (CMP-16), quand l'encart
  s'affiche, alors le bouton « Voir l'événement » commence par le pictogramme et la vignette de dates porte la
  pastille ; les autres événements listés sont des `kpi-event-link` avec le pictogramme.
- **EVI-04** — Étant donné une recherche qui renvoie des événements et des compétitions, quand les suggestions
  s'affichent, alors chaque événement porte le pictogramme et un texte accessible « Événement », et aucune
  compétition ne le porte.
- **EVI-05** — Étant donné l'agenda de l'accueil, quand il liste un événement, un groupe et une compétition, alors
  seule la ligne de l'événement porte le pictogramme.
- **EVI-06** — Étant donné la liste `/events` et le calendrier, quand ils affichent un événement, alors son nom (ou
  son lien `kpi-event-link`) est précédé du pictogramme.
- **EVI-07** — Étant donné app2 avec un événement suivi, quand la barre secondaire affiche ce qui est suivi, alors le
  libellé est précédé du pictogramme ; avec un groupe suivi, aucun pictogramme.
- **EVI-08** — Étant donné le sélecteur d'app2, quand il s'ouvre, alors le bouton du mode événement porte le
  pictogramme et celui du mode groupe non.
- **EVI-09** — Étant donné le menu Administration d'app4 (profils 1–2), quand il s'ouvre, alors l'entrée
  « Événements » utilise `kpi:event` et plus `heroicons:calendar-days`.
- **EVI-10** — Étant donné un contexte de travail de type événement dans app4, quand le bandeau de contexte
  s'affiche, alors le libellé de l'événement est précédé du pictogramme ; pour un contexte groupe, section,
  sélection ou « tout », aucun pictogramme.
- **EVI-11** — Étant donné la liste des événements d'app4 et la page d'association des journées, quand elles
  s'affichent, alors chaque libellé d'événement (et le titre de la page d'association) porte le pictogramme.
- **EVI-12** — Étant donné un PDF de portée événement, quand il est rendu, alors son en-tête montre le pictogramme
  devant le nom de l'événement ; un PDF de portée compétition, journée ou matchs ne le montre pas.
- **EVI-13** — Étant donné n'importe quel usage du pictogramme à côté d'un texte, quand on lit l'arbre
  d'accessibilité, alors l'icône est masquée (`aria-hidden="true"`) ; aucun usage n'est en dessous de 18 px, dans app2, app3 et app4.
- **EVI-14** — Étant donné le bouton « Suivre en direct », quand il s'affiche, alors il est inchangé (rouge,
  smartphone, sans pictogramme d'événement).

## 6. Hors périmètre / questions ouvertes

- **Incrustations vidéo** ([PAGE_INCRUSTATION.md](../PAGE_INCRUSTATION.md)) : le pictogramme y est prévu dans le
  cartouche du nom de l'événement (maquette « Communication, diffusion, PDF »), mais ce bloc n'existe pas encore ;
  il sera ajouté par la spec de l'incrustation, pas par ce lot (le plan de déploiement du scoring interdit d'ouvrir
  un nouveau lot avant R1/R2).
- **Pages legacy** (`kp*.php`, `admin/*.php`) : non modifiées, elles disparaissent.
- **Variante pleine** (silhouette remplie pour fonds chargés) : non créée tant qu'aucun usage ne la demande.
- **Nouvelle navigation dans app2** (onglet « Événement » de la barre du bas des maquettes) : non prévue.
- **Q1** (tranchée le 19/12/2026) — Pas de pictogramme dans le titre d'onglet, le favicon ni l'aperçu de partage
  des pages événement d'app3 : le titre reste textuel.
