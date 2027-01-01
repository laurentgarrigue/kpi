# Étude — Déploiements sans interruption de service (préprod et prod)

> **Statut** : étude close pour les pistes 1 et 2 (2026-12-20) : retenues, piste 2 avec l'option B, et
> spécifiées dans [DEPLOYMENT_ZERO_DOWNTIME.md](../../../specs/DEPLOYMENT_ZERO_DOWNTIME.md) ; piste 1 (lot L1) en prod depuis le
> 2026-12-20, plus de coupure hors api2 et app3 (quelques secondes). Pistes 3 et 4 : plus tard.
> **Périmètre** : le déploiement automatisé préprod/prod décrit dans
> [DEPLOYMENT_RUNBOOK.md](../../infrastructure/DEPLOYMENT_RUNBOOK.md), piloté par
> `deploy-preprod.yml` / `deploy-prod.yml` et exécuté par `deploy-wrapper.sh` (dépôt
> privé `vps-manager`).

## 0. Résumé

Un déploiement dure jusqu'à environ 7 minutes, et le site est coupé pendant une partie
de ce temps. **La coupure ne vient pas surtout de la durée des builds.** Elle vient de
trois manières de faire du script de déploiement :

1. toute la pile Docker redémarre à chaque déploiement ;
2. quand `docker/` change, tout est arrêté **avant** de reconstruire les images ;
3. les sites Nuxt sont construits **dans le dossier même où on les sert**.

On peut supprimer l'essentiel de la coupure en corrigeant l'ordre des opérations
(piste 1), sans toucher à l'architecture. Construire sur GitHub (pistes 2 et 3) répond
ensuite à la lenteur et apporte la garantie « ce qui est déployé est ce qui a été
testé ». L'arrêt de WordPress (§ 5) supprime les principaux obstacles de la piste 3.

Ordre recommandé : **piste 1 → retrait de WordPress → piste 2 → piste 3**. La piste 4
(blue/green) n'est pas justifiée aujourd'hui.

## 1. Constat : d'où vient la coupure

Lecture de `deploy-wrapper.sh` et des cibles `make` qu'il appelle, au 2026-12-20.

| # | Étape du script | Ce qui se passe | Effet sur le service |
|---|---|---|---|
| C1 | Fin de déploiement, si `docker/` n'a pas changé : `make docker_<env>_restart` | `docker compose restart` relance **tous** les conteneurs : `db`, `dbwp`, `kpi` (Apache), `api2`, `app3`, `nginx_static`, `gotenberg`, worker | Traefik retire les routes des conteneurs arrêtés → erreurs 404/502 sur tout le site. Le smoke test prévoit jusqu'à 60 s de retry, et ~25 s ont été mesurées au 1er déploiement. **Coupure à chaque déploiement, même pour une ligne de PHP.** |
| C2 | Si `docker/` a changé : `make docker_<env>_rebuild` | `down` → `build --no-cache` → `up -d` | Le site, base comprise, est **arrêté pendant toute la reconstruction des images** (plusieurs minutes, sans cache). |
| C3 | Apps statiques : `make app2_generate_<env>`, `make app4_generate_prod` | `npm ci` puis `nuxt generate` **dans** `sources/app{2,4}/.output`, monté tel quel dans `nginx_static` | Pendant `nuxt generate`, `.output/` est vidé puis rempli : le bord de terrain (app2) et l'admin2 (app4) sont vides ou incomplets. |
| C4 | Site public : `make app3_generate_<env>` | `nuxt build` dans `sources/app3/.output` (monté en lecture seule dans le conteneur `app3` qui tourne), puis redémarrage d'`app3` | Les fichiers sont remplacés sous un serveur Node en marche (chunks incohérents possibles), puis quelques secondes de coupure au redémarrage. |
| C5 | Tous les builds tournent sur le VPS | Compilation Nuxt (~7 min au total, sans cache npm) sur la machine qui sert les visiteurs | Ralentissement pendant le déploiement, et déploiement long. |

Ce qui ne pose **pas** de problème aujourd'hui :

- **api2** : `api2_restart` recycle le worker FrankenPHP à chaud par l'API admin de Caddy,
  sans coupure. Le repli `docker restart` (~25 s) ne sert que si l'API admin est injoignable.
- **PHP legacy** : opcache garde son réglage par défaut dans `kpi` (`validate_timestamps`
  actif). Apache relit donc le code modifié sans redémarrer, et C1 n'est pas nécessaire
  pour lui.

Deux défauts annexes relevés au passage :

- Le script traite encore app3 comme un « beta non bloquant » : un échec de son build ne
  déclenche pas de rollback, et `www` n'est pas dans la logique bloquante. Or app3 sert
  `www` depuis le 2026-12-07.
- Entre `git reset --hard` et `composer install` / migrations, du code neuf tourne avec
  les anciennes dépendances et l'ancien schéma. C'est une fenêtre d'erreurs possibles,
  courte mais réelle.

## 2. « Une seule archive pour préprod et prod » : comment, si la config diffère ?

Il faut distinguer deux types d'applications. La réponse n'est pas la même.

### 2.1 Config lue au démarrage : app3, api2, PHP legacy

- **app3 (Nuxt SSR)** le fait **déjà**. `nuxt.config.ts` déclare un `runtimeConfig`
  dont toutes les valeurs sont surchargées au démarrage du serveur par des variables
  `NUXT_*`. Celles-ci sont posées dans `docker/compose.<env>.yaml` à partir de
  `docker/.env` (`NUXT_PUBLIC_API2_BASE_URL`, `NUXT_PUBLIC_MATOMO_SITE_ID`…). Le
  commentaire du fichier le dit : *« one build serves preprod and production »*.
- **api2 (Symfony)** et le **PHP legacy** lisent leur configuration à l'exécution
  (`.env`, variables d'environnement, fichiers montés). Le même code, ou la même image,
  convient à tous les environnements.

Pour ces briques, un seul artefact suffit déjà.

### 2.2 Config figée au build : app2 et app4

app2 et app4 sont des **SPA statiques** (`ssr: false`, `nuxt generate`). Il n'y a pas
de serveur au démarrage pour injecter une config. `nuxt.config.ts` lit `process.env`
**au moment du build**, et les valeurs sont écrites en dur dans le JavaScript généré :

| Valeur | app2 | app4 | Diffère entre préprod et prod |
|---|---|---|---|
| URL d'api2 | `API_BASE_URL` | `API2_BASE_URL` | oui (domaine) |
| URL du legacy | `BACKEND_BASE_URL` | `LEGACY_BASE_URL` | oui |
| URL d'app2 / du site public | `PUBLIC_SITE_URL` | `APP2_BASE_URL`, `PUBLIC_SITE_URL` | oui |
| Matomo | `MATOMO_URL`, `MATOMO_SITE_ID` | idem | oui (site ID) |
| Environnement | `APP_ENV` | `APP_ENV` | oui (le bandeau « préprod expérimentale » est coupé en prod) |
| Base path | `BASE_URL` (vide) | `BASE_URL` (`/admin2`) | non |

Une seule archive est donc **impossible en l'état** pour ces deux apps. Ma phrase de
l'échange précédent était fausse sans cette précision. Trois façons d'en sortir :

**Option A — Deux archives par version (une par environnement).** La CI construit le
même commit deux fois, en parallèle, une fois avec la config préprod et une fois avec
la config prod.

- **Avantage** : aucun changement dans le code des apps.
- **Limite** : l'archive prod n'est pas *octet pour octet* celle testée en préprod. On
  garantit « même code », pas « même artefact ». C'est le cas aujourd'hui aussi.
- **Exigence** : les valeurs prod doivent vivre côté GitHub (variables d'environnement
  GitHub `preprod` / `production`). Ce ne sont pas des secrets, mais elles quittent le VPS.

**Option B — Config lue au démarrage (recommandée).** On retire ces valeurs du build.
Au lancement, l'app charge un petit fichier `runtime-config.json` (ou `env.js`) servi
par `nginx_static`. Ce fichier est propre à chaque environnement et **écrit au
déploiement** sur le VPS, à partir de `docker/.env`. Il ne vient pas du dépôt.

- **Avantages** :
  - une seule archive, promue telle quelle de la préprod à la prod ;
  - les valeurs restent sur le serveur, comme pour app3 ;
  - changer une valeur (Matomo par exemple) ne demande plus de rebuild.
- **Points d'attention** :
  - app2 est une **PWA** : le service worker ne doit pas mettre ce fichier en cache
    (le servir en `no-cache` et l'exclure du precache), sinon un téléphone garde une
    vieille config ;
  - l'app doit attendre ce fichier avant ses premiers appels à l'API (plugin Nuxt
    bloquant, quelques millisecondes) ;
  - les tests unitaires qui lisent aujourd'hui `useRuntimeConfig()` doivent fournir la
    config autrement.
- **Coût** : un plugin dans chaque app, avec ses tests, un modèle de fichier, une étape
  du script de déploiement et une règle nginx.

**Option C — URLs relatives quand c'est possible.** L'admin2 est servie sous
`/admin2` sur le même domaine qu'`/api2` et le legacy. Elle pourrait appeler
`/api2` et `/` sans domaine, ce qui enlève une partie des différences. C'est
insuffisant seul : app2 est sur un autre sous-domaine (`app.`), et le site ID Matomo
et `APP_ENV` diffèrent quand même. **C'est un complément utile de B**, pas une
alternative.

> **Conclusion** : « une même archive pour préprod et prod » est vrai **dès
> aujourd'hui** pour app3, api2 et le legacy. Pour app2 et app4, c'est vrai
> **après l'option B**. Sinon, on fait deux archives par version (option A).

## 3. Les pistes

### Piste 1 — Corriger l'ordre des opérations du script (sans GitHub)

**Quoi** (dans `deploy-wrapper.sh` et quelques cibles du Makefile) :

1. **Supprimer le `docker compose restart` global (C1).** Ne redémarrer que ce qui en a
   besoin :
   - le legacy n'en a pas besoin (voir § 1) ;
   - api2 est déjà recyclé à chaud ;
   - `event-cache-worker` (démon CLI qui garde le code en mémoire) doit être redémarré
     si son code change, mais il ne sert pas de trafic HTTP ;
   - **la base de données ne doit jamais être redémarrée par un déploiement.**
2. **Construire avant d'arrêter (C2)** : `docker compose build` pendant que l'ancienne
   pile tourne, puis `docker compose up -d`, qui ne recrée que les conteneurs dont
   l'image ou la config a changé. Plus de `down`. Garder `--no-cache` pour un rebuild
   manuel exceptionnel.
3. **Construire à côté, basculer d'un coup (C3, C4)** : générer dans
   `.output-<sha>/`, puis faire pointer un lien symbolique `current` (ou faire un
   renommage atomique) vers le nouveau dossier. Ensuite :
   - pour app2 et app4, nginx sert immédiatement la nouvelle version ;
   - pour app3, on redémarre le conteneur : ~2 s, voire 0 avec la piste 4.
   - Garder les 2 ou 3 derniers dossiers : le rollback devient une simple re-bascule du
     lien.
4. **Rendre app3 bloquant** : son build en échec déclenche le rollback, et `www` entre
   dans les smoke tests bloquants.

| | |
|---|---|
| **Gain** | Coupure : de plusieurs minutes à quelques secondes (app3, recréation d'un conteneur dont l'image a changé), et **zéro** pour app2 / admin2 / legacy / api2. Rollback plus rapide. |
| **Risques** | Faibles. Il faut repenser le rollback (re-bascule du lien au lieu d'un rebuild) et le tester en préprod. Il faut aussi vérifier que les montages nginx / app3 suivent un lien symbolique : monter le dossier parent et pointer sur `current`. |
| **Impacts** | `deploy-wrapper.sh` (vps-manager), cibles `*_generate_*` et `docker_*_rebuild` du Makefile, montages de `nginx_static` et `app3` dans `compose.{preprod,prod}.yaml`. Rien ne change pour le dev. |
| **Ne règle pas** | La durée (~7 min) ni la charge CPU du VPS pendant le build. |
| **Effort** | Petit (1 à 2 jours avec les essais en préprod). |

### Piste 2 — Construire les apps Nuxt sur GitHub (artefacts, pas d'images)

**Quoi** :

1. Un job de la CI (après les tests, sur `main`) construit app2, app4 et app3 et publie
   une archive par app, nommée par SHA, comme *artifact* GitHub ou *release asset*.
2. Le script de déploiement télécharge les archives du SHA demandé, les décompresse
   dans `.output-<sha>/` et bascule (mécanique de la piste 1).
3. `composer install` reste sur le VPS dans un premier temps : c'est rapide et peu
   risqué.

| | |
|---|---|
| **Gain** | Déploiement de ~7 min à moins d'une minute. Le VPS ne compile plus. **Déployé = testé** : l'archive est produite par la CI verte, et non recompilée sur le serveur. |
| **Risques** | Le VPS doit télécharger depuis GitHub : jeton en lecture seule à stocker sur le serveur. Les artifacts GitHub expirent (90 jours max) : pour un rollback ancien, il faut reconstruire ou préférer les *release assets*. Il faut une garde stricte « l'archive correspond bien au SHA demandé ». |
| **Dépend de** | § 2 : l'option A (deux archives app2/app4 par version, valeurs dans les variables d'environnement GitHub) ou l'option B (une archive, config au démarrage). |
| **Impacts** | `ci.yml` (job de build et d'upload), `deploy-*.yml` (passer l'identifiant de l'archive), `deploy-wrapper.sh` (télécharger au lieu de compiler). Les cibles `make app*_generate_*` restent pour le dev et le dépannage. |
| **Effort** | Moyen (2 à 4 jours, plus l'option B si on la choisit). |

### Piste 3 — Images Docker construites sur GitHub (GHCR)

**Quoi** : chaque brique devient une image versionnée qui **contient** son code et ses
dépendances, publiée sur GitHub Container Registry :

- `kpi-web` (Apache + legacy) ;
- `kpi-api2` (FrankenPHP + api2) ;
- `kpi-app3` (Node + build SSR) ;
- éventuellement `kpi-static` (nginx + app2/app4).

Un déploiement devient : `docker compose pull`, migrations, `docker compose up -d`.

| | |
|---|---|
| **Gain** | Déploiement rapide et reproductible. Rollback quasi instantané (relancer l'image précédente). La même image passe de préprod en prod. Fin des dérives du serveur (`vendor/` figé, fichiers régénérés, `git reset --hard` sur un dépôt vivant). |
| **Risques** | Élevés **tant que WordPress est là**, modérés ensuite (§ 5). Le code est aujourd'hui **monté depuis le disque** partout (`../sources:/var/www/html` dans `kpi`, `api2`, `event-cache-worker`). Points à traiter un par un : médias (`HOST_MEDIA_PATH`, déjà hors dépôt, restent des montages) ; cache live partagé `sources/live/cache/` entre api2 et le worker (devient un volume nommé) ; anciens builds `app/`, `app_live/`, `app_wsm/` non versionnés et présents seulement sur les serveurs ; `sources/.htaccess` réécrit à chaud par un plugin WordPress ; ressources générées au runtime. Images privées : authentification du VPS sur GHCR. |
| **Impacts** | Nouveaux Dockerfiles « prod » (le code est copié, plus monté), `compose.{preprod,prod}.yaml`, CI (build et push), script de déploiement réécrit pour l'essentiel. Le dev garde les montages (compose dev inchangé). Documentation : runbook, `TARGET_ARCHITECTURE.md`. |
| **Effort** | Gros : un chantier à part entière avec spec, essai complet en préprod et prod pilote. |

### Piste 4 — Zéro coupure garanti (blue/green ou rolling)

**Quoi** : démarrer la nouvelle version **à côté** de l'ancienne. Traefik n'envoie le
trafic au nouveau conteneur qu'une fois son healthcheck vert, puis l'ancien est arrêté.

| | |
|---|---|
| **Gain** | Plus aucune coupure, même pour app3 et une image api2 changée. |
| **Risques** | Discipline sur la base : pendant la bascule, **l'ancien code tourne sur le nouveau schéma**. Toute migration doit être rétrocompatible (ajouter d'abord, supprimer dans une version suivante, *expand/contract*). La RAM est doublée pendant la bascule. |
| **Dépend de** | Piste 3 (des images versionnées). |
| **Verdict** | Pas justifié pour la charge actuelle. À reconsidérer si les quelques secondes restantes après la piste 1 gênent pendant une compétition en direct. |

### Complément — Page de maintenance

Traefik sert une page « mise à jour en cours, réessayez dans un instant » (middleware
`errors`) quand un service ne répond pas, au lieu d'un 502/404 brut. Elle ne réduit pas
la coupure, mais elle évite l'impression de panne. Effort : faible. Utile quelle que
soit la piste retenue.

## 4. Comparatif

| | Coupure | Durée du déploiement | Déployé = testé | Rollback | Effort | Risque |
|---|---|---|---|---|---|---|
| Aujourd'hui | minutes | ~1 à 7 min | non (recompilé sur le VPS) | rebuild (minutes) | — | — |
| Piste 1 | secondes, souvent 0 | inchangée | non | re-bascule (secondes) | petit | faible |
| Pistes 1 + 2 | secondes, souvent 0 | < 1 min | oui pour les apps Nuxt | re-bascule | moyen | faible à moyen |
| Pistes 1 + 2 + 3 | secondes | < 1 min | oui, toutes briques | image précédente | gros | moyen (faible sans WordPress) |
| + piste 4 | 0 | < 1 min | oui | instantané | gros | moyen (discipline des migrations) |

## 5. Retrait de WordPress : un prérequis qui simplifie tout

**Décision du propriétaire (2026-12-20)** : la bascule vers le CMS d'app3 est faite et
définitive. WordPress n'a plus besoin de tourner, ni en préprod ni en prod, une fois
quelques médias récupérés. Cette décision est cohérente avec la phase 6 de
[PUBLIC_SITE_REDESIGN_STRATEGY.md](../../in-progress/PUBLIC_SITE_REDESIGN_STRATEGY.md) (« WordPress
jusqu'à la phase 6 ») et l'avance.

Ce que le retrait supprime pour le déploiement :

- **`sources/.htaccess` réécrit à chaud** par le plugin de sécurité WordPress. C'est la
  seule raison du mécanisme `PRESERVE_TRACKED` du script, et un obstacle à des images
  immuables (piste 3).
- **Le conteneur `dbwp`**, redémarré pour rien à chaque déploiement (C1), et sa
  sauvegarde.
- **Le montage `HOST_WORDPRESS_PATH`** dans `kpi`, et les routes `/wordpress/`,
  `/wp-login.php`, `/wp-admin`, `/wp-json`, `/xmlrpc.php`, `/wp-cron.php` de la règle
  Traefik du legacy (moins de surface d'attaque).
- Après le retrait, le conteneur Apache `kpi` ne sert plus que le legacy (admin,
  PDF, `frame_*.php`, `/api`, `/img`). Il devient plus simple à mettre en image.

Ordre proposé (à détailler en checklist au moment de le faire) :

1. **Récupérer les médias encore utiles.** C'est la **dernière** chose qui dépend de WordPress.
   Le besoin (précisé le 2026-12-20) : des **images non liées** aux articles repris, et
   des **documents** (xls, odt, pdf…).
   - `app:import-wordpress` ne suffit pas : il ne rapatrie que les médias **des contenus
     repris** ([FEATURE_CMS.md § 8](../../../specs/public/FEATURE_CMS.md), point 2).
   - La médiathèque du CMS accepte déjà ces formats (`MediaLibrary::EXTENSION_TYPES` :
     pdf, doc(x), odt, xls(x), ods… ; 20 Mo max).
   - Piste : une option de la commande (par exemple `--remaining-media`) qui verse **toutes**
     les pièces jointes WordPress pas encore reprises dans un album « Archives WordPress ».
     Elle doit être idempotente (`legacy_wp_id`) et lister dans le rapport les fichiers
     refusés (format, taille).
   - Elle doit aussi créer des **redirections 301** des anciennes adresses
     `/wordpress/wp-content/uploads/…` vers les nouvelles, car des documents (règlements,
     formulaires) sont sans doute liés depuis d'autres sites.
   - Spec dédiée : [WORDPRESS_RETIREMENT.md](../../../specs/public/WORDPRESS_RETIREMENT.md) (2026-12-20).
2. **Archiver** une dernière fois la base `dbwp` et `wp-content/uploads` (restic, hors
   serveur). On garde la possibilité de retrouver un contenu, pas de rouvrir le site.
3. **Couper** : retirer les routes WordPress de Traefik (elles répondent alors par la
   règle d'app3, ou 410), arrêter `dbwp` et retirer le montage.
4. **Nettoyer le code** : `PRESERVE_TRACKED` dans le script, variables
   `WORDPRESS_*`, cible `make wordpress_backup`, commande `app:import-wordpress`
   (archivée si elle n'a plus d'usage), sections WordPress de `CLAUDE.md`, du runbook et
   de `TARGET_ARCHITECTURE.md`. Puis `git rm --cached sources/.htaccess` ou retrait des
   règles WordPress qu'il contient.

## 6. Recommandation et séquencement

1. **Piste 1** : c'est le gain principal (la coupure) pour un effort faible. Une spec
   avec critères testables, un essai en préprod, puis la prod. Ajouter la page de
   maintenance au passage.
2. **Retrait de WordPress** (§ 5), dès que les médias sont récupérés. Il est
   indépendant de la piste 1 et peut se faire en parallèle.
3. **Option B** (config au démarrage pour app2/app4) puis **piste 2** : déploiements
   rapides, « déployé = testé », une archive promue de la préprod à la prod.
4. **Piste 3** quand les pistes 1 et 2 seront stables : avec WordPress parti, le
   risque principal tombe. Elle mérite sa propre spec.
5. **Piste 4** : seulement si un besoin réel apparaît.

## 7. Comment mesurer (critère d'acceptation commun)

Pendant un déploiement en préprod, une sonde interroge chaque brique toutes les
secondes et journalise le code HTTP :

- site public `/` ;
- `/api2/doc` ;
- `/admin2/` ;
- bord de terrain `app.` ;
- une page legacy (`/admin/` ou un PDF).

**Coupure = nombre de secondes sans réponse 2xx/3xx, par brique.** À relever avant le chantier
(référence), puis après chaque piste. Cible de la piste 1 : 0 s pour api2, admin2, le
bord de terrain et le legacy, et ≤ 5 s pour le site public.

## 8. Décisions (2026-12-20)

- **Option B** pour app2/app4 (§ 2.2).
- **Artifacts GitHub** pour la piste 2, pas de *release assets*. Le rollback rapide se fait sur
  les versions gardées sur le serveur. Si l'artifact a expiré, la prod reconstruit le même SHA.
- **Médias WordPress** : des images non liées aux articles repris et des documents
  (xls, odt, pdf…), que `app:import-wordpress` ne couvre pas. Voir § 5, étape 1.
- **Pas de gel des déploiements** pendant les compétitions : la piste 1 sera livrée bien
  avant les prochains matchs.
