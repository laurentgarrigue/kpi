# Retrait de WordPress (préprod et prod)

**Phase** : 6 (fin de vie de WordPress, [SITE_REDIRECTS.md § 6.4](SITE_REDIRECTS.md)) — **Statut** : ✅ Validée
(2026-12-20, Q1 à Q5 tranchées) — **Décision** : le CMS d'app3 remplace WordPress définitivement, sans retour arrière (propriétaire,
2026-12-20). — **Origine** : [DEPLOYMENT_DOWNTIME_STUDY.md § 5](../../developer/archive/infrastructure/DEPLOYMENT_DOWNTIME_STUDY.md)
— **S'appuie sur** : [FEATURE_CMS.md § 5.3 et § 8](FEATURE_CMS.md) (médiathèque, reprise WordPress).

## 1. Objectif

Arrêter WordPress en préprod et en prod sans rien perdre d'utile :

1. verser dans la médiathèque du CMS les **pièces jointes WordPress pas encore reprises** : images non liées aux
   articles repris, documents (pdf, doc, odt, xls…) ;
2. garder valables les **anciennes adresses** de ces fichiers (`/wordpress/wp-content/uploads/…`), liées depuis
   d'autres sites, des courriels ou des documents imprimés ;
3. **archiver** une dernière fois la base et les fichiers de WordPress, hors serveur ;
4. **couper** WordPress : routes, conteneur `dbwp`, montages, sauvegardes ;
5. **nettoyer** le code et la documentation.

Gains attendus : deux conteneurs et une base en moins à maintenir et à sécuriser ; un `sources/.htaccess` qui
n'est plus réécrit par un plugin (fin de `PRESERVE_TRACKED` dans le script de déploiement) ; un conteneur Apache
qui ne sert plus que le legacy.

## 2. État des lieux (prod, 2026-12-20)

| Élément | Valeur |
|---|---|
| Pièces jointes WordPress (`wp_posts`, `post_type = 'attachment'`) | **560** : 185 jpeg, 156 png, 156 pdf, 17 doc, 17 docx, 9 gif, 7 mpeg, 4 ppt/pps, 3 xls, 2 xlsx, 1 pptx, 2 exe, 1 txt |
| Dont rattachées à aucun contenu (`post_parent = 0`) | 61 |
| Déjà dans la médiathèque (`kp_cms_media.legacy_url` renseigné) | **127** (reprise des articles et pages, FEATURE_CMS § 8) |
| Reste à verser | **≈ 430** |
| `wp-content/uploads` sur disque | 526 Mo (vignettes WordPress `-LxH` comprises), 169 pdf pour 156 pièces jointes pdf : quelques documents déposés sans passer par la médiathèque WordPress |
| Préprod | copie de la prod : `/data/wordpress_preprod` (491 Mo), conteneur `kpi_preprod_dbwp` |
| Adresse des fichiers | `https://www.kayak-polo.info/wordpress/wp-content/uploads/{année}/{mois}/{fichier}` (`siteurl` = `…/wordpress`) |
| Redirections déjà en base (`kp_cms_redirect`) | 352 (permaliens d'articles et de pages) |

## 3. Glossaire

- **Pièce jointe** : un fichier de la médiathèque WordPress (`wp_posts` de type `attachment`, chemin dans la
  méta `_wp_attached_file`).
- **Vignette** : copie réduite générée par WordPress (`photo-300x200.jpg` pour `photo.jpg`). Jamais reprise :
  l'original suffit, la médiathèque génère ses propres variantes.
- **Document orphelin** : document présent dans `wp-content/uploads` sans pièce jointe correspondante.
- **Album d'archives** : album « Archives WordPress » de la médiathèque, qui reçoit tout ce que ce lot verse.

## 4. Lot W1 — Verser les médias restants

### 4.1 Commande

Nouvelle option de la commande existante (mêmes accès à la base WordPress et au dossier `uploads`, FEATURE_CMS § 8) :

```
bin/console app:import-wordpress --remaining-media [--dry-run] [--report=var/import-wordpress-media.txt]
```

`--remaining-media` ne reprend **que** les médias : ni article, ni page, ni formulaire. Elle traite :

1. **chaque pièce jointe** WordPress, originale (pas les vignettes) ;
2. **chaque document orphelin** du dossier `uploads` (extensions documents du § 4.2), hors vignettes et hors
   dossiers de plugins (`uploads/{plugin}/…` : seuls les dossiers `{année}/{mois}/` sont parcourus).

### 4.2 Ce qui est versé, ce qui ne l'est pas

| Fichier | Traitement |
|---|---|
| jpg, jpeg, png, webp | Versé (réduit à 2560 px et sans EXIF par la médiathèque, comme tout envoi) |
| pdf, doc, docx, odt, xls, xlsx, ods, csv, ppt, pptx, odp | Versé tel quel |
| gif (9) | **Non versé** : la médiathèque refuse le GIF. Listé dans le rapport, gardé dans l'archive (Q1) |
| pps (diaporama PowerPoint) | Versé en `ppt` si le contenu est un fichier PowerPoint (même format) ; sinon listé |
| mpeg (7), exe (2), txt (1), tout autre type | Non versé, listé dans le rapport ; reste dans l'archive (§ 6) |
| Plus de 20 Mo | Non versé, listé avec sa taille |
| Fichier vide, ou contenu qui ne correspond pas à l'extension (contrôle de la médiathèque) | Non versé, listé ; la simulation fait le même contrôle |
| Déjà présent (même `legacy_url`) | Rien de nouveau : le média existant est gardé tel quel (album, textes) ; seule la redirection est créée |

### 4.3 Rangement et métadonnées

- Album **« Archives WordPress »** (slug `archives-wordpress`), créé au premier besoin ; un média déjà rangé
  dans un autre album n'est pas déplacé.
- Textes repris de WordPress : titre de la pièce jointe → texte alternatif FR (`_wp_attachment_image_alt` en
  priorité pour une image) ; légende (`post_excerpt`) → crédit si elle commence par « © » ou « Crédit », sinon
  ignorée.
- Mots clés : `wordpress` et l'année du dossier (`2019`), pour retrouver un fichier dans la médiathèque d'app4.
- Date : la médiathèque date le média du jour de l'import ; la date WordPress reste lisible dans l'adresse
  d'origine (`legacy_url`).

### 4.4 Redirections des anciennes adresses

Pour **chaque** média qui a une `legacy_url` (les ≈ 430 versés **et** les 127 déjà repris), une ligne de
`kp_cms_redirect` : chemin d'origine → adresse dans la médiathèque, code 301.

```
/wordpress/wp-content/uploads/2019/05/Reglement-2019.pdf  →  /media/content/2026/12/reglement-2019.pdf
```

- Le chemin enregistré est celui de l'**original** ; une vignette est ramenée à son original au moment de la
  recherche (§ 5.2), sans ligne à elle.
- Les lignes sont visibles et modifiables dans app4 (Admin › Éditorial › Redirections), avec leur nombre d'accès.
- Une adresse plus longue que 255 caractères n'est pas redirigée ; elle est listée dans le rapport.

### 4.5 Rapport et idempotence

- Rapport (sortie et `--report`) : nombre versés par type, déjà présents, redirections créées, et la **liste
  nominative** de ce qui n'est pas versé (type, taille, fichier introuvable), avec la taille totale versée.
- `--dry-run` : mêmes comptes et même liste, rien n'est écrit (ni fichier, ni base).
- Relancée, la commande ne crée ni doublon de média (`legacy_url`), ni doublon de redirection (`from_path`
  unique) : elle complète ce qui manque.

## 5. Lot W2 — Couper WordPress

### 5.1 Routes

Retirer de la règle Traefik du legacy (`traefik.http.routers.kpi.rule`, compose préprod et prod, et la liste
de [SITE_REDIRECTS.md § 3](SITE_REDIRECTS.md)) : `/wordpress/`, `/wp-login.php`, `/wp-admin`, `/wp-json`,
`/xmlrpc.php`, `/wp-cron.php`. Ces chemins arrivent alors à app3 (routeur par défaut de `www` et du domaine nu).

### 5.2 Réponses d'app3 aux anciens chemins WordPress

Dans le middleware `legacy-paths` d'app3 :

| Chemin | Réponse |
|---|---|
| `/wordpress/wp-content/uploads/…` | Recherche dans `kp_cms_redirect` (`GET /api2/redirect?path=`), d'abord le chemin exact, puis l'original si c'est une vignette (`-LxH` retiré) : **301** vers le média. Rien trouvé : **410** |
| `/wp-login.php`, `/wp-admin…`, `/wp-json…`, `/xmlrpc.php`, `/wp-cron.php` | **410** (SITE_REDIRECTS § 6.4) |
| Tout autre `/wordpress/…` | **410** |

Le middleware peut être livré **avant** la coupure (§ 8) : tant que Traefik envoie ces chemins à Apache, il ne
les voit pas.

### 5.3 Conteneurs, montages, variables

Dans `docker/compose.preprod.yaml` et `docker/compose.prod.yaml` :

- service `dbwp` retiré ;
- montage `${HOST_WORDPRESS_PATH}:/var/www/html/wordpress` retiré du service `kpi` ;
- api2 : variables `WORDPRESS_DATABASE_URL`, `WORDPRESS_UPLOADS_DIR` et montage
  `${HOST_WORDPRESS_PATH}/wp-content/uploads:/var/wordpress-uploads:ro` retirés ;
- `docker/.env.dist` : variables `HOST_WORDPRESS_PATH`, `DBWP_*`, `HOST_DBWP_PATH` retirées. Sur chaque VPS,
  les lignes de `docker/.env` sont retirées **après** le déploiement (étape guidée de la checklist).

Le conteneur `dbwp` est arrêté par `docker compose up -d --remove-orphans`, déjà joué par le déploiement
(DEPLOYMENT_ZERO_DOWNTIME § 4.3).

### 5.4 Serveur (dépôt `vps-manager`)

- `offsite-backup.sh` et `.env.dist` : retirer `/data/wordpress` et les bases `wordpress*` des sauvegardes
  quotidiennes (l'archive finale du § 6 les remplace).
- `deploy-wrapper.sh` : retirer `PRESERVE_TRACKED` (préservation de `sources/.htaccess`) **après** le lot W3,
  quand plus aucun plugin n'écrit ce fichier.
- Les dossiers `/data/wordpress`, `/data/wordpress_preprod` et les données de `dbwp` sont supprimés **30 jours**
  après la coupure en prod (Q4, délai levé le 01/01/2027), une fois l'archive vérifiée (§ 6).

## 6. Archive finale

Avant la coupure en prod, une seule fois :

1. dump SQL de la base WordPress de prod (`mariadb-dump`, sans `--routines` : WordPress n'en a pas, et la table
   `mysql.proc` de `kpi_dbwp` est endommagée) dans `/data/backups/wordpress-final/` ;
2. archive `tar.gz` de `/data/wordpress` (code, thèmes, plugins, `uploads`) au même endroit, avec les empreintes
   SHA-256 des deux fichiers ;
3. copie sur le poste du propriétaire, plus une seconde copie hors de ce poste (décision du 20/12/2026 : la
   sauvegarde externe S3 de vps-manager n'existe pas encore ; l'archive y sera versée quand elle existera, à
   l'étiquette `wordpress-final` que la rétention ne purge pas, vps-manager #5) ;
4. vérification sur le poste : empreintes, dump rechargé dans une base jetable et comptage des pièces jointes
   (553 le 20/12/2026 : les 560 de l'état des lieux moins 7 vidéos mpeg retirées depuis), un fichier extrait.

La préprod n'est pas archivée : c'est une copie de la prod.

But de l'archive : retrouver un fichier ou un texte. Elle ne sert pas à rouvrir le site.

## 7. Lot W3 — Nettoyer

- api2 : commande `app:import-wordpress`, `src/Cms/Import/`, connexion à la base WordPress, tests associés :
  supprimés, après un tag git `archive/wordpress-import` (le code reste consultable). Les colonnes
  `legacy_wp_id`, `legacy_url`, `legacy_nf_id` restent (elles disent d'où vient un contenu).
- `sources/.htaccess` : règles du plugin de sécurité WordPress retirées ; puis `PRESERVE_TRACKED` du script
  (§ 5.4).
- Makefile : `wordpress_backup`, `wordpress_restore` et la section WORDPRESS retirés.
- Documentation : sections WordPress de `CLAUDE.md`, du runbook, de `TARGET_ARCHITECTURE.md` (et republication
  de sa vue), de `MEDIA_STORAGE.md`, de `docs/SERVER.md` (vps-manager) ; `FEATURE_CMS.md § 8` marqué
  « historique ».
- `docker/config/000-default.conf` et `auto-prepend-cors.php` : règles propres à WordPress retirées.

## 8. Ordre de mise en œuvre

| # | Étape | Où | Réversible |
|---|---|---|---|
| 1 | PR W1 : option `--remaining-media`, redirections, middleware d'app3 (§ 5.2, inactif tant que Traefik envoie `/wordpress/` à Apache) | Dépôt KPI | Oui |
| 2 | Préprod : `--dry-run`, lecture du rapport, puis import réel ; contrôle dans app4 et sur quelques adresses | Préprod | Oui (supprimer l'album) |
| 3 | Prod : même chose (Q3 : liste des non-versés relue par le propriétaire) | Prod | Oui |
| 4 | Archive finale (§ 6) et vérification | Prod, restic | — |
| 5 | PR W2 : routes, `dbwp`, montages, variables ; vps-manager : sauvegardes | Dépôts KPI et vps-manager | Oui jusqu'à l'étape 7 (revert de la PR, données encore sur le disque) |
| 6 | Contrôle 30 jours : accès aux redirections (app4), 410 dans les journaux d'app3 | Prod | — |
| 7 | Suppression des dossiers et données WordPress | VPS | **Non** (archive seule) |
| 8 | PR W3 : nettoyage | Dépôts KPI et vps-manager | Oui |

Checklist détaillée (commande, lieu, résultat attendu, ☐) :
[WORDPRESS_RETIREMENT_ROLLOUT_CHECKLIST.md](../../developer/archive/infrastructure/WORDPRESS_RETIREMENT_ROLLOUT_CHECKLIST.md).
Le middleware d'app3 (WPR-11 à WPR-13) est livré avec W1 et n'agit qu'à partir de W2.

## 9. Critères d'acceptation

### Lot W1

- **WPR-01** — `--remaining-media` verse chaque pièce jointe originale d'un type accepté (§ 4.2) absente de la
  médiathèque, dans l'album « Archives WordPress », avec `legacy_url` = son adresse WordPress.
- **WPR-02** — Une vignette (`-300x200`) n'est jamais versée ; son original l'est.
- **WPR-03** — Un document orphelin d'un dossier `{année}/{mois}/` est versé ; un fichier hors de ces dossiers
  (dossier de plugin) ne l'est pas.
- **WPR-04** — Un gif, un mpeg, un exe, un fichier de plus de 20 Mo ne sont pas versés et figurent
  nominativement dans le rapport avec la raison.
- **WPR-05** — Un média déjà repris (même `legacy_url`) n'est ni dupliqué, ni déplacé d'album, ni modifié.
- **WPR-06** — Chaque média qui a une `legacy_url` sous `/wp-content/uploads/` a une ligne `kp_cms_redirect`
  (chemin d'origine → `/media/content/…`, 301), y compris ceux repris avant ce lot.
- **WPR-07** — Texte alternatif, crédit et mots clés (`wordpress`, année) sont remplis selon le § 4.3.
- **WPR-08** — `--dry-run` produit les mêmes comptes et la même liste que l'import réel, sans aucune écriture
  (base et disque).
- **WPR-09** — Relancée après un import complet, la commande ne crée rien et le rapport l'indique.
- **WPR-10** — `--remaining-media` ne crée, ne modifie ni ne supprime aucun article, page, formulaire ou
  redirection de permalien.

### Lot W2

- **WPR-11** — `GET /wordpress/wp-content/uploads/2019/05/fichier.pdf` d'un fichier versé → 301 vers son adresse
  `/media/content/…`, qui répond 200.
- **WPR-12** — La même adresse en vignette (`photo-300x200.jpg`) → 301 vers l'original versé.
- **WPR-13** — Un fichier d'`uploads` non versé → 410 ; `/wp-login.php`, `/wp-admin/`, `/wp-json/`,
  `/xmlrpc.php`, `/wp-cron.php`, `/wordpress/` → 410.
- **WPR-14** — Après le déploiement de W2, `docker ps` ne montre plus `dbwp` ; `kpi` et api2 n'ont plus de montage
  WordPress (`docker inspect`) ; le site, admin2 et l'admin legacy répondent normalement (smoke tests verts).
- **WPR-15** — Le déploiement qui coupe WordPress ne provoque aucune coupure du site public, d'admin2, d'app2 ni
  du legacy (sonde, DEPLOYMENT_ZERO_DOWNTIME § 4.8).
- **WPR-16** — L'archive `wordpress-final` (dump + fichiers) est sur le poste du propriétaire et sur une seconde
  copie, ses empreintes concordent et elle se relit (autant de pièces jointes que la base au moment du dump :
  553, un fichier extrait).

### Lot W3

- **WPR-17** — `grep -rni wordpress` sur `docker/`, `Makefile`, `sources/api2/src`, `sources/.htaccess` et le
  script de déploiement ne trouve plus que des commentaires historiques ; la CI est verte.

## 10. Tests

- api2 (PHPUnit, intégration sur la base de test) : WPR-01 à WPR-10 avec des tables WordPress de test
  (`--same-database`, comme les tests existants de la reprise) et un dossier `uploads` temporaire contenant une
  image, sa vignette, un pdf, un document orphelin, un gif, un fichier de plugin.
- app3 (Vitest, `unit`) : WPR-11 à WPR-13 sur le middleware, api2 simulé (redirection trouvée, vignette ramenée à
  l'original, rien trouvé, chemins WordPress fixes).
- WPR-14 à WPR-16 : checklist de mise en service (préprod puis prod).

## 11. Décisions (2026-12-20)

| # | Question | Décision |
|---|---|---|
| Q1 | Les 9 GIF : convertis en PNG ou laissés dans l'archive ? | Laissés dans l'archive, listés dans le rapport |
| Q2 | Un seul album « Archives WordPress », ou un album par année ? | Un seul album ; les mots clés d'année servent de filtre |
| Q3 | Qui relit la liste des fichiers non versés avant l'import en prod ? | Le propriétaire, sur le rapport du `--dry-run` de prod |
| Q4 | Délai avant suppression des données WordPress sur le serveur | 30 jours après la coupure en prod ; **délai levé le 01/01/2027** (propriétaire), après contrôle (checklist § 7.1) |
| Q5 | Statistiques d'accès aux anciennes adresses au-delà du compteur des redirections ? | Non : le compteur `hits` de `kp_cms_redirect` suffit |

## 12. Risques et parades

| Risque | Parade |
|---|---|
| Un fichier utile n'est pas versé (type refusé, introuvable) | Rapport nominatif relu avant la prod (Q3) ; l'archive le garde ; ajout possible à la main dans app4 |
| Un lien externe vers un fichier non versé casse | 410 explicite ; l'adresse est visible dans les journaux d'app3 ; le fichier peut être versé plus tard depuis l'archive et une redirection ajoutée dans app4 |
| Coupure de WordPress trop tôt | La coupure (W2) n'arrive qu'après l'import en prod et l'archive vérifiée ; revert de la PR possible tant que les données sont sur le disque (30 jours) |
| Archive perdue avec le poste | Seconde copie hors du poste (WPR-16) ; versée dans le S3 quand il existera |
| Place disque : ≈ 430 fichiers en plus, avec variantes WebP | Ordre de grandeur : moins que les 526 Mo d'`uploads`, libérés à l'étape 7 |
