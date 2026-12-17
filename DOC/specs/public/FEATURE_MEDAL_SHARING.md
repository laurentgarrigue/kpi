# Partage des médailles sur les réseaux sociaux et page « Dernières médailles »

**Phase** : transverse — **Statut** : ✅ Validée (16/12/2026, Q-S1 à Q-S3 tranchées) ; 🚧 implémentation en cours
(branche `claude/medal-sharing` : api2 livré — jetons, nom affiché, `/medals/shares`, `/medals/latest`, cartes images,
images de repli, pré-rendu et purge ; app3 livré — `/m/{jeton}`, page de partage, « Dernières médailles », menu, lien de
`/medals`, bloc de l'accueil, sitemap ; fenêtre Médaille livrée sur app3 et app2, § 9.4 ; reste la recette en
préprod et la mise en production) — **Surfaces** : api2, app3, app2 —
**Route(s)** : `/medals/latest`, `/medals/share/{jeton}`, `/m/{jeton}` (+ `/en/…`) — **Remplace** : — (nouveauté)
**Étude** : [MATCH_MEDALS_SHARING_STUDY.md](../../developer/in-progress/MATCH_MEDALS_SHARING_STUDY.md) (v3, décisions
du 16/12/2026) — **Prolonge** : [FEATURE_MATCH_MEDALS.md](FEATURE_MATCH_MEDALS.md) (le § 11 y rangeait les « badges
partageables » hors périmètre) — **Mesure** : [FEATURE_ANALYTICS.md](FEATURE_ANALYTICS.md) § 6.6 —
**Rendu** : [PDF_GOTENBERG.md](../PDF_GOTENBERG.md) — **Calendrier** : révélation des médailles, semaine du
15 mars 2027 ([PLAN_COMMUNICATION_SAISON_2027.md](../../developer/in-progress/PLAN_COMMUNICATION_SAISON_2027.md) § 3.4)

## 1. Objectif

Un joueur, une équipe ou un arbitre médaillé peut **montrer sa médaille** en deux gestes : un clic sur le blason
ouvre une **carte image** à l'identité KPI, que l'on partage sur Instagram, Facebook, WhatsApp… Chaque carte ramène
vers KPI (QR code, adresse courte) et chaque étape se **mesure** dans Matomo. Une page **Dernières médailles**
montre, week-end après week-end, les médailles attribuées, avec des liens vers les compétitions, les événements et
les matchs.

Ce lot correspond aux lots 1 et 1 bis de l'étude. Les bilans, le kit de communication et les podiums sont hors
périmètre (§ 15).

### 1.1 Décisions de cadrage

| Sujet | Décision |
|---|---|
| Ce qui se partage | Une **attribution** : une médaille de match obtenue par un joueur, une équipe ou un arbitre sur un match. Les étiquettes de match (*Suspense*) suivent au lot 2. |
| Rendu de l'image | **api2 + Gotenberg** (route `screenshot/html`), JPEG, mis en cache, un rendu de carte à la fois, image de repli (§ 11) — Q1 |
| Contenu de la carte | **Une grosse médaille, peu de texte** : logo KPI, pastille du type, étoiles, blason, nom, porteur (avec son **numéro** pour un joueur), compétition et date, hashtags, adresse courte, QR code. **Ni** rareté chiffrée, **ni** score, **ni** adversaire, **ni** lieu, **ni** explication (§ 4) |
| Logo | Pictogramme de l'arbitre + « KPI » en **bleu KPI de la charte** (`#357b9c`) ; jamais « kayak-polo.info » à côté |
| Pastille | Conservée : elle dit ce qu'est la médaille (*Knockout* ne se comprend pas sans « Médaille d'arbitre ») |
| Numéro de joueur | **Remis** devant le prénom sur les cartes de joueur (« #7 Théo Marchand ») — décision du 16/12/2026 |
| Équipe et logo | Le **nom de l'équipe**, jamais celui du club ; sur les **cartes d'équipe seulement**, logo de l'équipe, sinon du club, sinon de la nation (`TeamLogos`, déjà utilisé par les résultats publics) — décision du 16/12/2026 |
| Mineurs | **Prénom + initiale du nom** sur la carte, le texte de partage, la page de partage et la page « Dernières médailles » — Q2. La feuille de match d'app2 ne change pas — Q9 |
| Hashtags | **`#KPI` en tête**, toujours : `#KPI #médaillesKPI #kayakpolo` (FR), `#KPI #KPImedals #canoepolo` (EN) |
| Routes | **En anglais**, comme toutes les routes d'app3, d'app2 et d'app4 : `/medals/share/{jeton}`, `/medals/latest` ; libellés traduits |
| Adresse courte | `kayak-polo.info/m/{jeton}`, écrite sur la carte et encodée dans le QR code — Q3 |
| Campagne Matomo | `medailles`, permanente — Q4 |
| Formats | Carré 1080 × 1080, **story** 1080 × 1920 dès ce lot (Q7), paysage 1200 × 630 pour l'aperçu des liens |
| Accueil d'app3 | Bloc « Médailles du week-end » à partir de la révélation — Q10 |
| Pré-rendu | De nuit, carré français des médailles ★★★ et plus — Q11 |
| Révélation | Rien n'est visible avant que les médailles soient publiées (règles de publication inchangées) |

## 2. Vocabulaire

| Terme | Définition |
|---|---|
| **Attribution** | Une ligne de `kp_match_medal` publiée : une médaille, un match, un porteur (équipe, joueur ou arbitre), un rang (deux buts en supériorité = deux attributions). |
| **Clé naturelle** | `{match_id}-{code}-{portée}-{porteur}-{rang}` : *portée* `t`, `p` ou `r` ; *porteur* = côté `A`/`B` pour une équipe, numéro de licence pour un joueur ou un arbitre (**jamais exposé**) ; *rang* = l'ordre de l'attribution parmi celles de même médaille et même porteur dans le match. Stable tant que la feuille de match ne change pas, y compris après un recalcul de saison. |
| **Jeton** | 8 caractères base62 dérivés de la clé naturelle par HMAC (secret d'api2) : stable, non devinable, sans donnée personnelle. |
| **Carte** | L'image d'une attribution, dans un format et une langue. |
| **Page de partage** | La page d'app3 d'une attribution, cible de tous les liens et du QR code. |
| **Nom affiché** | Le nom du porteur tel que le montrent les cartes : nom complet, ou prénom + initiale pour un mineur (§ 10). |

## 3. Parcours

1. Sur un blason cliquable (§ 5.1), un **clic** (ou un toucher) ouvre la fenêtre **Médaille**. Sur ordinateur, le
   survol garde l'info-bulle actuelle.
2. La fenêtre montre l'aperçu de la carte au format carré, le nom de la médaille, son explication et sa rareté
   (étoiles et taux, comme l'info-bulle), un choix **Carré / Story** et trois actions : **Partager**, **Télécharger
   l'image**, **Copier le lien**.
3. **Partager** :
   - si le navigateur sait partager des fichiers (`navigator.canShare({ files })`) : la feuille de partage du
     système reçoit l'image JPEG, le texte de partage (§ 6.2) et l'adresse de la page de partage ;
   - sinon : un menu de liens **Facebook, X, LinkedIn, WhatsApp, e-mail** (adresse seule, aucun script tiers, comme
     `NewsShare.vue`) ; *Télécharger l'image* et *Copier le lien* restent proposés.
4. La personne qui voit la publication **scanne le QR code** ou **clique** sur le lien : elle arrive sur la page de
   partage (§ 7).

La fenêtre se ferme par Échap, par le bouton Fermer ou par un clic hors d'elle ; le focus revient au blason.

## 4. La carte

### 4.1 Contenu

| Zone | Contenu |
|---|---|
| Haut gauche | Logo KPI (pictogramme + « KPI » bleu `#357b9c`) |
| Haut droite | **Pastille** dans la couleur de la famille : « Médaille de joueur », « Médaille de joueuse » (porteuse déclarée de sexe féminin, `kp_licence.Sexe = 'F'`), « Médaille d'équipe », « Médaille d'arbitre » ; EN « Player medal », « Team medal », « Referee medal » |
| Bandeau | Filet supérieur de la couleur de la famille |
| Centre | **Étoiles** de rareté (or), puis le **blason** (dessin du § 7.3 de FEATURE_MATCH_MEDALS, pictogramme d'api2) : 370 px de large en carré, 560 px en story, 360 px en paysage |
| Titre | Nom de la médaille en Agency FB ; en français, le nom anglais dessous en plus petit, dans la couleur de la famille (sauf s'il est identique) ; en anglais, le nom anglais seul |
| Porteur | Joueur : **numéro de maillot** du match devant le prénom (« **#7** Théo Marchand », numéro dans la couleur de la famille), puis le **nom de son équipe** (libellé de l'équipe dans la compétition, `kp_competition_equipe`, jamais le nom du club) ; équipe : son **nom** et son **logo** ; arbitre : nom affiché. **Logo, sur les cartes d'équipe seulement** (ni joueur ni arbitre, décision du 16/12/2026) : celui que les résultats publics fournissent déjà (`TeamLogos` d'api2 : logo de l'équipe, sinon du club, sinon drapeau de la nation) ; s'il n'y en a aucun (logo vide), initiales de l'équipe sur un disque de la couleur de la famille |
| Contexte | **Compétition** (libellé lisible, ex. « Nationale 1 Hommes », jamais le seul code) **· date du match** (« 13 mars 2027 » ; « 13 March 2027 » en anglais) |
| Bas gauche | Hashtags (§ 1.1), puis l'adresse courte écrite `kayak-polo.info/m/{jeton}` |
| Bas droite | QR code de l'adresse courte (§ 8), correction H, pictogramme KPI au centre ; absent du format paysage |

Polices Agency FB et Raleway, couleurs de la charte (`kpi-theme.css`), thème clair seulement.
Maquettes : [carte de joueur](../../developer/in-progress/medal-sharing/carte-joueur-carre.png),
[joueuse mineure](../../developer/in-progress/medal-sharing/carte-joueur-mineur-carre.png),
[équipe en story](../../developer/in-progress/medal-sharing/carte-equipe-story.png),
[arbitre en paysage, anglais](../../developer/in-progress/medal-sharing/carte-arbitre-apercu-en.png)
(générateur : [build_cards.mjs](../../developer/in-progress/medal-sharing/build_cards.mjs)).

### 4.2 Formats

| Format | Taille (px) | Usage | Particularités |
|---|---|---|---|
| `square` | 1080 × 1080 | Publications Instagram, Facebook, WhatsApp | Défaut |
| `story` | 1080 × 1920 | Stories | Zones sûres de 250 px en haut et en bas, blason et QR code plus grands |
| `og` | 1200 × 630 | `og:image` de la page de partage | Blason à gauche, textes à droite, pas de QR code |

Fichier **JPEG qualité 88** (≈ 125 Ko en carré, 170 Ko en story, 75 Ko en paysage). Langue : celle de l'interface
au moment du partage.

## 5. Surfaces

### 5.1 Blasons cliquables

| Application | Emplacement | Remarque |
|---|---|---|
| app2 | Feuille de match : bloc Médailles (équipe et joueurs), ligne des arbitres | Une attribution par blason |
| app2 | Page équipe : médailles de l'équipe et des joueurs | Un blason à compteur « ×n » ouvre d'abord la liste des n matchs (date, adversaire, score), chacun partageable |
| app3 | Fiche équipe, section « Médailles de la saison » | Idem |
| app3 | Page « Dernières médailles » (§ 9) | Bouton *Partager* sur chaque ligne |

Les tableaux de l'onglet Stats ne deviennent pas cliquables dans ce lot.

### 5.2 Langue et lien

Les liens partagés depuis **app2** mènent à la page de partage d'**app3** (app2 est générée sans rendu serveur et ne
peut pas donner d'aperçu propre à une médaille).

## 6. Textes

### 6.1 Texte alternatif de l'image

« {Nom de la médaille} — {nom affiché du porteur}, {compétition}, {date} » (ex. « Triplé consécutif — Théo
Marchand, Nationale 1 Hommes, 13 mars 2027 »). Utilisé pour l'aperçu dans la fenêtre, `og:image:alt` et le partage.

### 6.2 Texte de partage

FR : « 🏅 {Nom FR} · {Nom EN} pour {nom affiché} ({équipe}) en {compétition} ! #KPI #médaillesKPI #kayakpolo »
EN : « 🏅 {Name} for {display name} ({team}) in {competition}! #KPI #KPImedals #canoepolo »
Pour une médaille d'équipe, « pour {équipe} » ; d'arbitre, « pour l'arbitre {nom affiché} ». L'adresse est ajoutée par
la feuille de partage ou par le lien du réseau. Le texte reste modifiable dans l'application choisie.

## 7. Page de partage

**Route** : `/medals/share/{jeton}` (+ `/en/medals/share/{jeton}`), rendue côté serveur.

**Contenu** : la carte au format carré (image), le nom double, les étoiles et le taux (« obtenue par 1,6 % des
joueurs, 2024–2026 »), l'explication, le porteur, le **match complet** (équipes, score, compétition, journée, date,
lieu), puis les liens : **feuille de match** (app2), **compétition** (app3), **événement** s'il y en a un (app3),
**fiche équipe** (app3), « Comment sont attribuées les médailles ? » (`/medals`), « Toutes les dernières médailles »
(`/medals/latest`), et l'invitation à installer l'application de résultats (lien app2). Un bouton *Partager* repartage
la même attribution.

**Balises** : `og:title` = « {Nom de la médaille} — {nom affiché} », `og:description` = « {compétition}, {date} ·
KPI », `og:image` = carte `og` de la langue de la page, `og:image:alt` (§ 6.1), `og:type` = `website`,
`twitter:card` = `summary_large_image`. `robots` = **`noindex, follow`** : ces pages sont faites pour les liens
partagés, pas pour la recherche (elles nomment des personnes) ; absentes du sitemap.

**Attribution disparue** (match dévalidé, médaille retirée ou non publiée, feuille modifiée) : la page répond
**200** avec « Cette médaille n'est plus attribuée », les liens vers `/medals` et `/medals/latest`, et l'`og:image`
générique du site. Jeton inconnu : 404.

## 8. Adresse courte et campagne

| Adresse | Réponse d'app3 |
|---|---|
| `/m/{jeton}?q={app2\|app3\|dernieres}` (encodée dans le QR code) | **301** vers `/medals/share/{jeton}?mtm_campaign=medailles&mtm_medium=qr&mtm_source=carte&mtm_content={code}&mtm_keyword={app2\|app3\|dernieres}` |
| `/m/{jeton}` (adresse écrite, tapée à la main) | **301** vers `…?mtm_campaign=medailles&mtm_medium=carte&mtm_source=adresse&mtm_content={code}` |
| Lien du partage (feuille de partage, liens réseaux, copie) | la page de partage marquée `mtm_campaign=medailles&mtm_medium=partage&mtm_source={natif\|facebook\|x\|linkedin\|whatsapp\|email\|copie}&mtm_content={code}&mtm_keyword={app2\|app3\|dernieres}` |

`mtm_keyword` = l'endroit d'où part le partage, figé dans le QR code au moment du rendu (valeur de `q`, le `from` de la
carte) : la carte rendue pour l'app2 et celle rendue pour l'app3 diffèrent donc par ce paramètre (deux entrées de cache).
Une valeur de `q` inconnue est ignorée (pas de `mtm_keyword`). La langue suit le préfixe : une carte anglaise encode
`/m/{jeton}?q=app3&lang=en`, redirigée vers `/en/medals/share/{jeton}`.

Le QR code encode `https://www.kayak-polo.info/m/…` (pas de redirection `kayak-polo.info` → `www` en plus) ;
l'adresse écrite reste `kayak-polo.info/m/{jeton}`.

## 9. Page « Dernières médailles »

**Route** : `/medals/latest` (+ `/en/medals/latest`). Titre « Dernières médailles » / « Latest medals ».

**Accès** :

- menu **Compétitions** : entrée « Dernières médailles » juste après « Médailles et statistiques », dans le même
  groupe, **sans troisième niveau** (Q-S1, conforme à SITE_NAVIGATION § 3) ; soumise à la même règle que
  « Médailles et statistiques » (MED-MENU : masquée si rien n'est publié). Maquette :
  [menu-competitions.png](../../developer/in-progress/medal-sharing/menu-competitions.png) ;
- page `/medals` : lien « Voir les dernières médailles » en tête ;
- accueil : bloc « Médailles du week-end » (§ 9.2).

### 9.1 Contenu

- **Saison** (liste, saisons calculées, la plus récente par défaut) ; filtres **Tout / Joueurs / Équipes /
  Arbitres** ; case **« Rares seulement (★★★ et plus) »**.
- Les attributions publiées sur **app3**, groupées par **week-end** (samedi–dimanche, date du match ; un match en
  semaine forme son propre groupe « Semaine du … »), le plus récent d'abord ; dans un week-end, par **compétition**
  (ordre habituel du site), avec son libellé, son lieu et ses liens **compétition** et **événement** ; dans une
  compétition, de la plus rare à la plus courante (étoiles, puis ordre du catalogue).
- Chaque ligne : blason de 56 px avec ses étoiles, nom de la médaille (nom double en français), porteur (nom affiché
  et équipe, ou équipe seule), match (équipes, score, date) lié à la **feuille de match** (app2), bouton **Partager** (§ 3).
- Plus de 50 lignes dans un week-end : la case « Rares seulement » est cochée d'office pour ce chargement (le visiteur
  peut la décocher).
- Bas de page : « Médailles plus anciennes » (curseur, 4 week-ends par page).
- Aucune médaille publiée sur la saison : « Aucune médaille pour l'instant. » et le lien vers `/medals`.

### 9.2 Bloc de l'accueil

« Médailles du week-end » : les **6 attributions ★★★★ et plus** du dernier week-end qui en a, les plus rares
d'abord, en blasons avec porteur et compétition, et le lien « Toutes les médailles » vers `/medals/latest`. Masqué
s'il n'y en a aucune sur les 14 derniers jours. Placé après « Derniers résultats » (PAGE_HOME, à amender au moment
du code).

### 9.3 Réalisation (app3)

| Élément | Fichiers |
|---|---|
| Règles pures (requête, regroupement, titres, case « Rares », bloc de l'accueil) | `app/utils/medal-shares.ts` |
| Adresse courte, 301 | `server/routes/m/[token].get.ts`, `server/utils/medal-short-links.ts` |
| Page de partage | `app/pages/medals/share/[token].vue` (robots : `shared/utils/robots.ts`, `sharedPageRobotsDirective`) |
| Dernières médailles | `app/pages/medals/latest.vue` ; `app/pages/medals.vue` devient `app/pages/medals/index.vue` |
| Menu | `app/utils/navigation.ts` (`LATEST_MEDALS_LINK_ID`, `currentMenuLink` : seul le lien le plus précis est marqué courant) |
| Accueil | `app/components/home/HomeMedals.vue` |
| Sitemap | `server/routes/sitemap.xml.get.ts` |
| Tests | `tests/unit/medal-shares.spec.ts`, `tests/nuxt/medal-sharing.spec.ts`, `tests/e2e/platform.spec.ts` (SHARE-09, SHARE-10, sitemap) |

Précisions de réalisation :

- **Sitemap** : `/medals/latest` n'y figure qu'une fois une médaille publiée sur app3 (`/medals/catalog?surface=app3`
  non vide) : avant la publication, aucune page vide n'est proposée aux moteurs.
- **Robots** : `noindex, follow` une fois le site sorti de bêta ; en bêta, la règle du site (`noindex, nofollow`) reste.
- **« Rares seulement »** : `rare=1` / `rare=0` dans l'adresse ; sans choix, cochée d'office si une période de la page
  dépasse 50 médailles (LATEST-04, second chargement avec `min_stars=3`).
- **Ordre des compétitions dans un week-end** : celui de leur match le plus récent (api2 trie par date) ; l'attribution
  ne porte pas l'ordre habituel du site.
- **Rareté sur la page de partage** : le texte des étoiles du site (« 3 étoiles sur 5, obtenue dans 1,6 % des cas
  possibles ») ; api2 ne donne pas les saisons de la mesure (« 2024–2026 » de l'exemple du § 7).
- **Cache** : 5 minutes (comme les pages équipes) pour `/medals/latest` et `/medals/share/*`.

### 9.4 Réalisation de la fenêtre Médaille (app2, app3)

| Élément | Fichiers |
|---|---|
| Règles du partage (texte § 6.2, adresse marquée § 8, liens des réseaux, carte, nom du fichier, valeur de mesure) | `app3/app/utils/medal-share-links.ts`, **copie identique** `app2/utils/medal-share-links.ts` (vérifiée par `app3/tests/unit/medal-share-links.spec.ts`) |
| Fenêtre app3 | `app/components/medal/MedalShareDialog.vue` ; ouverte depuis la page de partage (« Partager »), chaque ligne des « Dernières médailles » et la fiche équipe (`components/team/TeamMatchMedals.vue`) |
| Fenêtre app2 | `components/MedalShareDialog.vue`, `utils/medalShareChoices.ts` ; blasons de `GameMedals.vue`, ligne des arbitres de `GameSheet.vue`, page équipe (`pages/team/[[team]].vue`, `TeamPlayerStats.vue`) ; `MedalPill` devient un bouton (`shareable`) |
| Mesure | valeur d'événement ajoutée à `utils/matomo.ts` (layer et copies), `composables/useMatomo.ts` copié dans app2 |
| Tests | `app3/tests/nuxt/medal-share-dialog.spec.ts`, `app2/tests/nuxt/medal-share.spec.ts`, `kpi-layer/tests/matomo.spec.ts` |

Précisions de réalisation :

- **Données** : la fenêtre lit l'attribution par son jeton (`/medals/shares/{jeton}`) : le nom affiché (mineurs, § 10),
  l'équipe et la compétition du texte de partage viennent d'api2, jamais de la feuille de match d'app2.
- **`<dialog>` natif** (`showModal`) : focus piégé et Échap par le navigateur ; clic hors de la fenêtre et bouton Fermer
  la ferment ; le focus revient à l'élément qui l'a ouverte.
- **Partager** : les cartes sont chargées à l'ouverture (et au choix Story) pour que la feuille de partage s'ouvre
  dans le geste de la personne (Safari) ; sans `navigator.canShare({ files })`, les liens des réseaux s'affichent sous
  les actions. *Télécharger l'image* donne la carte chargée (`blob:`), l'attribut `download` étant ignoré d'une autre
  origine (app2 → api2).
- **Plusieurs attributions sous un blason** : app3 (fiche équipe) — un blason gagné une fois ouvre la fenêtre, un
  compteur ouvre la liste de ses matchs, chacun avec un bouton de partage ; app2 — la fenêtre liste d'abord les
  attributions : les matchs (date, équipes, score) pour un compteur de la page équipe, le nom affiché lu dans api2 pour
  les deux arbitres d'un match ou un compteur de la feuille de match.
- **Aperçu** : il suit le format choisi (carré par défaut, story sur demande).
- **Attribution disparue entre l'affichage et l'ouverture** : « Cette médaille ne peut pas être partagée pour
  l'instant. »

## 10. Vie privée

- **Nom affiché** : calculé **par api2**, jamais par les applications. Mineur = âge atteint dans la saison
  (saison − année de naissance, `kp_licence.Naissance`, règle des catégories d'âge d'api2) **inférieur à 18** ;
  date de naissance absente ou invalide : traité comme mineur. Vaut pour les joueurs et les arbitres.
- Aucune réponse publique, aucune image, aucune adresse ne contient de numéro de licence, de date de naissance ni de
  sexe (le sexe ne sert qu'à accorder la pastille, côté api2).
- Pas de photo de personne ni d'équipe ; logos seulement (équipe, club ou nation).
- Aucun script ni bouton tiers ; Matomo sans cookie (FEATURE_ANALYTICS § 7).
- Anonymisation d'un licencié (procédure RGPD) : ses images en cache sont supprimées (commande de purge par jeton).

## 11. Données et rendu (api2)

### 11.1 Table

`kp_medal_share` (migration Doctrine `Version20261217100000.php`, `IF NOT EXISTS`) : `token` (clé, 8 caractères),
`natural_key` (unique), `match_id`, `code`, `created_at`. Remplie (`INSERT IGNORE`) au calcul des médailles d'un
match (validation, `sync`, recalcul de saison) : le jeton étant dérivé de la clé naturelle, il reste le même d'un
calcul à l'autre. Les lignes ne sont jamais supprimées (un lien déjà partagé doit toujours répondre, § 7). La clé
naturelle se calcule en SQL (rang = ordre des lignes `kp_match_medal` du match, réécrites dans l'ordre de la feuille) ;
`app:match-medals:sync` (cron, toutes les 10 minutes) donne aussi leur jeton aux attributions calculées avant la
migration. Le registre garde le premier jeton d'une clé : changer le secret d'api2 ne casse aucun lien déjà partagé.

### 11.2 Endpoints publics

| Endpoint | Contenu |
|---|---|
| `GET /game-sheet/{id}`, `GET …/team/{teamId}/medals`, `GET /team/{id}/medals` (existants) | Chaque attribution **ajoute** son jeton : `share_token` pour un joueur de la feuille de match ; `share_tokens` (un par attribution) pour un blason d'équipe à compteur et pour une médaille d'arbitre (un par arbitre, l'arbitre principal d'abord) ; pour un blason à compteur, la liste des matchs (`games`, ajoutée aux médailles d'équipe et de joueur d'app2) porte les jetons de chacun |
| `GET /medals/shares/{token}` | Données de la page de partage : `token`, `available`, puis la forme commune d'une attribution (ci-dessous) avec, pour la médaille, l'explication rendue et le taux. Les deux langues sont rendues : pas de paramètre `lang`. Attribution disparue, dépubliée ou match non public : `{ token, available: false }`, sans autre détail ; 404 si le jeton est inconnu |
| `GET /medals/cards/{token}/{format}.jpg?lang=&from=` | Carte JPEG (`format` = `square`, `story`, `og` ; `from` = `app2`, `app3`, `dernieres`, pour `mtm_keyword`) ; `Cache-Control: public, max-age=86400` ; 404 si l'attribution n'est plus publiée |
| `GET /medals/latest?season=&scope=&min_stars=&before=&limit=` | Attributions publiées sur **app3** (surface d'office) d'une saison (la plus récente calculée par défaut ; `seasons` liste les saisons) : liste plate triée (date du match décroissante, rareté, catalogue), chaque attribution dans la forme commune avec sa `period` (`weekend` samedi–dimanche, ou `week` lundi–vendredi pour un match en semaine). `scope` = `player`, `team` ou `referee` ; `min_stars` 0 à 5 ; `limit` = **nombre de week-ends** de la page (1 à 12, 4 par défaut) ; `before` = curseur (date), `next` = début de la dernière période de la page, `null` à la fin ; 400 sur un paramètre invalide |
| `GET /medals/fallback/{code}/{format}.jpg?lang=` | Image de repli d'une médaille (§ 11.4) |

Mêmes règles que les autres endpoints de médailles (FEATURE_MATCH_MEDALS § 6.4) : éléments publiés seulement,
pas de numéro de licence.

**Forme commune d'une attribution** (page de partage, dernières médailles) : `share_token` ; `medal` (`code`,
`family`, `name_fr`, `name_en`, `icon`, `icon_svg`, `stars`) ; `badge` (`player`, `player_female`, `team`,
`referee`, la pastille du § 4.1) ; `holder` (`scope`, `display_name` — nul pour une équipe —, `number` du joueur,
`team` : `id`, `number`, `name`, et `logo` pour une médaille d'équipe seulement) ; `game` (`id`, `date`, `time`,
`phase`, `team_a`, `team_b`, `score_a`, `score_b`) ; `competition` (`code`, `season`, `label`, `venue`, `event_id`
d'un événement publié ou `null`).

### 11.3 Rendu

- Gabarit Twig des trois formats, avec la charte copiée par `make pdf_tokens_sync` (polices, couleurs, logo) et le
  pictogramme du catalogue ; QR code par `endroid/qr-code` (comme `PdfQrCode`) ; envoi à Gotenberg, route
  `/forms/chromium/screenshot/html`, sortie JPEG qualité 88, à la taille exacte du format.
- **Cache disque** dans `var/medal-cards/` : clé = jeton + format + langue + `from` + `computed_at` de la saison
  (un recalcul rend les anciennes images inutiles). Une carte en cache ne passe jamais par Gotenberg.
- **Un rendu de carte à la fois** (verrou de fichier `flock` sur `var/medal-cards/{env}/.render.lock`, partagé par
  les workers FrankenPHP et la console ; pas de dépendance `symfony/lock` pour un seul verrou) : les PDF gardent le reste de la file de Gotenberg. Une carte
  qui n'est pas rendue en **5 s** (attente du verrou comprise) répond par une **redirection 302 vers l'image de
  repli** de sa médaille.
- **Limiteur de débit** : 30 cartes non en cache par minute et par IP (même mécanisme que `PublicPdfThrottle`) ;
  au-delà, image de repli.
- **Purge** : `app:medal-cards:purge` (cron quotidien) supprime les cartes non lues depuis 90 jours (une lecture
  touche le fichier) ; les images de repli restent. `--token={jeton}` supprime toutes les cartes d'une attribution
  (anonymisation, § 10).
- Classes : `src/MatchMedals/Card/` (`MedalCards` orchestre cache, limiteur, verrou et repli ; `MedalCardRenderer`,
  gabarit `templates/medal_card/card.html.twig`, `MedalCardCache`, `MedalCardLock`, `MedalCardThrottle`,
  `MedalCardText`) ; `GotenbergClient::screenshot()`. L'attente maximale (5 s) est le paramètre
  `medal_cards.wait_seconds`.

### 11.4 Images de repli

Une image par élément du catalogue publié, par format et par langue (blason, étoiles, nom, logo KPI, hashtags ; ni
porteur ni QR code), générée par une commande (`app:medal-cards:fallback`, `make api2_medal_cards_fallback`) jouée
au déploiement et après une modification du catalogue. Tant qu'elle n'a pas tourné, l'image de repli répond 404 ;
elle répond aussi 404 pour un élément non publié.

### 11.5 Pré-rendu de nuit

Commande `app:medal-cards:prerender` (cron, 03:00) : carte `square`, français, `from=app2`, des attributions ★★★ et plus
publiées sur app2 des matchs validés depuis la veille (médailles calculées depuis la veille à 00:00,
`kp_match_insight.computed_at`), **une à une**, en respectant le verrou. Aussi `make api2_medal_cards_prerender
season=AAAA [since=AAAA-MM-JJ]` pour la révélation : tous les matchs de la saison, ou ceux joués à partir de `since`.

## 12. Mesure (Matomo)

| Étape | Événement / marquage |
|---|---|
| Ouverture de la fenêtre | Événement `Médaille` / `ouvrir` / `{code}` |
| Partage | Événement `Partage` / `natif\|facebook\|x\|linkedin\|whatsapp\|email\|copie\|telechargement` / `{code}`, valeur 1 (carré) ou 2 (story) |
| Arrivée | Campagne du § 8 ; référent (réseaux sociaux) lu par Matomo |
| Page « Dernières médailles » | Page vue ; partages comme ci-dessus avec `mtm_keyword=dernieres` |

FEATURE_ANALYTICS § 6.6 reçoit la ligne des cartes de médailles (QR code et liens) au moment du code. Côté Matomo
(configuration, hors code) : objectif « Arrivée par une médaille » (campagne `medailles`) et segment du même nom.

## 13. SEO et accessibilité

- Page de partage : `noindex, follow`, hors sitemap (§ 7) ; titre « {Médaille} — {nom affiché} — kayak-polo.info ».
- Page « Dernières médailles » : indexable, dans le sitemap ; `h1` « Dernières médailles » ; un `h2` par week-end, un
  `h3` par compétition ; description « Les médailles de match attribuées chaque week-end en kayak-polo ».
- Fenêtre Médaille : `role="dialog"`, `aria-modal`, titre lié (`aria-labelledby`), focus piégé, Échap ferme, retour
  du focus ; l'aperçu porte le texte alternatif du § 6.1 ; boutons nommés.
- Blason cliquable : bouton dont le nom accessible reprend celui du blason (nom, explication, compteur) suivi de
  « — partager ».
- Les filtres de la page « Dernières médailles » sont des liens (fonctionnent sans JavaScript, comme les filtres de
  jour de la page Matchs).

## 14. Critères d'acceptation

**Carte et partage**

- **SHARE-01** — Étant donné une médaille de joueur publiée sur app2, quand on touche son blason sur la feuille de
  match, alors la fenêtre Médaille s'ouvre avec l'aperçu carré, le nom double, l'explication, le choix Carré / Story et
  les actions Partager, Télécharger l'image, Copier le lien.
- **SHARE-02** — Étant donné un navigateur qui sait partager des fichiers, quand on choisit *Partager*, alors la
  feuille de partage reçoit l'image JPEG, le texte du § 6.2 et l'adresse de la page de partage marquée
  `mtm_medium=partage&mtm_source=natif`.
- **SHARE-03** — Étant donné un navigateur qui ne sait pas partager de fichiers, alors *Partager* ouvre les liens
  Facebook, X, LinkedIn, WhatsApp et e-mail, sans script tiers, et *Télécharger l'image* reste proposé.
- **SHARE-04** — La carte carrée d'une attribution montre le logo KPI, la pastille, les étoiles, le blason, le nom,
  le porteur (« #7 Théo Marchand » pour un joueur ; « #4 Jade L. » pour une mineure), la compétition et la date, les hashtags, l'adresse courte et le QR code, et **ne montre ni** taux de
  rareté, **ni** score, **ni** adversaire, **ni** lieu, **ni** explication.
- **SHARE-05** — Étant donné une médaille d'arbitre, alors la pastille dit « Médaille d'arbitre » (« Referee medal »
  en anglais) ; étant donné une porteuse, « Médaille de joueuse ».
- **SHARE-06** — Toute carte et tout texte de partage commencent leurs hashtags par `#KPI`, en français comme en
  anglais.
- **SHARE-07** — Le QR code d'une carte encode `https://www.kayak-polo.info/m/{jeton}?q={from}` (`&lang=en` en anglais) ;
  l'adresse écrite est `kayak-polo.info/m/{jeton}`, sans paramètre.
- **SHARE-08** — Les formats `square`, `story` et `og` ont exactement 1080 × 1080, 1080 × 1920 et 1200 × 630 px ;
  `og` n'a pas de QR code.

**Adresses, page de partage**

- **SHARE-09** — `/m/{jeton}?q={from}` répond 301 vers `/medals/share/{jeton}` marquée `mtm_campaign=medailles&mtm_medium=qr&mtm_source=carte&mtm_content={code}` ;
  `/m/{jeton}` sans `q`, vers la même page marquée `mtm_medium=carte&mtm_source=adresse`.
- **SHARE-10** — La page de partage rendue côté serveur porte `og:image` (carte `og` de sa langue), `og:title`,
  `og:image:alt`, `twitter:card=summary_large_image` et `robots=noindex, follow` ; elle n'est pas dans le sitemap.
- **SHARE-11** — Étant donné un recalcul de la saison qui conserve l'attribution, alors son jeton ne change pas et
  la page de partage montre la même médaille.
- **SHARE-12** — Étant donné une attribution disparue (match dévalidé, médaille retirée ou dépubliée), alors la carte
  répond 404 et la page de partage répond 200 avec « Cette médaille n'est plus attribuée » ; un jeton inconnu répond
  404.

**Vie privée**

- **SHARE-13** — Étant donné une joueuse de 14 ans dans la saison, alors sa carte, son texte de partage, sa page de
  partage (`og:title` compris) et la page « Dernières médailles » affichent « Jade L. » ; la feuille de match d'app2
  garde son nom complet.
- **SHARE-14** — Étant donné un joueur sans date de naissance, alors il est affiché comme un mineur.
- **SHARE-15** — Aucune réponse publique, image ou adresse ne contient de numéro de licence, de date de naissance ni
  de sexe.

**Ressources**

- **SHARE-16** — Une carte déjà en cache est servie sans appel à Gotenberg.
- **SHARE-17** — Étant donné deux demandes de cartes non en cache simultanées, alors un seul rendu de carte est envoyé
  à Gotenberg à la fois ; une carte qui n'est pas rendue en 5 s répond 302 vers l'image de repli de sa médaille.
- **SHARE-18** — Au-delà de 30 cartes non en cache par minute pour une même IP, la réponse est l'image de repli.
- **SHARE-19** — `app:medal-cards:prerender` rend la carte carrée française de chaque attribution ★★★ et plus des
  matchs validés depuis la veille, et seulement celles-là.

**Mesure**

- **SHARE-20** — Ouvrir la fenêtre envoie `Médaille / ouvrir / {code}` ; chaque action de partage envoie
  `Partage / {moyen} / {code}`.

**Dernières médailles**

- **LATEST-01** — Étant donné des médailles publiées sur app3 les week-ends du 6–7 et du 13–14 mars, alors
  `/medals/latest` montre d'abord le 13–14 mars, groupé par compétition avec ses liens compétition et événement,
  chaque médaille avec son porteur, son match lié à la feuille de match et un bouton *Partager*.
- **LATEST-02** — Une médaille non publiée sur app3, ou d'un match non validé, n'apparaît pas.
- **LATEST-03** — Le filtre *Arbitres* ne garde que les médailles d'arbitre ; *Rares seulement* ne garde que les ★★★
  et plus ; les filtres fonctionnent sans JavaScript.
- **LATEST-04** — Étant donné un week-end de plus de 50 médailles, alors *Rares seulement* est coché d'office au
  chargement.
- **LATEST-05** — `/en/medals/latest` affiche la même page en anglais (noms anglais seuls).
- **LATEST-06** — L'entrée « Dernières médailles » du menu Compétitions est masquée quand rien n'est publié (comme
  « Médailles », MED-MENU).
- **LATEST-07** — Le bloc « Médailles du week-end » de l'accueil montre au plus 6 médailles ★★★★ et plus du dernier
  week-end qui en a, et disparaît si aucune n'a été attribuée sur les 14 derniers jours.

## 15. Hors périmètre et questions

**Hors périmètre (lots suivants de l'étude)** : étiquettes de match et bilans (équipe, joueur, collection) — lot 2 ;
kit de communication dans app4, flux RSS — lot 3 ; podiums de compétition — lot 4 ; partage depuis les tableaux de
l'onglet Stats ; incrustations TV.

**Questions tranchées le 16/12/2026** :

| # | Question | Pourquoi | Proposition |
|---|---|---|---|
| Q-S1 | « Dernières médailles » dans le menu : lien à côté de « Médailles », ou sous-menu « Médailles » (troisième niveau) ? | [SITE_NAVIGATION.md](SITE_NAVIGATION.md) § 3 (validée) ne prévoit que deux niveaux dans le menu configuré (groupe → liens) ; l'étude v3 proposait un troisième niveau | ✅ **Un lien à côté de « Médailles et statistiques »**, sans troisième niveau |
| Q-S2 | Pages de partage en `noindex` ? | Nouveau choix de cette spec, non tranché dans l'étude | ✅ **Oui** |
| Q-S3 | Pastille « Médaille de joueuse » accordée au sexe de la licence ? | Nouveau choix de cette spec | ✅ **Oui** ; « Médaille de joueur » si le sexe est inconnu |
