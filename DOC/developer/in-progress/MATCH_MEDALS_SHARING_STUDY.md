# Étude : partager les médailles sur les réseaux sociaux et mesurer l'effet des partages

**Créé le** : 16 décembre 2026 — **Statut** : 📝 Proposition à discuter (aucun code)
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
 Page d'atterrissage app3 /medailles/partage/… : la carte, l'explication, le match,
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
  « 🏅 Triplé consécutif · Natural Hat-trick pour Léa M. en N1D ! #médaillesKPI #kayakpolo » + l'adresse.

## 5. La carte

### 5.1 Contenu

| Zone | Contenu | Remarque |
|---|---|---|
| Haut | **Logo KPI** + « kayak-polo.info » ; bandeau couleur de la famille | Le filigrane « KPI » du blason reste |
| Centre | **Blason grand format** (≈ 360 px sur 1080), **étoiles** au-dessus | Même dessin que partout (§ 7.3 de la spec) |
| Titre | **Nom double** « Triplé consécutif · Natural Hat-trick » (FR) ; nom anglais seul sur une carte EN | Règle d'appellation inchangée |
| Rareté | « ★★★★ · obtenue par 1,5 % des équipes en 2024–2026 » | `stars`, `rate`, `stars_source` du catalogue |
| Porteur | Joueur : prénom, nom (§ 9), n°, équipe ; équipe : nom + **logo du club** ; arbitre : nom | Pas de photo de personne (droit à l'image), pas de photo d'équipe tant que l'étude RGPD de PAGE_TEAM n'a pas tranché |
| Contexte | Match : équipes, **score**, compétition, journée/phase, date, lieu ; pour un but, le moment (« 2ᵉ mi-temps · 03:12 ») | Données publiques de la feuille de match |
| Explication | Une phrase (explication rendue avec les seuils de la saison) | Facultative au format story si trop long |
| Bas | **QR code** (logo KPI au centre, correction H) + adresse courte **lisible sans paramètres** + `#médaillesKPI` | Règle ANA-19/20 : adresse écrite propre, adresse encodée marquée |

### 5.2 Formats

| Format | Taille | Usage |
|---|---|---|
| **Carré** (par défaut) | 1080 × 1080 | Publication Instagram / Facebook, WhatsApp |
| **Story** | 1080 × 1920 | Stories Instagram / Facebook (QR plus grand, zone sûre de 250 px en haut et en bas) |
| **Paysage** | 1200 × 630 | `og:image` de la page d'atterrissage (aperçu Facebook, X, LinkedIn, WhatsApp, Slack) |

Thème clair uniquement (une image partagée ne suit pas le thème de celui qui la regarde). Langue : celle de
l'interface au moment du partage (`/en/…` pour l'anglais).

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

**Recommandation : B.** Une seule source de vérité, l'aperçu des liens fonctionne, le gabarit réutilise la charte et le
QR code des PDF, et l'admin peut produire les visuels de la révélation. Le cache se fait sur la clé + format + langue
+ `computed_at` de la saison (un recalcul invalide naturellement l'image). Protection : limiteur de débit comme
`PublicPdfThrottle`, une image n'est rendue que pour une attribution **publiée sur au moins une surface**, 404 sinon.

## 7. Adresse stable d'une attribution

`kp_match_medal.id` ne convient pas : un recalcul de saison supprime et réécrit les lignes, l'identifiant change et
tous les liens déjà partagés casseraient. Proposition : une **clé naturelle** de l'attribution, stable tant que la
feuille de match ne change pas :

- `{match_id}-{code}-{portée}-{porteur}-{rang}` où *porteur* = côté (A/B) pour une équipe, **identifiant public
  opaque** du joueur ou de l'arbitre (le même que `scorers`, jamais le numéro de licence), et *rang* l'occurrence
  (deux buts en supériorité = deux attributions) ;
- encodée en un **jeton court** (ex. `m/4812-hat_trick_natural-p-7Kx2`), lisible dans les journaux.

Page d'atterrissage app3 : `/medailles/partage/{jeton}` (+ `/en/medals/share/{jeton}`), à valider avec le plan de
redirections. Si l'attribution disparaît (match dévalidé, médaille retirée, seuil changé), la page **ne fait pas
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
| **QR code** de la carte | `mtm_campaign=medailles&mtm_medium=qr&mtm_source=carte&mtm_content={code}&mtm_keyword={app2\|app3}` |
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
| Joueurs mineurs (compétitions jeunes, souvent « Esprit sportif ») | **À décider** (Q2) : carte nominative comme la feuille de match, ou **prénom + initiale** du nom pour les catégories jeunes |
| Qui partage | Toute personne qui voit la médaille (pas de connexion : app2 n'en a pas). L'image ne révèle rien de plus que la page publique |
| Retrait | Une médaille retirée ou un match dévalidé rend la carte indisponible (§ 7) ; une demande d'effacement d'un joueur (anonymisation) doit aussi vider le cache des images (à prévoir dans la procédure RGPD existante) |
| Scripts tiers | Aucun bouton « J'aime » ni SDK Facebook : de simples liens, comme `NewsShare.vue` |

## 10. Surfaces

| Surface | Où | Lot |
|---|---|---|
| **app2** | Feuille de match (bloc Médailles, ligne des arbitres), page équipe (médailles de l'équipe et des joueurs, compteur « ×n » → liste des matchs) | 1 |
| **app3** | Fiche équipe (« Médailles de la saison »), page d'atterrissage, page `/medals` (lien « Partager » sur les médailles à débloquer, pour le compte KPI) | 1 (atterrissage, fiche équipe), 3 (`/medals`) |
| **app3**, onglet Stats | *Médailles des joueurs* dépliée (un clic sur le joueur montre ses médailles nommées, § 13.21) : chaque nom devient partageable | 2 |
| **app4** | Opérations › Médailles : « Kit de révélation » — choisir une journée, obtenir en lot les cartes des médailles les plus rares (carré + story) pour les comptes KPI | 3 |
| Incrustations TV | Hors sujet (la spec les repousse) | — |

## 11. Découpage proposé

| Lot | Contenu | Pourquoi maintenant |
|---|---|---|
| **1 — Carte et partage** | Spec (amendement § 14 de FEATURE_MATCH_MEDALS ou spec dédiée), endpoint de rendu api2 (carré, story, paysage), jeton stable, page d'atterrissage app3 avec `og:*`, fenêtre « Médaille » + partage dans app2 (feuille de match, page équipe) et app3 (fiche équipe), événements et campagne Matomo | Prêt pour la **révélation de la semaine du 15 mars 2027** : les joueurs médaillés de la J1 deviennent les premiers relais |
| **2 — Bilans** | Étiquettes de match, bilan équipe/joueur (points, médailles les plus rares), collection de fin de saison, partage depuis l'onglet Stats | Vague 2 (avril) et fin de saison |
| **3 — Kit de communication** | Rendu par lot dans app4, cartes « à débloquer », tableau de bord Matomo | Vagues du plan de com, arbitres en mai |
| **4 — Podiums** | Cartes « Champion de France », 2ᵉ, 3ᵉ (P7) à partir des classements | Finales de fin de saison ; à confirmer (Q5) |

Pour le lot 1, une estimation grossière : 1 gabarit Twig + 1 endpoint api2, 1 page app3, 1 composant fenêtre par app
(app2, app3), les tests (TDD sur les critères), la doc utilisateur — de l'ordre d'une à deux semaines.

## 12. Ébauche de critères d'acceptation (lot 1, à reprendre dans la spec)

- **SHARE-01** — Étant donné une médaille de joueur publiée sur app2, quand on touche son blason sur la feuille de
  match, alors une fenêtre montre la carte carrée avec le nom double, les étoiles, le joueur, le match et un bouton
  *Partager*.
- **SHARE-02** — Étant donné un navigateur qui accepte le partage de fichiers, quand on choisit *Partager*, alors la
  feuille de partage du système reçoit l'image PNG, un texte et l'adresse de la page d'atterrissage marquée
  `mtm_campaign=medailles&mtm_medium=partage&mtm_source=natif`.
- **SHARE-03** — Étant donné un navigateur sans partage de fichiers, alors *Télécharger l'image* et *Copier le lien*
  sont proposés à la place.
- **SHARE-04** — Le QR code de la carte encode l'adresse de la page d'atterrissage marquée
  `mtm_medium=qr&mtm_source=carte&mtm_content={code}` ; l'adresse écrite sous le QR code n'a aucun paramètre.
- **SHARE-05** — La page d'atterrissage rendue côté serveur porte `og:image` = carte paysage 1200 × 630,
  `og:title` = nom de la médaille et porteur, `twitter:card` = `summary_large_image`.
- **SHARE-06** — Étant donné un recalcul de la saison qui conserve l'attribution, alors l'adresse partagée avant le
  recalcul affiche toujours la même médaille.
- **SHARE-07** — Étant donné une attribution retirée (match dévalidé, médaille retirée ou non publiée), alors
  l'image répond 404 et la page d'atterrissage affiche « Cette médaille n'est plus attribuée » sans erreur.
- **SHARE-08** — Aucune image, adresse ni réponse ne contient de numéro de licence.
- **SHARE-09** — Ouvrir la fenêtre envoie l'événement `Médaille / ouvrir / {code}` ; chaque action de partage envoie
  `Partage / {moyen} / {code}`.

## 13. Questions pour le propriétaire

| # | Question | Proposition par défaut |
|---|---|---|
| Q1 | Rendu de l'image : B (api2 + Gotenberg) ? | **Oui** (§ 6) |
| Q2 | Joueurs mineurs : nom complet comme la feuille de match, ou prénom + initiale dans les catégories jeunes ? | Prénom + initiale pour les compétitions jeunes (liste « Esprit sportif » ou catégorie d'âge) |
| Q3 | Adresse de la page d'atterrissage : `/medailles/partage/{jeton}` (FR) et `/en/medals/share/{jeton}` ? | Oui |
| Q4 | Nom de la campagne Matomo : `medailles` (distincte de `saison2027` / `euro2027`) ? | Oui, permanente comme `qrcode` |
| Q5 | Les podiums de compétition (titres) entrent-ils dans le même dispositif ? | Oui, en lot 4, après les médailles de match |
| Q6 | Logo du club sur la carte d'équipe (si présent dans `img/logo`) ? | Oui ; logo KPI seul sinon |
| Q7 | Format story dès le lot 1, ou carré seul pour commencer ? | Les deux : la story est le format le plus partagé par les joueurs |
| Q8 | Lot 1 visé pour la révélation (semaine du 15 mars 2027) ? | Oui : spec en janvier, livraison préprod fin février |
