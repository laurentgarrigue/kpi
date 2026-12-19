# app3 sous charge : robots, limitation de débit, fail2ban, plusieurs instances

**Date** : 8 décembre 2026 — **Statut** : 📋 étude, aucune décision prise — **Portée** : app3 (site public), Traefik, VPS de production

## 1. Pourquoi cette étude

Le 7 décembre, lendemain de la bascule de `www`, le healthcheck de vps-manager a envoyé des alertes « 404 sur
`https://www.kayak-polo.info` ». Deux causes se sont enchaînées :

1. **Plantages mémoire** (15 redémarrages en 24 h) : cache de pages non borné. **Corrigé** (PR #474, `lru-cache`),
   aucun plantage depuis.
2. **Coupures de 1 à 2 minutes sans redémarrage**, qui continuent : à 04:13, 04:45, 08:05 et 08:13 le 8 décembre,
   Traefik n'a plus de route vers app3 et répond 404 sans service (1 200 à 1 300 requêtes par minute concernées).
   C'est le sujet de cette étude.

## 2. Ce que montrent les mesures

Source : `/var/log/traefik/access.log` (format commun, heures UTC), fenêtre **8 décembre 06:00–08:00 UTC**,
62 091 requêtes passées par le routeur `app3`. Script jetable, non versionné.

### 2.1 Mécanisme de la coupure (probable, non prouvé)

| Observation | Source |
|---|---|
| `kpi_app3` n'a **pas redémarré** (`RestartCount=0`), pas d'erreur mémoire | `docker inspect`, `docker logs` |
| Sonde Docker : `Health check exceeded timeout (5s)` à 08:13:53 | `docker inspect … .State.Health.Log` |
| Journal vps-manager : `curl: 28` (délai dépassé) à 04:45, 06:00, 06:15, 07:30, puis 404 à 08:05 | `/data/logs/health-check/health-check.log` |
| Les 404 de la coupure ont pour routeur `-` : **Traefik ne connaît plus app3** | access.log |

Lecture : Node est saturé, `/healthz` ne répond plus en 5 s trois fois de suite (`retries: 3`, `interval: 30s`),
Docker passe le conteneur en `unhealthy`, **Traefik retire alors le conteneur de son routage** (le fournisseur Docker
ignore les conteneurs non `healthy`), puis le remet dès qu'une sonde réussit. **Confirmé** (§ 8, Q1) : le fournisseur
Docker de Traefik exclut les conteneurs `unhealthy` **et** `starting` (le journal DEBUG affiche « Filtering unhealthy or
starting container »), et sans serveur il n'y a plus de routeur, donc un 404. Source : synthèse Perplexity du
8 décembre 2026 citant la doc Traefik et la communauté, **pas testé sur la 3.6.15** ; l'option `allowEmptyServices`
(§ 4.5) change ce 404 en 503.

### 2.2 Un serveur Node saturé, pas un site attaqué par quelques IP

- **8,6 requêtes/s en moyenne**, pointes à 45/s (2 700 par minute). Temps de service cumulé : 154 852 s sur
  7 200 s de fenêtre, soit **~21 requêtes en attente en permanence** : la file d'attente est le problème.
- **11 % des requêtes se terminent en 499** (le client a abandonné avant la réponse), pour 77 746 s d'attente cumulée.
  Ce n'est pas du 404 : **seulement 112 vraies 404 en 2 h (0,2 %)**.
- Répartition par type :

| Type | Part des requêtes | Remarque |
|---|---|---|
| `…/_payload.json` | **48 %** | extraits de payload Nuxt (PLT-07) |
| `/_nuxt/*.js` | 16 % | assets JavaScript servis par Node |
| Pages HTML (résultats, équipes, calendrier…) | le reste | |

- **53 % des réponses 200 portent une chaîne de requête** (`competition`, `season`, `team`, `limit`, `month`, `day`,
  `view`…) : 33 172 URL distinctes pour 53 930 réponses, soit **au mieux 38 % de redemandes** exploitables par le
  cache de pages (qui clé sur l'URL complète).
- **Répartition par IP** : 6 111 IP distinctes. **Deux IP font 21 % du trafic** (`74.7.241.38` : 8 699 requêtes,
  `216.73.217.128` : 4 640). **Les 6 106 autres font 78 %**, à moins de 100 requêtes chacune en 2 h.
- **Le serveur est petit** : VPS à **2 vCPU**, 8 Go de RAM, charge moyenne 3,6 (> 2 cœurs), 7 % de vol de CPU
  (`st`). Node n'utilise qu'un cœur ; api2 (FrankenPHP), MariaDB, Apache et Traefik se partagent le reste.

### 2.3 Ce que les premières mesures ne disaient pas (levé au § 2.4)

- **Robot ou humain ?** Le journal Traefik n'enregistre ni `User-Agent` ni `Referer` (`"-" "-"` partout : Traefik
  les supprime par défaut). On ne peut donc pas séparer les robots des visiteurs, ni savoir si les `_payload.json`
  viennent de robots qui rendent le JavaScript ou **de simples visiteurs** : `NuxtLink` précharge le payload de chaque
  lien visible (jusqu'à plusieurs dizaines par page), ce qui multiplie les requêtes par visite.
- Les deux grosses IP n'ont pas de nom inverse (DNS) : leur identité est inconnue.
- Une fenêtre de 2 h un mardi matin : pas de mesure un week-end de compétition.

### 2.4 Mesures avec `User-Agent` et `Referer` (10 décembre)

Journal Traefik avec les deux en-têtes (branche `feat/access-log-user-agent`, appliquée le 9 décembre à 23:33 UTC).
Fenêtre **9 décembre 23:33 → 10 décembre 21:44 UTC (22 h)** : 441 521 requêtes sur le routeur `app3` (5,6/s en
moyenne), 44 872 IP distinctes. Classement par `User-Agent`, script jetable :

| Famille | Requêtes | IP distinctes | Part du temps de service | Moyenne |
|---|---|---|---|---|
| **`Macintosh … Chrome/145.0.0.0`** (un seul UA, voir ci-dessous) | **300 899 (68,2 %)** | 8 831 | **88,3 %** | 2 084 ms |
| Autres navigateurs (Chrome 133 à 159, Firefox, Safari…) | 97 329 (22,0 %) | 36 233 | 9,8 % | 713 ms |
| Robots déclarés (Bing, Google, Apple, DataForSEO, Petal, Meta…) | 16 079 (3,6 %) | 511 | 1,1 % | 499 ms |
| **ClaudeBot** (Anthropic, se déclare) | 27 214 (6,2 %) | 6 | 0,9 % | 223 ms |

**Constats**
1. **Une seule signature fait 68 % des requêtes et 88 % du temps de service.** Un seul `User-Agent`, `Chrome/145.0.0.0`
   sous macOS, alors que les vrais visiteurs ont des versions de Chrome variées (133 à 159) et mises à jour. Ce n'est
   pas un navigateur de visiteur : 99 % de ses pages arrivent **sans `Referer`** (8 347 sur 8 408), 8 151 de ses 8 831 IP
   n'ont fait que quelques requêtes (**réseau de proxys à IP tournantes**), et chaque page entraîne **25 `_payload.json`
   et 9 fichiers `_nuxt`** (contre 0,4 et 0,2 pour les autres navigateurs). C'est un navigateur automatisé qui exécute
   le JavaScript : toutes les pages se rendent en entier, tous les liens visibles sont préchargés.
2. **Les `_payload.json` ne viennent donc pas de visiteurs** : 100 % de ceux des « navigateurs » portent un `Referer`
   interne, c'est le préchargement de `NuxtLink` déclenché par ce robot. La piste « préchargement au survol » du § 4.1
   devient **la bonne réponse**, et non plus une hypothèse.
3. **Le limiteur par IP du § 4.3 ne l'attraperait pas** (IP tournantes, médiane 1 requête par IP). Un filtre sur le
   **`User-Agent`** (§ 4.4) l'attrape, avec très peu de risque : aucun visiteur réel n'a ce profil.
4. **ClaudeBot** : 6 IP seulement (dont `216.73.217.109` pour 22 048 requêtes), 223 ms en moyenne, peu coûteux. Lui,
   un limiteur par IP ou un `robots.txt` le traitent. Décision éditoriale (§ 4.4).
5. **Coupures toujours actives** : minutes sans route (404 sans service) à 05:52, 07:41, 08:45, 16:28, 18:55 et 20:13 UTC
   le 10 décembre ; le healthcheck de vps-manager a alerté à 09:45 (heure locale). `kpi_app3` : 0 redémarrage, 362 Mo.
   Le goulot est donc bien la charge de ce trafic automatisé.

Les 499 (client qui abandonne) sont 7,9 % pour cette famille, 1,7 % pour les autres navigateurs : les visiteurs réels
sont ralentis par la file d'attente que crée le robot.

## 3. Hypothèse d'origine écartée

Ma première piste (mettre en cache les 404 de pages inexistantes) reposait sur des 404 vus dans les logs applicatifs
d'app3. Les chiffres ci-dessus la réfutent : les 404 sont **0,2 %** du trafic. **Aucun code n'a été écrit pour cette
piste.** Le coût est dans le volume de requêtes valides (pages, payloads, assets) qui dépasse la capacité d'un
processus Node sur un cœur partagé.

## 4. Comment limiter le débit des robots

Quatre leviers, du moins au plus intrusif. Le routeur `app3` ne reçoit **ni `/api2` ni `/admin2`** (ils ont leurs
propres routeurs, de priorité supérieure) : un middleware posé sur `app3` ne peut pas toucher le live (Mercure,
scoring, app2 qui appelle `/api2` en cross-origin).

### 4.1 Réduire la demande à la source (sans bloquer personne)

| Levier | Effet attendu | Risque |
|---|---|---|
| **Précharger au survol, pas à la visibilité** : `experimental.defaults.nuxtLink.prefetchOn = { interaction: true }` dans `nuxt.config.ts` | supprime les rafales de `_payload.json` déclenchées par les liens simplement visibles ; peut retirer une grande part des 48 % si elles viennent de navigateurs | légère perte de réactivité au clic ; **à mesurer d'abord** (§ 8, Q2) |
| **Servir `/_nuxt/*` en cache fort hors de Node** (Traefik, ou `nginx_static` déjà présent) | retire 16 % des requêtes du processus Node ; les fichiers sont immuables (nom haché) | un routeur Traefik de plus à tenir, nom de fichier à rendre accessible à nginx |
| **Ne pas différencier le cache par paramètres inutiles** (`limit`, `view`, `day`…) | monte le taux de redemande au-delà de 38 % | la clé de cache des `routeRules` Nitro n'est pas configurable : demande un `defineCachedEventHandler` sur mesure, plus de code |

### 4.2 `robots.txt`

Aujourd'hui `robots.txt` ne contient que `Allow: /` et le sitemap ([robots.ts](../../../sources/app3/shared/utils/robots.ts)).

- `Crawl-delay: 10` est respecté par Bing, Yandex, plusieurs robots d'IA, **ignoré par Google**.
- `Disallow: /*_payload.json` : les robots sérieux appliquent les jokers. **Risque à tester avant** : si Google
  rend les pages avec JavaScript et que l'hydratation attend le payload, le bloquer peut dégrader le rendu indexé.
  À valider dans Search Console (« Inspecter l'URL ») sur une préprod, jamais en prod à l'aveugle.
- Un robot qui ignore `robots.txt` n'est pas arrêté : c'est un levier de courtoisie, pas de protection.

### 4.3 Middlewares Traefik (recommandé)

Traefik v3 fournit deux middlewares, déclarables en labels dans `docker/compose.prod.yaml` comme les redirections :

```yaml
# Au plus N requêtes en cours par IP (protège la file d'attente de Node) :
- "traefik.http.middlewares.app3-inflight.inflightreq.amount=20"
# Débit moyen par IP, avec rafale (tolère le chargement d'une page et de ses assets) :
- "traefik.http.middlewares.app3-ratelimit.ratelimit.average=15"
- "traefik.http.middlewares.app3-ratelimit.ratelimit.period=1s"
- "traefik.http.middlewares.app3-ratelimit.ratelimit.burst=80"
- "traefik.http.routers.app3.middlewares=app3-inflight,app3-ratelimit"
```

- Réponse **429** immédiate, sans bannissement, **retour à la normale dès que le débit baisse** : aucune action
  humaine après un événement.
- La clé est l'IP source (Traefik reçoit l'IP réelle : le journal le montre). Les compteurs sont en mémoire de
  Traefik, remis à zéro à son redémarrage.
- Les valeurs ci-dessus sont des **ordres de grandeur à calibrer** sur le journal : un navigateur charge une page
  avec ~30 requêtes en rafale ; un visiteur actif reste très en dessous de 5 requêtes/s en moyenne.
- **Limite majeure : 78 % du trafic vient de 6 106 IP à moins de 100 requêtes chacune.** Une limite par IP
  n'attrape que les deux grosses IP (21 %). Contre un trafic réparti, elle ne protège pas : voir § 5 et § 6.

### 4.5 Répondre 503 plutôt que 404 quand app3 est indisponible

Option `providers.docker.allowEmptyServices: true` dans `traefik.prod.yaml` : le service app3 reste déclaré même
quand tous ses conteneurs sont `unhealthy`, et Traefik répond **503** (« indisponible, réessayez ») au lieu de 404
(« la page n'existe pas »). Gain réel : un robot de moteur de recherche ne retient pas un 404 pour `www` ; le
healthcheck de vps-manager et les alertes disent « 503 », plus parlant. **Ne résout pas la saturation.** Un défaut
signalé sur les versions postérieures à la 3.7.1 (500 au lieu de 503 avec des services déclarés par labels, correctif
en cours) : **à essayer sur la 3.6.15 en préprod avant la prod**. Concerne tous les services de Traefik, pas seulement
app3 (à relire avec `api2`, `kpi_php`).

### 4.4 Filtrer par `User-Agent` ou par plage d'IP

Le routeur Traefik sait refuser par `HeaderRegexp(User-Agent, …)` ou `ClientIP(…)`. Efficace contre des robots
identifiés et sans valeur pour nous (aspirateurs SEO, certains robots d'IA), **mais** : il faut d'abord **enregistrer
le `User-Agent`** dans le journal (`accessLog.fields.headers.names.User-Agent: keep`, dans
`/data/traefik/config/traefik.prod.yaml`, repo `vps-manager`), puis choisir **qui** on refuse : c'est une décision
éditoriale (référencement, visibilité dans les assistants d'IA), pas technique.

## 5. fail2ban peut-il aider ?

**Existant** (`vps-manager`, `system/etc/fail2ban/jail.d/kpi.local`) : jails `sshd`, `apache-php-scan-*`,
`traefik-auth` (déjà sur `/var/log/traefik/access.log`), `recidive`. Le web arrive par `FORWARD → DOCKER-USER` : les
bannissements web utilisent `chain=DOCKER-USER`. Les réseaux Docker sont dans `ignoreip`.

**Ce qu'une jail `traefik-app3-flood` ferait** : filtre sur les lignes `"app3@docker"`, `maxretry` élevé sur
`findtime` court (par exemple 600 requêtes en 60 s, soit 10/s soutenus), `bantime` court (10 à 15 minutes).

| | Positif | Négatif |
|---|---|---|
| Efficacité | bloque au pare-feu, **avant** Traefik et Node : soulage aussi Traefik | **n'attrape que les IP lourdes** : à 1,2 requête/s de moyenne, `74.7.241.38` ne dépasserait pas un seuil de 10/s |
| Grands événements | — | **risque réel de bannir un site entier** : le public d'un gymnase, un réseau mobile en CGNAT ou le Wi-Fi d'une salle partagent une IP ; un week-end de compétition, des dizaines de personnes rechargent les résultats en même temps |
| Exploitation | un outil déjà en place, bans visibles et journalisés | délai de détection (fail2ban lit le fichier avec retard), journal Traefik à analyser en continu (141 Mo écrits entre 01:00 et 08:16 le 8 décembre), rotation à surveiller, bans persistants à lever à la main en cas d'erreur |
| Ciblage | peut isoler `app3` du reste | ne voit ni `User-Agent` (supprimé du journal), ni les 499 comme un signal fiable |

**Verdict** : fail2ban est **le moins bon outil** pour ce cas. Il est adapté à des attaques ciblées (scan de
scripts, force brute) et mal adapté à une charge répartie sur des milliers d'IP. Si on le met en place malgré tout :

- jail **limitée au routeur `app3`** (jamais `/api2`, qui porte le live), seuil de **plusieurs fois le débit maximal
  d'un humain**, `bantime` de **10 minutes sans incrément**, **pas** dans `recidive` ;
- liste `ignoreip` des adresses connues de l'organisation et des salles habituelles ;
- à désactiver (`fail2ban-client stop <jail>`) la veille d'un gros événement, ou relever le seuil ;
- la limitation par Traefik (§ 4.3) fait **mieux, plus vite et sans effet persistant**.

## 6. Plusieurs instances d'app3

### 6.1 Ce que ça apporterait

- **Fin des coupures de 404** : avec deux instances, une instance `unhealthy` est retirée, l'autre continue de servir.
  C'est le seul levier qui traite **le symptôme que voient les visiteurs et les alertes**.
- **Déploiements sans coupure** : aujourd'hui, `make app3_generate_production` redémarre le conteneur unique
  (quelques secondes à 20 s de 404, déjà visibles dans le journal : 21:25 et 21:30 le 7 décembre). Avec deux
  instances, on redémarre l'une puis l'autre.
- **Un deuxième cœur utilisé** : Node est monothread.

### 6.2 Ce que ça coûterait

| Sujet | Détail |
|---|---|
| **CPU : gain limité** | le VPS a **2 vCPU déjà à charge 3,6**. Une 2e instance se disputerait les cœurs avec api2, MariaDB, Apache. Sans machine plus grosse, **on déplace le goulot plutôt qu'on ne l'élargit** |
| **Mémoire** | +650 Mo par instance (RAM : 4,6 Go utilisés sur 8 ; swap déjà entamé, 454 Mo) |
| **Cache de pages dupliqué** | chaque instance a son propre `lru-cache` (128 Mo) : les mêmes pages sont rendues deux fois, le taux de succès du cache baisse |
| **Purge du cache cassée** | api2 appelle `APP3_INTERNAL_URL` (`http://kpi_app3:3000`) à chaque publication ([purge.post.ts](../../../sources/app3/server/routes/_internal/purge.post.ts)). Avec deux instances, **une seule est purgée** : l'autre sert l'ancien contenu jusqu'à 5 minutes (60 s pour les actualités). À traiter : purge de toutes les instances (liste d'URL côté api2), ou cache partagé (§ 6.3) |
| **Conteneur nommé** | `container_name: ${APPLICATION_NAME}_app3` interdit `deploy.replicas`. Il faut deux services (`app3`, `app3_b`) ou retirer le nom fixe, puis adapter `make app3_restart` et `app3_generate_*` |
| **Équilibrage** | Traefik répartit tout seul entre conteneurs partageant le même nom de service dans les labels : pas de composant à ajouter |
| **Parité dev/préprod** | à décider : tout doubler, ou seulement la prod (comportement différent à tester) |
| **Complexité** | un déploiement à ordonner (redémarrage en deux temps), une purge à fiabiliser, une alerte de plus à comprendre |

### 6.3 Variantes

| Variante | Avantage | Inconvénient |
|---|---|---|
| **A. Deux conteneurs app3 identiques** | simple, zéro changement de code, supprime les coupures | purge à corriger, cache dupliqué, mémoire ×2 |
| **B. Mode cluster dans un seul conteneur** (preset Nitro `node-cluster`) | un seul service pour Docker et Traefik, un seul nom, healthcheck inchangé | une sonde ne voit qu'un worker ; le cache et la purge restent par processus ; **moins de résilience** (le conteneur reste l'unité retirée du routage) |
| **C. Cache partagé** (Redis ou disque) pour les pages | purge unique, pas de duplication | un service de plus, latence réseau, changement du stockage Nitro (`nitro.storage.cache`) |
| **D. Statu quo + limitation Traefik + préchargement au survol** | aucun changement d'architecture | ne supprime pas la coupure si la charge reste > capacité d'un cœur |

## 7. Recommandation

Dans cet ordre, en mesurant entre chaque étape :

1. ✅ **Voir avant d'agir : fait** (journal Traefik avec `User-Agent` et `Referer`, résultats au § 2.4).
2. ✅ **Codé, à déployer (préprod d'abord)** : **Refuser la signature qui fait 68 % du trafic** (§ 4.4) : `User-Agent` `Macintosh … Chrome/145.0.0.0` écarté par
   Traefik avant Node (condition ajoutée à la règle du routeur `app3`, ou routeur de plus haute priorité). À essayer
   en préprod, **à surveiller** (le robot peut changer de version : prévoir une règle sur « version de Chrome trop
   ancienne » plutôt que sur le seul 145, à calibrer). Effet attendu : jusqu'à 88 % du temps de service retiré.
3. ✅ **Codé, à déployer** : **Réduire la demande** : préchargement des liens au survol seulement (§ 4.1) et `/_nuxt/*` servis hors de Node.
   Retire aussi la cause du « 25 payloads par page » pour les robots qui exécuteraient encore le JavaScript.
   Réalisé : `LINK_PREFETCH_ON` (PLT-09) ; `/_nuxt/*` servi par nginx via le préfixe `/app3-static` (routeur Traefik
   `nginx_app3_static`, priorité 80). Routeur `app3_robot` (priorité 11, `noop@internal` : 418) sur la signature exacte.
   **À surveiller après déploiement** : part des 418 dans le journal, disparition des `_payload.json` en rafale, et que
   le robot ne change pas de version (sinon élargir la règle).
4. **Limiter par IP dans Traefik** (§ 4.3), valeurs calibrées sur le journal, d'abord en préprod. Protège contre
   les deux grosses IP (21 %) et contre toute future rafale ; sans effet persistant, sans risque pour le live.
5. **Deux instances (variante A)** si les coupures persistent après 2 à 4 : c'est la seule réponse au symptôme
   « 404 sur `www` », à condition de **traiter la purge** et d'accepter que **le gain CPU reste limité tant que le VPS
   a 2 vCPU** (passer à 4 vCPU change la valeur de cette option).
6. **fail2ban : ne pas l'utiliser pour ce cas.** Si on le fait, selon § 5.

Le healthcheck (`timeout`, `retries`) n'est **pas** à assouplir : décision déjà prise, car cela masquerait la
saturation sans la traiter.

## 8. Questions ouvertes

| # | Question | Comment y répondre |
|---|---|---|
| Q1 | ✅ Traefik retire-t-il un conteneur `unhealthy` de son routage ? | **Oui** (§ 2.1). Reste à l'observer sur la 3.6.15 : `--log.level=DEBUG` ou sonde en échec en préprod |
| Q2 | ✅ Quelle part du trafic vient de robots ? | **Au moins 68 % + 6 % (ClaudeBot) + 3,6 % de robots déclarés** : § 2.4. À refaire un week-end de compétition |
| Q3 | Que fait le trafic un week-end de compétition ? | même journal, comparer samedi/dimanche à un mardi |
| Q4 | ✅ Les grosses IP (§ 2.2) : qui est-ce ? | `216.73.217.x` = ClaudeBot (se déclare) ; `136.243.220.211` = DataForSeoBot (se déclare) ; reste à décider : accepter, ralentir ou refuser (choix éditorial) |
| Q5 | Veut-on un VPS à 4 vCPU ? | coût contre bénéfice : conditionne l'intérêt des instances multiples |
| Q6 | Peut-on bloquer `_payload.json` dans `robots.txt` sans dégrader l'indexation ? | essai en préprod + Search Console |

## 9. Critères de réussite

- 0 alerte « 404 » du healthcheck sur 7 jours glissants.
- Part de 499 sous 1 % ; temps de service moyen sous 200 ms sur la fenêtre mesurée ici.
- Aucune requête de `/api2` (live, scoring) refusée en 429 ; aucun visiteur légitime refusé un week-end de
  compétition (contrôle sur le journal de la première soirée d'événement après mise en place).
