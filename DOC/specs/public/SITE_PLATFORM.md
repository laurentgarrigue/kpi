# Socle technique du site public (app3 + kpi-layer)

**Phase** : 1 — **Statut** : ✅ Validée (08/10/2026) — 🚀 Livrée (beta) — **Routes techniques** : `/healthz`, `/robots.txt`

## 1. Objectif

Fournir le socle sur lequel toutes les pages publiques seront construites : une application Nuxt 4 rendue
côté serveur (SSR), déployable **en continu** sur des domaines `beta.*` sans aucun impact sur le legacy,
app2, app4 ou api2, jusqu'à la bascule de `www`.

## 2. Architecture

| Élément | Emplacement | Rôle |
|---|---|---|
| **app3** | `sources/app3/` | Site public, Nuxt 4 en SSR (serveur Nitro Node). |
| **kpi-layer** | `sources/kpi-layer/` | Nuxt Layer partagé : jetons de la charte (couleurs, typographie), polices, client api2 (`useApi2`), utilitaires génériques. **Consommé par app3 uniquement** jusqu'à la phase 6 (adoption par app2/app4). |
| **api2** | `sources/api2/` | Source unique des données (endpoints publics GET). |

Règles de découpage (cf. [CLEAN_CODE.md](../../developer/guides/CLEAN_CODE.md)) :
- `utils/` : fonctions pures, testées unitairement ;
- `composables/` : état et accès aux données ;
- `components/` : affichage, sans appel réseau ;
- `pages/` : assemblage ; `server/` : routes techniques Nitro.
- Ce qui est propre au site public reste dans app3 ; ce qui est réutilisable par app2/app4 (charte, client
  api2, composants de résultats) va dans le layer.

## 3. Configuration (runtime)

Toute la configuration passe par `runtimeConfig`, surchargée à l'exécution par les variables `NUXT_*` du
conteneur. **Un même build sert la préprod et la prod**.

| Variable | Côté | Rôle | Dev | Préprod | Prod |
|---|---|---|---|---|---|
| `NUXT_PUBLIC_I18N_BASE_URL` | public | URL canonique du site (canonical, `hreflang` — option `baseUrl` de `@nuxtjs/i18n`, source unique — et `robots.txt`) | `https://kpi.localhost` (depuis le 14/12/2026) | `https://preprod.kayak-polo.info` (depuis la phase 5) | `https://www.kayak-polo.info` (depuis la phase 5) |
| `NUXT_PUBLIC_BETA` | public | `true` tant que le site n'est pas officiel : non-indexation (le bandeau beta est retiré depuis la phase 5) | `true` | `true` (préprod jamais indexée) | `false` depuis la bascule (phase 5) |
| `NUXT_PUBLIC_API2_BASE_URL` | public | api2 vue du navigateur | `https://kpi.localhost/api2` | `https://preprod.kayak-polo.info/api2` | `https://kayak-polo.info/api2` |
| `NUXT_API2_INTERNAL_URL` | serveur | api2 vue du serveur Nitro (réseau Docker, sans Traefik ni préfixe `/api2`) | `http://kpi_api2` | `http://kpi_preprod_api2` | `http://kpi_api2` |
| `NUXT_PUBLIC_LEGACY_BASE_URL` | public | Site actuel : liens de repli des menus, images `/img/...`, PDF | `https://kpi.localhost` | `https://preprod.kayak-polo.info` | `https://www.kayak-polo.info` |
| `NUXT_PUBLIC_APP2_BASE_URL` | public | Application de suivi d'événement | `https://app.kpi.localhost` | `https://app.preprod.kayak-polo.info` | `https://app.kayak-polo.info` |

Les valeurs sont **dérivées de `KPI_DOMAIN_NAME` et `APPLICATION_NAME`** dans les fichiers compose : aucune
nouvelle variable n'est ajoutée à `docker/.env`.

## 4. Comportement

### 4.1 Rendu et cache
- SSR pour toutes les pages. Les règles de cache (`routeRules`, SWR) sont fixées **par la spec de chaque
  page** ; le socle n'en impose aucune.
- Le cache de pages (stockage `cache` de Nitro) est **borné en mémoire** : au-delà d'un plafond en octets et en
  nombre d'entrées, les pages les moins récemment servies sont évincées. Sans plafond, chaque URL distincte
  (saison × compétition × onglet × langue × requête × payload) reste en mémoire pour toujours : une fois le site
  exploré par les moteurs, le tas Node atteint sa limite et le serveur redémarre toutes les heures (incident du
  2026-12-07, lendemain de la bascule de `www`).
- Les appels à api2 passent par `useApi2` (layer) : URL interne côté serveur, URL publique côté navigateur.
- Une erreur d'api2 ne fait **jamais** tomber la page entière : le bloc concerné affiche un état
  « données indisponibles » et le reste de la page est rendu.

### 4.2 Non-indexation tant que le site est en beta
Quand `NUXT_PUBLIC_BETA` vaut `true` :
- `/robots.txt` renvoie `User-agent: *` / `Disallow: /` ;
- chaque réponse HTML porte l'en-tête `X-Robots-Tag: noindex, nofollow` ;
- la balise `<meta name="robots" content="noindex, nofollow">` est présente.

Quand il vaut `false` : `robots.txt` autorise l'exploration et référence `/sitemap.xml` (sitemap livré en
phase 5), aucun en-tête ni balise `noindex`.

### 4.3 Santé
`GET /healthz` renvoie `200` et `{"status":"ok"}` sans appeler api2 (vérifie que le serveur Nitro répond).
Utilisé par le healthcheck Docker et, après la bascule, par les smoke tests du déploiement.

## 5. Environnements et domaines

| Env | Domaine | Service Docker | Construction |
|---|---|---|---|
| Dev | `kpi.localhost` depuis le 14/12/2026, même routage que la préprod (`beta.kpi.localhost` y redirige) | `node_app3` : `nuxt dev`, rechargement à chaud | — |
| Préprod | `beta.preprod.kayak-polo.info`, puis `preprod.kayak-polo.info` à la phase 5 | `app3` : `node .output/server/index.mjs` | `make app3_generate_preprod` |
| Prod | `beta.kayak-polo.info`, puis `www.kayak-polo.info` à la phase 5 ([SITE_REDIRECTS.md](SITE_REDIRECTS.md) § 3) | `app3` : idem | `make app3_generate_production` |

- Routeur Traefik **dédié** : `Host(beta.${KPI_DOMAIN_NAME})`, certificat via le `certresolver` existant.
  **Aucun routeur existant n'est modifié.**
- `make app3_generate_<env>` construit `.output/` dans un conteneur Node temporaire (montage de `sources/`
  pour inclure `kpi-layer`), puis redémarre le conteneur `app3`. Si `.output/` est absent, le conteneur
  reste démarré et l'indique dans ses logs, sans boucle de redémarrage.
- Logs : `make app3_logs`.

## 6. Déploiement continu

Le code d'app3 suit le flux normal : PR → `main` → préprod automatique ; tag → prod manuelle
([GIT_WORKFLOW.md](../../developer/guides/GIT_WORKFLOW.md)).

**Prérequis, à faire une fois** (hors dépôt) :
1. **DNS** : enregistrements `beta.preprod.kayak-polo.info` et `beta.kayak-polo.info` vers le VPS.
2. **`deploy-wrapper.sh`** (dépôt privé `vps-manager`) : quand le diff touche `sources/app3/` **ou**
   `sources/kpi-layer/`, appeler `make app3_generate_${ENV}` (même mécanique que app2/app4).
3. **Premier démarrage** : `make docker_<env>_up` (crée le conteneur `app3`), puis
   `make app3_generate_<env>`.

**Smoke tests** : l'URL beta n'était **pas** dans les smoke tests bloquants avant la bascule (une panne du
beta ne devait pas provoquer le rollback du reste). Depuis le lot L1 du déploiement sans coupure
([DEPLOYMENT_ZERO_DOWNTIME.md](../DEPLOYMENT_ZERO_DOWNTIME.md) § 4.6), app3 est **bloquant** : un échec de build
annule le déploiement, et `https://www.<domaine>/healthz` (préprod : `https://preprod.kayak-polo.info/healthz`)
fait partie des smoke tests. Chaque build est rangé dans `sources/app3/.releases/<id>/` ; le conteneur démarre
sur la version active (`.output`, lien) et redémarre après la bascule.

## 7. Qualité

- Vitest (unitaires et composants via `@nuxt/test-utils`), ESLint (`@nuxt/eslint`), `nuxi typecheck`.
- CI : jobs lint, tests et build pour `app3` dès qu'un fichier de `sources/app3/` ou `sources/kpi-layer/`
  change.

## 8. Critères d'acceptation

- **PLT-01** — `GET /healthz` renvoie `200` avec `{"status":"ok"}`.
- **PLT-02** — En beta, `GET /robots.txt` contient `Disallow: /` ; hors beta, il ne l'interdit pas et cite le
  sitemap.
- **PLT-03** — En beta, les pages HTML portent l'en-tête `X-Robots-Tag: noindex, nofollow` et la balise
  `meta robots` correspondante ; hors beta, ni l'un ni l'autre.
- **PLT-04** — `useApi2` utilise `NUXT_API2_INTERNAL_URL` côté serveur et `NUXT_PUBLIC_API2_BASE_URL` côté
  navigateur.
- **PLT-05** — Jusqu'à la phase 5, les fichiers compose déclarent pour app3 un routeur limité à `Host(beta.${KPI_DOMAIN_NAME})`
  et ne modifient aucun autre routeur (vérifié par `docker compose config` en revue). Depuis la phase 5, le routage de
  préprod et de prod est celui de [SITE_REDIRECTS.md](SITE_REDIRECTS.md) § 3 ; le dev le suit depuis le 14/12/2026 (même liste Apache, redirection temporaire de `beta.kpi.localhost`).
- **PLT-06** — `make app3_generate_preprod` / `make app3_generate_production` produisent
  `sources/app3/.output/server/index.mjs` et redémarrent le conteneur `app3`.

- **PLT-07** — Le payload (`{page}/_payload.json`) de chaque page mise en cache est servi (200) : les règles de
  cache (`routeRules`) couvrent la page **et** son payload, sinon chaque préchargement de lien (`NuxtLink`) est
  une 404 et le payload mis en cache n'est jamais utilisé.
- **PLT-08** — Le cache de pages est borné : quand on y écrit plus de pages que son plafond en octets, les moins
  récemment utilisées sont évincées, la taille totale reste sous le plafond, et les clés restantes restent listables
  (purge CMS-07).
- **PLT-09** — Les liens ne préchargent la page visée qu'au survol ou au focus (`interaction`), pas dès qu'ils
  deviennent visibles : une page chargée par un navigateur automatisé ne déclenche plus des dizaines de requêtes de
  payload. Les fichiers `/_nuxt/*` sont servis par nginx, hors du processus Node (`app3-static`, `nginx-static/prod/default.conf`).

## 9. Hors périmètre / questions ouvertes

- Mesure d'audience (Matomo) : en mode sans cookie, voir [FEATURE_ANALYTICS.md](FEATURE_ANALYTICS.md).
- Sitemap, redirections 301 : phase 5.
- Invalidation du cache Nitro à la publication d'un article : phase 4a.
