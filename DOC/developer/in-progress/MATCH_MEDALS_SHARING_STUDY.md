# Étude : partager les médailles sur les réseaux sociaux et mesurer l'effet des partages

**Créé le** : 16 décembre 2026 — **Révisé le** : 16 décembre 2026 (v3 : cartes épurées, routes en anglais, page
« Dernières médailles » dans le sous-menu Médailles, Q9–Q11 tranchées ; v2 : décisions Q1–Q8, ressources serveur,
mineurs, `#KPI`, exemples de cartes) — **Statut** : ✅ Décisions prises (§ 13) ; spec
écrite : [FEATURE_MEDAL_SHARING.md](../../specs/public/FEATURE_MEDAL_SHARING.md) (aucun code)
**Liens** : [FEATURE_MATCH_MEDALS.md](../../specs/public/FEATURE_MATCH_MEDALS.md) (le § 11 range les « badges
partageables » hors périmètre : cette étude les prépare), [FEATURE_ANALYTICS.md](../../specs/public/FEATURE_ANALYTICS.md)
§ 6.6 (campagnes et QR codes), [PLAN_COMMUNICATION_SAISON_2027.md](PLAN_COMMUNICATION_SAISON_2027.md) § 2 et § 3.4
(révélation des médailles la semaine du 15 mars 2027, objectif O7), [PDF_GOTENBERG.md](../../specs/PDF_GOTENBERG.md).

## 1. Objectif

Un joueur, une équipe ou un arbitre qui obtient une médaille doit pouvoir **la montrer** en deux gestes : un clic sur
le blason ouvre une **carte** propre, à l'image de KPI, qu'il **partage** sur Instagram, Facebook, WhatsApp… Chaque
partage doit ramener du monde vers KPI, et ce retour doit se **mesurer** dans Matomo.

Ce que l'on attend :

1. **Fierté et viralité** : la médaille devient un contenu que les joueurs, les clubs et les familles publient
   eux-mêmes, à chaque journée (relais naturel du plan de communication, objectif O7).
2. **Retour vers KPI** : chaque carte porte le logo, une adresse lisible et un **QR code** (Instagram n'a pas de lien
   cliquable dans une publication).
3. **Mesure** : savoir combien de cartes sont ouvertes, partagées, par quel moyen, et combien de visites elles
   rapportent, médaille par médaille.

## 2. Ce qui existe déjà et que l'on réutilise

| Brique | Où | Réutilisation |
|---|---|---|
| Médailles calculées et publiées par surface | api2, `kp_match_medal`, `GET /game-sheet/{id}`, `GET …/team/{teamId}/medals`, `GET /team/{id}/medals` | Données de la carte, règles de publication (app2 / app3) inchangées |
| Blason (écu, couleur de famille, filigrane « KPI », étoiles au-dessus) | composants `MedalShield` d'app2 et d'app3, pictogrammes SVG servis par api2 (`/api2/medals/icons/{code}.svg`) | Pièce centrale de la carte, sans nouveau dessin |
| Étoiles de rareté, noms doubles, explications rendues avec les seuils | `GET /medals/catalog` | Texte de la carte (« ★★★★ — obtenue par 1,5 % des équipes ») |
| Rendu HTML → document par Chromium | api2 + Gotenberg (`GotenbergClient`, route `convert/html`), charte copiée (`make pdf_tokens_sync`), polices et logos | Gotenberg offre aussi la route **`/forms/chromium/screenshot/html`** : même gabarit, sortie **PNG** |
| QR code marqué Matomo | api2 `PdfQrCode::tracked()`, app2 `utils/campaignLinks.ts` (`EventQrCode.vue`, logo au centre) | Même principe, nouvelle source `carte-medaille` |
| Partage d'un article | app3 `NewsShare.vue` : Web Share API, sinon liens réseaux sans script tiers, événement Matomo `Partage` | Même composant généralisé (fichier image en plus) |
| Balises Open Graph | app3 SSR (`useSiteSeo`, `ogImage` par article d'actualité) | Aperçu riche des liens partagés |
| Limiteur de débit public | api2 `PublicPdfThrottle` (30 / min) | Même protection pour le rendu des cartes |

**Contrainte structurante** : app2 est générée en statique (`ssr: false`). Une page d'app2 ne peut pas donner
d'aperçu propre à une médaille (Facebook, WhatsApp, LinkedIn lisent les balises `og:*` du HTML sans exécuter le
JavaScript). L'**adresse partagée** doit donc être une page **app3** (SSR), même quand le partage part d'app2.

## 3. Ce qui se partage

| # | Objet | Porteur | Exemple | Lot |
|---|---|---|---|---|
| P1 | **Médaille de match d'un joueur** | joueur (nom, n°, équipe) | « Triplé consécutif · Natural Hat-trick — Léa M. (n° 7, Acigné) — Acigné 6–4 Thury, N1D J1 » | 1 |
| P2 | **Médaille de match d'une équipe** | équipe | « Cage inviolée · Clean Sheet — Saint-Omer » | 1 |
| P3 | **Médaille d'arbitre** | arbitre désigné | « Match couperet · Knockout — arbitré par … » | 1 (publiée en mai) |
| P4 | **Étiquette de match** | le match | « Suspense · Thriller — Acigné 6–5 Thury » | 2 |
| P5 | **Bilan d'une équipe ou d'un joueur** sur un événement / une saison | équipe, joueur | points, médailles les plus rares, « Collection 9 / 19 » (§ 13.7, fin de saison) | 2 |
| P6 | **Médaille « à débloquer »** (★★★★★ sans titulaire, vague 1 bis) | aucun | teaser du compte KPI : « Personne ne l'a encore » | 3 (kit com) |
| P7 | **Podium de compétition** (titres, 2ᵉ, 3ᵉ places, `TeamMedalTally` d'app3) | équipe | « Champion de France N1H 2027 » | 4 (à confirmer) |

**Recommandation** : commencer par **P1 à P3** (une attribution précise sur un match précis), qui portent toute
l'émotion et toutes les données. Les bilans (P5) arrivent en fin de groupe ou de saison, au moment où la collection
est publiée.

## 4. Parcours proposé

```
 Blason (app2 feuille de match / page équipe, app3 fiche équipe / onglet Stats)
   │ clic ou toucher (aujourd'hui : info-bulle seulement)
   ▼
 Fenêtre « Médaille » : aperçu de la carte (format carré), explication, rareté
   │  [Partager]  [Télécharger l'image]  [Copier le lien]   format : ◉ carré ○ story
   ▼
 Partage natif (mobile) : image + texte + lien → Instagram, Facebook, WhatsApp, Messenger…
 Sur ordinateur : téléchargement de l'image, liens Facebook / X / LinkedIn / e-mail (lien seul)
   ▼
 Le public voit la publication → scan du QR code ou clic sur le lien
   ▼
 Page d'atterrissage app3 /medals/share/… : la carte, l'explication, le match,
 liens vers la feuille de match (app2), la fiche équipe (app3), « Installer l'application »
```

Points de détail :

- Le clic sur un blason **ne doit pas casser** l'info-bulle actuelle : sur ordinateur, survol = info-bulle, clic =
  fenêtre ; sur mobile, toucher = fenêtre (qui contient l'explication, donc l'info-bulle n'est plus utile).
- Les tableaux denses (colonnes de blasons de 40 px de *Médailles des équipes*) ne deviennent pas cliquables cellule
  par cellule au lot 1 : le partage part de la **feuille de match** et des **pages équipe** (app2, app3), où chaque
  blason correspond à une attribution identifiable. Un compteur « ×3 » ouvre la liste des trois matchs, chacun
  partageable.
- **Partage natif avec image** : `navigator.share({ files: [png], text, url })` (Web Share API niveau 2) est
  disponible sur Android (Chrome) et iOS (Safari, PWA comprise). C'est **le seul chemin vers Instagram depuis le web**
  (Instagram n'a pas d'adresse de partage). Il faut tester `navigator.canShare({ files })` et basculer sinon sur
  « Télécharger l'image ».
- **Facebook, X, LinkedIn, WhatsApp web** ne prennent qu'une **adresse** : ils affichent l'aperçu de la page
  d'atterrissage grâce à son `og:image` (la carte au format paysage). D'où une seule image, servie par une adresse
  stable, utilisée à la fois comme fichier partagé et comme aperçu.
- Texte proposé avec le partage (modifiable par l'utilisateur dans l'application cible) :
  « 🏅 Triplé consécutif · Natural Hat-trick pour Léa M. en N1D ! #KPI #médaillesKPI #kayakpolo » + l'adresse.
- **`#KPI` systématique** (décision du 16/12/2026) : en tête des hashtags de **toutes** les cartes et de **tous** les
  textes de partage, en français comme en anglais ; suivi de `#médaillesKPI #kayakpolo` (FR) ou
  `#KPImedals #canoepolo` (EN), comme dans le plan de communication.

## 5. La carte

### 5.1 Contenu

**Principe (décision du 16/12/2026) : une grosse médaille, peu de texte.** La carte se lit en une seconde sur un
téléphone ; tout le détail (score, adversaire, rareté chiffrée, explication) est sur la page de partage, à un scan
ou un clic.

| Zone | Contenu | Remarque |
|---|---|---|
| Haut | **Logo KPI** (pictogramme de l'arbitre + « KPI » en bleu KPI de la charte `#357b9c`, [logo-kpi.png](medal-sharing/logo-kpi.png)) à gauche ; **pastille** de la couleur de la famille à droite : *Médaille de joueur / de joueuse / d'équipe / d'arbitre*, *Étiquette de match* ; bandeau de la couleur de la famille | Pas de « kayak-polo.info » à côté du logo : l'adresse courte en bas le dit déjà. La pastille est indispensable à certaines médailles (*Knockout* ne dit rien sans « Médaille d'arbitre ») ; au masculin ou au féminin selon le porteur. Le pictogramme seul reste au centre du QR code, où il faut un carré |
| Centre | **Blason très grand** (400 px sur 1080 en carré, 560 px en story), **étoiles** au-dessus | Les étoiles suffisent à dire la rareté |
| Titre | **Nom double** « Triplé consécutif » + « Natural Hat-trick » en plus petit (FR) ; nom anglais seul en EN | Règle d'appellation inchangée |
| Porteur | Joueur : prénom et nom (**prénom + initiale pour un mineur**, § 9) puis son club ; équipe : nom + **logo du club** (initiales à défaut) ; arbitre : nom ; étiquette : les deux équipes | Pas de numéro de maillot ; pas de photo de personne |
| Contexte | **Compétition** (libellé lisible, « Nationale 1 Hommes ») **et date**, sur une ligne | Ni score, ni adversaire, ni journée, ni lieu |
| Bas | `#KPI #médaillesKPI #kayakpolo`, adresse courte `kayak-polo.info/m/7Kx2Qa`, **QR code** (logo KPI au centre) | Règle ANA-19/20 : adresse écrite propre, adresse encodée marquée (§ 7, § 8.2) |

**Retiré des cartes** : la rareté chiffrée (« obtenue par 1,6 % des joueurs », gardée sur la page de partage et dans
l'aperçu au survol des sites), le match et le score, le lieu, le numéro de maillot, l'explication, la légende du QR code. Le texte de partage (§ 4) peut porter l'adversaire et le score, car
il est modifiable par celui qui partage.

### 5.2 Formats

| Format | Taille | Usage |
|---|---|---|
| **Carré** (par défaut) | 1080 × 1080 | Publication Instagram / Facebook, WhatsApp |
| **Story** | 1080 × 1920 | Stories Instagram / Facebook (QR plus grand, zone sûre de 250 px en haut et en bas) |
| **Paysage** | 1200 × 630 | `og:image` de la page d'atterrissage (aperçu Facebook, X, LinkedIn, WhatsApp, Slack) |

Thème clair uniquement (une image partagée ne suit pas le thème de celui qui la regarde). Langue : celle de
l'interface au moment du partage (`/en/…` pour l'anglais).

### 5.3 Exemples (maquettes, données fictives)

Générés par [medal-sharing/build_cards.mjs](medal-sharing/build_cards.mjs) avec la charte réelle (Agency FB,
Raleway, couleurs des familles, blason et pictogrammes servis par api2, logo KPI, QR code lisible). Les noms, clubs,
scores et taux sont **inventés** ; le bandeau « Maquette » ne figure pas sur les vraies cartes.

| Carte | Format | Ce qu'elle montre |
|---|---|---|
| [Joueur](medal-sharing/carte-joueur-carre.png) | carré 1080 × 1080 | Médaille de joueur majeur : nom complet, club, compétition et date |
| [Joueuse mineure](medal-sharing/carte-joueur-mineur-carre.png) | carré | Prénom + initiale (« Jade L. »), compétition « Esprit sportif » |
| [Équipe](medal-sharing/carte-equipe-story.png) | story 1080 × 1920 | Médaille d'équipe, initiales du club faute de logo, QR code plus grand, zones sûres en haut et en bas |
| [Arbitre, en anglais](medal-sharing/carte-arbitre-apercu-en.png) | paysage 1200 × 630 (`og:image`) | Aperçu d'un lien sur Facebook, X, WhatsApp ; pas de QR code (le lien est cliquable) |
| [Étiquette de match](medal-sharing/carte-etiquette-carre.png) | carré | *Suspense · Thriller* (lot 2) |

![Carte de joueur, format carré](medal-sharing/carte-joueur-carre.png)

## 6. Rendu de l'image : trois options

| | A. Dans le navigateur | **B. Par api2 avec Gotenberg (recommandée)** | C. Module Nuxt OG image dans app3 |
|---|---|---|---|
| Principe | Le composant dessine la carte en canvas ou en SVG puis l'exporte en PNG (bibliothèque type `html-to-image`, ou canvas à la main comme `EventQrCode.vue`) | `GET /api2/medals/cards/{clé}.png?format=square\|story\|og&lang=fr` : gabarit Twig + charte PDF, capture par la route `screenshot/html` de Gotenberg, PNG mis en cache sur disque | `nuxt-og-image` (Satori) génère les images côté serveur app3 |
| Aperçu Facebook / WhatsApp | ❌ impossible (pas d'adresse d'image) | ✅ même image pour le fichier et l'`og:image` | ✅ pour app3 seulement |
| app2 et app3 | deux implémentations (pas de layer partagé avant la phase 6) | ✅ **une seule**, appelée par les deux | ❌ app2 devrait appeler app3 |
| Fidélité au blason, polices | moyenne (polices et SVG à embarquer dans le canvas, rendu variable selon le navigateur) | ✅ Chromium, charte et polices déjà servies aux PDF | moyenne (Satori ne gère qu'un sous-ensemble de CSS) |
| Dépendance nouvelle | une bibliothèque npm par app | aucune (Gotenberg et `endroid/qr-code` déjà là) | un module Nuxt |
| Coût serveur | nul | un rendu par carte et par format (~0,5 à 1 s), puis cache | rendu à la demande |
| Kit de communication (lot 3) | ❌ | ✅ rendu par lot depuis l'admin | ❌ |

**Décision (16/12/2026) : B.** Une seule source de vérité, l'aperçu des liens fonctionne, le gabarit réutilise la
charte et le QR code des PDF, et l'admin peut produire les visuels de la révélation. Une image n'est rendue que pour
une attribution **publiée sur au moins une surface** (404 sinon).

### 6.1 Impacts sur les ressources du serveur

**Le contexte** ([PDF_GOTENBERG.md](../../specs/PDF_GOTENBERG.md), mesures du 27/10/2026) : le VPS a **2 cœurs** et
7,8 Gio de RAM (≈ 4 Gio libres), 56 Go de disque libres. Gotenberg y est réglé pour ne jamais gêner le reste :
**1 rendu à la fois**, file de **10** demandes au plus, plafonds **1 CPU** et **1 Gio** (prod), demi-cœur en préprod.
**Le CPU est la ressource rare, pas la mémoire.** Les cartes partageraient cette file avec les PDF.

**Mesures sur les maquettes** (§ 5.3, Chromium local, 4 cœurs) : 5 cartes en **1,3 s** navigateur compris, soit
0,15 à 0,25 s par carte une fois Chromium lancé. Sur le VPS, avec l'envoi des polices et du gabarit à Gotenberg et le
plafond d'un cœur, compter **0,5 à 1,5 s par rendu** (à mesurer en préprod). Poids des fichiers :

| Format | PNG brut (maquette, fond dégradé) | **JPEG qualité 88** | WebP 88 |
|---|---:|---:|---:|
| Carré 1080 × 1080 | 580 Ko | **≈ 125 Ko** | 60 Ko |
| Story 1080 × 1920 | 970 Ko | **≈ 170 Ko** | 75 Ko |
| Paysage 1200 × 630 | 280 Ko | **≈ 75 Ko** | 35 Ko |

Le **JPEG** est retenu pour les fichiers partagés et l'`og:image` : Instagram et certains robots d'aperçu acceptent mal
le WebP. Le PNG brut est trop lourd (un fond plat le réduirait, mais le JPEG reste 4 à 5 fois plus léger).

**Volumes attendus** : environ 1 000 matchs éligibles par saison ; les vagues du plan de communication publient de
l'ordre de **30 médailles pour 100 matchs** à la révélation, puis **≈ 200 pour 100 matchs** une fois les ★★ publiées,
soit **2 000 à 2 500 attributions publiées par saison**.

| Scénario | Rendus | CPU (1 cœur) | Disque |
|---|---:|---:|---:|
| Tout pré-rendre (3 formats × 2 langues) | ≈ 15 000 / saison | ≈ 4 h | ≈ 1,8 Go |
| **Rendu à la première demande, puis cache** (retenu) | quelques centaines / saison (cartes réellement ouvertes) | quelques minutes | < 100 Mo |
| Pic : lundi de la révélation, 500 ouvertures en 1 h, toutes différentes | 500 | ≈ 8 min sur l'heure | ≈ 60 Mo |
| Robots qui suivent les pages de partage | 0 de plus | — | — |

**Risques et parades** :

| Risque | Parade proposée |
|---|---|
| Un pic de cartes **retarde ou refuse (503) les PDF** (même file Gotenberg) | Au plus **un rendu de carte à la fois** (verrou Symfony Lock) : la carte attend, le PDF passe ; délai d'attente court (5 s), puis réponse de repli (ligne suivante) |
| Rendu indisponible ou trop lent | **Image de repli par médaille** (≈ 50 images, une par élément du catalogue, générées au déploiement) : la page de partage et son aperçu marchent toujours, sans porteur ni match |
| Rendus en boucle par des robots ou un abus | Cache disque (une attribution n'est jamais rendue deux fois dans le même format et la même langue) ; limiteur de débit par IP comme `PublicPdfThrottle` (30 / min) ; seules les attributions publiées existent ; pages de partage hors sitemap ; le robot de Facebook ne télécharge l'`og:image` qu'une fois par adresse |
| Cache qui grossit sans fin | Fichiers dans `var/` d'api2 (pas dans les médias sauvegardés) ; clé = jeton + format + langue + `computed_at` de la saison (un recalcul rend les anciennes images inutiles) ; purge des fichiers non lus depuis 90 jours par le cron existant |
| Pré-rendu pour la révélation | **Retenu (Q11)** : rendre la nuit, par lot et un à un, le **carré français** des médailles ★★★ et plus des matchs validés dans la journée (≈ 30 par journée de championnat) |
| Préprod | Gotenberg préprod bridé à un demi-cœur : les tests de charge se font là sans toucher la prod |

**Mémoire et autres conteneurs** : rien de plus pour Gotenberg (plafond inchangé) ; api2 ne fait que transmettre ;
app3 rend la page de partage côté serveur, mise en cache comme les autres pages (cache LRU borné, cf.
[APP3_LOAD_BOTS_STUDY.md](APP3_LOAD_BOTS_STUDY.md)) ; la bande passante sortante reste modeste (≈ 125 Ko par carte
ouverte).

**Plan B si la file Gotenberg se révèle trop chargée** (mesure en préprod puis en prod) : écrire le gabarit en **SVG**
et le convertir en image sans navigateur (`resvg` ou Imagick : ≈ 50 ms, quelques Mo de mémoire, aucune file). Le prix :
retour à la ligne des textes et polices à gérer soi-même. À ne faire que si la mesure le justifie.

## 7. Adresse stable d'une attribution

`kp_match_medal.id` ne convient pas : un recalcul de saison supprime et réécrit les lignes, l'identifiant change et
tous les liens déjà partagés casseraient. Proposition : une **clé naturelle** de l'attribution, stable tant que la
feuille de match ne change pas :

- `{match_id}-{code}-{portée}-{porteur}-{rang}` où *porteur* = côté (A/B) pour une équipe, **identifiant public
  opaque** du joueur ou de l'arbitre (le même que `scorers`, jamais le numéro de licence), et *rang* l'occurrence
  (deux buts en supériorité = deux attributions) ;
- associée à un **jeton court** aléatoire (6 caractères, ex. `7Kx2Qa`), créé au premier partage et conservé dans une
  petite table (`kp_medal_share` : jeton, clé naturelle, date ; migration Doctrine). Un jeton court garde le QR code
  **peu dense**, donc lisible de loin sur une story.

Adresses (Q3, validée) :

| Adresse | Rôle |
|---|---|
| `kayak-polo.info/m/{jeton}` | Adresse **courte**, écrite sur la carte et encodée dans le QR code (`?q` en plus) ; app3 répond **301** vers la page de partage, avec la campagne (§ 8.2) |
| `/medals/share/{jeton}` (+ `/en/medals/share/{jeton}`) | Page de partage d'app3 (rendue côté serveur, balises `og:*`) |

Si l'attribution disparaît (match dévalidé, médaille retirée, seuil changé), la page **ne fait pas
d'erreur** : elle affiche « Cette médaille n'est plus attribuée » avec la feuille de match et la page `/medals`, et
garde son `og:image` générique KPI. Pas de `noindex` imposé, mais pas de sitemap non plus (pages de partage, pas de
contenu de fond).

## 8. Mesure (Matomo)

### 8.1 Trois étapes à compter

| Étape | Comment | Où le lire |
|---|---|---|
| 1. **Ouverture** de la carte | Événement `Médaille / ouvrir / {code}` (app2, app3) | Événements, par médaille |
| 2. **Partage** | Événement `Partage / natif \| facebook \| x \| linkedin \| whatsapp \| email \| copie \| telechargement / {code}` (format en valeur : 1 carré, 2 story) | Événements ; la Web Share API ne dit **pas** quelle application a été choisie : « natif » reste agrégé |
| 3. **Retour** sur KPI | Campagne dans l'adresse (§ 8.2) + référent (Matomo classe `l.facebook.com`, `instagram.com`, `t.co`… dans *Réseaux sociaux*) | Acquisition › Campagnes, *Réseaux sociaux* |

### 8.2 Marquage des adresses

Cohérent avec § 6.6 de FEATURE_ANALYTICS et le plan de communication (`mtm_content=medailles*`) :

| Adresse | Paramètres |
|---|---|
| **QR code** de la carte | encode `kayak-polo.info/m/{jeton}?q` ; la redirection 301 d'app3 ajoute `mtm_campaign=medailles&mtm_medium=qr&mtm_source=carte&mtm_content={code}&mtm_keyword={app2\|app3}` |
| Adresse courte **tapée** à la main (sans `?q`) | la redirection ajoute `mtm_medium=carte&mtm_source=adresse` (lue sur une image republiée) |
| **Lien** partagé (texte du partage, liens réseaux, copie) | `mtm_campaign=medailles&mtm_medium=partage&mtm_source={natif\|facebook\|x\|…}&mtm_content={code}&mtm_keyword={app2\|app3}` |
| Adresse **écrite** sur la carte | aucune (règle ANA-19/20) |
| Publications du compte KPI (lot 3) | leur campagne du plan (`saison2027` / `euro2027`), `mtm_content=medailles-{code}` |

`mtm_content` = **code de la médaille** (et non le jeton) : on veut savoir *quelle médaille* fait revenir le public,
et Matomo reste lisible (≈ 40 valeurs). Le jeton est déjà dans l'URL de la page vue, pour qui veut descendre au détail.

### 8.3 Objectifs et tableau de bord

- **Objectif Matomo** « Arrivée par une médaille » : visite de la campagne `medailles` ; conversion secondaire :
  visite de la feuille de match ou installation d'app2 (`mtm_campaign=pwa` dans la même semaine, au mieux indicatif,
  sans cookie).
- **Segment** `campagne = medailles` et tableau de bord dédié : ouvertures → partages → visites, par médaille, par
  source, par semaine (à lire après chaque vague du plan de com).
- Indicateurs proposés pour O7 : taux de partage (partages / ouvertures), visites rapportées par partage, part des
  visites de la semaine de révélation venant de `medailles`.

### 8.4 Limites assumées

- Sans cookie (choix CNIL du § 7 d'ANALYTICS), une personne qui scanne puis revient le lendemain compte deux fois ;
  on mesure des **visites**, pas des personnes.
- Une image téléchargée puis republiée sans le lien ne se mesure que par le **QR code** : c'est sa raison d'être.
- Les « likes », vues et partages *sur* Instagram ou Facebook ne remontent pas dans KPI ; seuls les comptes KPI les
  voient (statistiques natives des réseaux), à reporter à la main dans le bilan du plan de com.

## 9. Vie privée et règles de diffusion

| Sujet | Proposition |
|---|---|
| Données affichées | Uniquement ce qui est déjà public sur la feuille de match (nom, numéro, équipe, score) ; **jamais** de numéro de licence, de date de naissance ni de photo de personne |
| Joueurs mineurs | **Décidé (Q2, 16/12/2026) : prénom + initiale du nom** (« Jade L. ») sur la carte, le texte de partage, la page de partage, son `og:title` et la page « Dernières médailles » (§ 10.1). Mineur = âge atteint dans la saison inférieur à 18 ans, selon la règle des catégories d'âge déjà codée dans api2 (saison − année de naissance, `kp_licence.Naissance`) ; la date de naissance ne sort jamais d'api2. Date de naissance inconnue : traité comme mineur (prudence). Vaut pour les joueurs et pour les arbitres mineurs |
| Qui partage | Toute personne qui voit la médaille (pas de connexion : app2 n'en a pas). L'image ne révèle rien de plus que la page publique |
| Retrait | Une médaille retirée ou un match dévalidé rend la carte indisponible (§ 7) ; une demande d'effacement d'un joueur (anonymisation) doit aussi vider le cache des images (à prévoir dans la procédure RGPD existante) |
| Scripts tiers | Aucun bouton « J'aime » ni SDK Facebook : de simples liens, comme `NewsShare.vue` |

## 10. Surfaces

| Surface | Où | Lot |
|---|---|---|
| **app2** | Feuille de match (bloc Médailles, ligne des arbitres), page équipe (médailles de l'équipe et des joueurs, compteur « ×n » → liste des matchs) | 1 |
| **app3** | Fiche équipe (« Médailles de la saison »), page d'atterrissage, page `/medals` (lien « Partager » sur les médailles à débloquer, pour le compte KPI) | 1 (atterrissage, fiche équipe), 3 (`/medals`) |
| **app3**, onglet Stats | *Médailles des joueurs* dépliée (un clic sur le joueur montre ses médailles nommées, § 13.21) : chaque nom devient partageable | 2 |
| **app3**, nouvelle page | **Dernières médailles** (§ 10.1) | 1 |
| **app4** | Opérations › Médailles : « Kit de révélation » — choisir une journée, obtenir en lot les cartes des médailles les plus rares (carré + story) pour les comptes KPI | 3 |
| Incrustations TV | Hors sujet (la spec les repousse) | — |

### 10.1 Page app3 « Dernières médailles »

**Oui, c'est faisable et c'est un bon complément** : la page donne une vitrine à chaque journée, un point d'entrée
pour les publications du compte KPI (« toutes les médailles du week-end ») et des liens vers les compétitions et
les événements. Elle ne demande aucune donnée nouvelle.

**Adresse** : `/medals/latest` (+ `/en/medals/latest`) : les routes d'app3, comme celles d'app2 et d'app4, sont en
anglais ; seul le libellé est traduit (« Dernières médailles » / « Latest medals »).

**Accès, sans nouvelle entrée dans le menu principal** (décision du 16/12/2026) :

- Menu **Compétitions** : l'entrée **Médailles** devient un **sous-menu** à deux liens, *Comment ça marche*
  (`/medals`, la page d'explications actuelle) et *Dernières médailles* (`/medals/latest`). La règle MED-MENU
  s'applique au sous-menu entier : il est masqué tant qu'aucun élément n'est publié. À vérifier dans la spec
  SITE_NAVIGATION : le menu configuré (`app/utils/navigation.ts`) a aujourd'hui des groupes à un seul niveau ; les
  sous-entrées (`subLinks`) n'existent que pour le menu éditorial, il faut donc les ouvrir aux entrées configurées
  (ou, à défaut, deux liens côte à côte dans le groupe Compétitions).
- Page `/medals` : un lien « Voir les dernières médailles » en tête.
- **Accueil** : bloc « Médailles du week-end » (Q10, retenu), 3 à 6 médailles ★★★★ et plus, lien « Toutes les
  médailles », à partir de la révélation.

**Contenu** (maquette à faire avec la spec) :

```
 Dernières médailles                                   [Saison 2027 ▾]
 Filtres : (Tout) (Joueurs) (Équipes) (Arbitres) (Étiquettes)   ☐ Rares seulement (★★★ et plus)

 ▸ Week-end du 13–14 mars 2027
   N1H · Journée 1 — Ville-sur-Lac            → compétition (app3) · événement (app3)
     [blason ★★★★] Triplé consécutif   Théo Marchand (n° 7, Club Exemple)
                   Club Exemple 7–5 Rivière Sud · 13/03          → feuille de match (app2)   [Partager]
     [blason ★★★★] Cage inviolée       Club Exemple
                   Club Exemple 4–0 Étang Bleu · 14/03           → feuille de match (app2)   [Partager]
   Championnat U15 · Esprit sportif — Lac-Bleu
     [blason ★★★]  Infériorité         Jade L. (n° 4, Club Exemple)  …
 ▸ Week-end du 6–7 mars 2027 …
                                                    [Médailles plus anciennes]
```

| Règle | Proposition |
|---|---|
| Ce qui est listé | Attributions **publiées sur app3** des matchs validés, avec les médailles d'arbitre et (lot 2) les étiquettes ; rien avant la révélation, puisque rien n'est publié |
| Ordre | Par **week-end** (date du match), le plus récent d'abord ; dans un week-end, par compétition (ordre habituel du site), puis de la plus rare à la plus courante |
| Liens | Compétition → onglet Stats ou Matchs d'app3 ; événement → page événement d'app3 ; match → feuille de match d'app2 ; équipe → fiche équipe d'app3 ; chaque ligne a son bouton **Partager** (§ 4) |
| Volume | Les médailles ★ ne sont pas publiées ; la case « Rares seulement » (★★★ et plus) est cochée par défaut si un week-end dépasse 50 lignes ; pagination « plus anciennes » par curseur |
| Mineurs | Prénom + initiale (§ 9) |
| Données | Un endpoint public `GET /medals/latest?surface=app3&season=&scope=&min_stars=&before=` (liste plate triée, le regroupement se fait dans app3), même règles que les autres endpoints de médailles (§ 6.4 de la spec : pas de licence, identifiant public opaque) |
| Charge | Page rendue côté serveur et mise en cache comme les autres pages d'app3 ; requête indexée sur la date du match et `kp_match_medal` ; purge du cache quand des matchs sont validés (même mécanisme que la publication du CMS) ou durée de cache courte (5 min) |
| Mesure | Page vue Matomo ; clics « Partager » comptés comme au § 8 avec `mtm_keyword=dernieres` |
| Flux | En option (lot 3) : flux RSS des médailles ★★★★ et plus, pour les clubs et les comptes qui republient |

## 11. Découpage proposé

| Lot | Contenu | Pourquoi maintenant |
|---|---|---|
| **1 — Carte et partage** | Spec (amendement § 14 de FEATURE_MATCH_MEDALS ou spec dédiée), endpoint de rendu api2 (carré, story, paysage) avec cache, verrou et images de repli (§ 6.1), jeton court et redirection `/m/`, page de partage app3 avec `og:*`, fenêtre « Médaille » + partage dans app2 (feuille de match, page équipe) et app3 (fiche équipe), règle des mineurs, événements et campagne Matomo | Prêt pour la **révélation de la semaine du 15 mars 2027** : les joueurs médaillés de la J1 deviennent les premiers relais |
| **1 bis — Dernières médailles** | Page app3 du § 10.1 (`/medals/latest`), endpoint `GET /medals/latest`, sous-menu Médailles du menu Compétitions, bloc « Médailles du week-end » de l'accueil | Même échéance si possible : c'est la page que le compte KPI mettra en lien le jour de la révélation |
| **2 — Bilans** | Étiquettes de match, bilan équipe/joueur (points, médailles les plus rares), collection de fin de saison, partage depuis l'onglet Stats | Vague 2 (avril) et fin de saison |
| **3 — Kit de communication** | Rendu par lot dans app4, cartes « à débloquer », tableau de bord Matomo | Vagues du plan de com, arbitres en mai |
| **4 — Podiums** | Cartes « Champion de France », 2ᵉ, 3ᵉ (P7) à partir des classements | Finales de fin de saison ; à confirmer (Q5) |

Pour le lot 1, une estimation grossière : 1 gabarit Twig + 1 endpoint api2, 1 page app3, 1 composant fenêtre par app
(app2, app3), les tests (TDD sur les critères), la doc utilisateur — de l'ordre d'une à deux semaines. Le lot 1 bis
ajoute 3 à 5 jours.

## 12. Ébauche de critères d'acceptation (lot 1, à reprendre dans la spec)

- **SHARE-01** — Étant donné une médaille de joueur publiée sur app2, quand on touche son blason sur la feuille de
  match, alors une fenêtre montre la carte carrée avec le nom double, les étoiles, le joueur, le match et un bouton
  *Partager*.
- **SHARE-02** — Étant donné un navigateur qui accepte le partage de fichiers, quand on choisit *Partager*, alors la
  feuille de partage du système reçoit l'image PNG, un texte et l'adresse de la page d'atterrissage marquée
  `mtm_campaign=medailles&mtm_medium=partage&mtm_source=natif`.
- **SHARE-03** — Étant donné un navigateur sans partage de fichiers, alors *Télécharger l'image* et *Copier le lien*
  sont proposés à la place.
- **SHARE-04** — Le QR code de la carte encode `kayak-polo.info/m/{jeton}?q`, qui redirige (301) vers la page de
  partage marquée `mtm_medium=qr&mtm_source=carte&mtm_content={code}` ; l'adresse écrite sur la carte est
  `kayak-polo.info/m/{jeton}`, sans paramètre.
- **SHARE-05** — La page d'atterrissage rendue côté serveur porte `og:image` = carte paysage 1200 × 630,
  `og:title` = nom de la médaille et porteur, `twitter:card` = `summary_large_image`.
- **SHARE-06** — Étant donné un recalcul de la saison qui conserve l'attribution, alors l'adresse partagée avant le
  recalcul affiche toujours la même médaille.
- **SHARE-07** — Étant donné une attribution retirée (match dévalidé, médaille retirée ou non publiée), alors
  l'image répond 404 et la page d'atterrissage affiche « Cette médaille n'est plus attribuée » sans erreur.
- **SHARE-08** — Aucune image, adresse ni réponse ne contient de numéro de licence.
- **SHARE-09** — Ouvrir la fenêtre envoie l'événement `Médaille / ouvrir / {code}` ; chaque action de partage envoie
  `Partage / {moyen} / {code}`.
- **SHARE-10** — Toute carte et tout texte de partage, en français comme en anglais, commencent leurs hashtags par
  `#KPI`.
- **SHARE-11** — Étant donné une joueuse de 14 ans dans la saison, alors sa carte, son texte de partage, sa page de
  partage (`og:title` compris) et la page « Dernières médailles » affichent « Jade L. » ; étant donné un joueur sans
  date de naissance connue, alors il est traité de même.
- **SHARE-12** — Étant donné 600 demandes d'images différentes en une heure, alors aucun PDF public n'attend
  derrière plus d'un rendu de carte, et une carte qui ne peut pas être rendue en 5 s est remplacée par l'image de
  repli de sa médaille.
- **LATEST-01** — Étant donné des médailles publiées sur app3 les week-ends du 6 et du 13 mars, alors
  `/medals/latest` montre d'abord le 13 mars, groupé par compétition, chaque médaille avec un lien vers sa
  compétition, son événement, la feuille de match et un bouton *Partager*.
- **LATEST-02** — Une médaille non publiée sur app3, ou d'un match non validé, n'apparaît pas.

## 13. Décisions et questions restantes

| # | Sujet | Décision (16/12/2026) |
|---|---|---|
| Q1 | Rendu de l'image | **api2 + Gotenberg** (§ 6), avec les parades du § 6.1 |
| Q2 | Joueurs mineurs | **Prénom + initiale** (§ 9) |
| Q3 | Adresses | Routes en anglais : `/medals/share/{jeton}`, `/en/medals/share/{jeton}`, adresse courte `/m/{jeton}` (§ 7) |
| Q4 | Campagne Matomo | `medailles`, permanente (§ 8.2) |
| Q5 | Podiums de compétition | Oui, lot 4 |
| Q6 | Logo du club sur la carte d'équipe | Oui ; initiales du club à défaut |
| Q7 | Format story | Dès le lot 1 |
| Q8 | Échéance du lot 1 | Révélation, semaine du 15 mars 2027 : spec en janvier, préprod fin février |
| — | Hashtags | **`#KPI` sur toutes les cartes et tous les textes de partage** (§ 4) |
| — | Page « Dernières médailles » | `/medals/latest`, sous-menu Médailles du menu Compétitions, lot 1 bis (§ 10.1) |
| — | Contenu des cartes | Grosse médaille, peu de texte : ni rareté chiffrée, ni match, ni score ; compétition et date ; « KPI » seul à côté du logo (§ 5.1) |
| Q9 | Règle des mineurs sur la feuille de match d'app2 | **Non** : la règle ne vaut que pour les cartes, la page de partage et la page « Dernières médailles » |
| Q10 | Bloc « Médailles du week-end » sur l'accueil d'app3 | **Oui**, à partir de la révélation (§ 10.1) |
| Q11 | Pré-rendu de nuit des cartes ★★★ et plus | **Oui** (§ 6.1) |

Plus de question ouverte : la suite est la spec (amendement de FEATURE_MATCH_MEDALS ou spec dédiée), avec la
maquette de la page « Dernières médailles ».
