# Site public (app3) — checklist de test et de déploiement par phase

**Créée le** : 8 octobre 2026 — **À compléter à chaque phase** (une section par phase, cochée au fil de l'eau)
**Validée** jusqu'à la production de la phase 4 incluse le 17/10/2026 (phases 1 à 4 livrées sur `beta.kayak-polo.info`) ;
prochaine étape : phase 5, bascule de `www` le lundi 07/12/2026 (§ Phase 5).
**Contexte** : [PUBLIC_SITE_REDESIGN_STRATEGY.md](PUBLIC_SITE_REDESIGN_STRATEGY.md) ·
specs [DOC/specs/public/](../../specs/public/README.md) · socle [SITE_PLATFORM.md](../../specs/public/SITE_PLATFORM.md)

> **Convention** (comme le [runbook](../infrastructure/DEPLOYMENT_RUNBOOK.md)) : ⌨️ poste de dev ·
> 🖥 VPS (SSH, en tant que `laurent` sauf mention) · 🌐 interface GitHub · 🌍 hébergeur DNS ·
> 📦 autre dépôt (`vps-manager`, privé).

**Règle générale** : app3 n'est servi que sur `beta.*`. À chaque étape, on vérifie **aussi** que le site actuel,
app2, app4 et api2 n'ont pas bougé (section « Non-régression » de chaque phase).

---

## Phase 1 — Socle (template, menus, accueil, `beta.*`)

Branche : `claude/public_site_redesign_strategy` · Specs : SITE_PLATFORM, SITE_LAYOUT, SITE_NAVIGATION, PAGE_HOME.

### 1.1 ⌨️ Tester en local

```bash
git fetch origin && git checkout claude/public_site_redesign_strategy && git pull
make app3_npm_ci            # 1re fois : dépendances via un conteneur temporaire (node_modules à votre UID)
make docker_dev_up          # crée kpi_node_app3 (image docker/node) et démarre nuxt dev
make dev_status             # ligne « app3 site public (Nuxt) » → 200 (attendre ~15 s au 1er démarrage)
```

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | `make app3_logs` | `Nuxt … ready`, `Local: http://0.0.0.0:3003/`, aucune erreur | ☑ |
| 2 | Navigateur : `https://beta.kpi.localhost` | Bandeau bleu clair « Version bêta… », logo FFCK, barre de navigation marine, « Le kayak-polo en France », 6 événements récents (base de dev) | ☑ |
| 3 | Clic sur « Compétitions » puis Échap | Le sous-menu s'ouvre au clic, se ferme avec Échap ; entrées marquées d'une icône « lien externe » | ☑ |
| 4 | Clic sur « Calendrier » | Ouvre `https://kpi.localhost/kpcalendrier.php?lang=fr` (legacy) | ☑ |
| 5 | Clic sur « EN » | URL `/en`, textes en anglais, `<html lang="en-GB">` ; « Calendar » mène à `…?lang=en` | ☑ |
| 6 | Fenêtre < 1024 px | Bouton « Menu » ; panneau vertical ; groupes dépliables | ☑ |
| 7 | Clic sur une carte d'événement | Ouvre `https://app.kpi.localhost/event/<id>` (app2) | ☑ |
| 8 | `https://beta.kpi.localhost/nimporte-quoi` | Page « Page introuvable » dans le gabarit, statut 404 | ☑ |
| 9 | `curl -sk https://beta.kpi.localhost/healthz` | `{"status":"ok"}` | ☑ |
| 10 | `curl -sk https://beta.kpi.localhost/robots.txt` | `User-agent: *` / `Disallow: /` | ☑ |
| 11 | `curl -skI https://beta.kpi.localhost/ \| grep -i x-robots` | `x-robots-tag: noindex, nofollow` | ☑ |
| 12 | `make app3_test` | `Test Files 9 passed`, `Tests 49 passed` (unit + nuxt + e2e) | ☑ |
| 13 | `make app3_lint` | ESLint et typecheck sans erreur | ☑ |
| 14 | Alerte de certificat sur `beta.kpi.localhost` ? | Non : couvert par `*.kpi.localhost`. Sinon `make dev_certs` puis redémarrer Firefox | ☑ |

**Non-régression locale** : `make dev_status` → legacy, api2, app2, app4 inchangés (mêmes codes qu'avant). ☑

### 1.2 ⌨️ 🌐 PR et CI

```bash
make pr_create              # PR vers main (titre conseillé : « feat: public website socle (app3, phase 1) »)
make pr_checks
```

| Job CI | Attendu | ☑ |
|---|---|---|
| `changes` | `app3=true`, `docker=true` (compose + Makefile modifiés), `legacy=false` | ☑ |
| `lint-nuxt (app3)`, `build-nuxt (app3)`, `audit-npm (app3)` | verts | ☑ |
| `tests-app3` | typecheck + 49 tests verts (le build e2e prend ~1 min) | ☑ |
| `lint-docker`, `trivy-config` | verts (nouveaux services compose) | ☑ |
| `bump-version` | **aucun bump app3** à cette PR (app3 n'existe pas encore sur `main`) ; bump d'app2/app4 seulement s'ils sont touchés (ils ne le sont pas) | ☑ |
| `ci-summary` | vert | ☑ |

Revue : **valider les 4 specs** (statut « Proposée » → « Validée » dans `DOC/specs/public/README.md`). ☑

### 1.3 📦 🌍 Prérequis serveur (une fois, avant ou juste après le merge)

| # | Où | Action | Résultat attendu | ☑ |
|---|---|---|---|---|
| 1 | 🌍 DNS | Créer `beta.preprod.kayak-polo.info` et `beta.kayak-polo.info` → même cible que `preprod.kayak-polo.info` / `kayak-polo.info` (A/AAAA ou CNAME) | `dig +short beta.preprod.kayak-polo.info` et `dig +short beta.kayak-polo.info` renvoient l'IP du VPS | ☑ |
| 2 | 📦 `vps-manager` / `deploy-wrapper.sh` | Dans le rebuild sélectif, quand le diff touche `sources/app3/` **ou** `sources/kpi-layer/` : appeler `make app3_generate_${ENV}` (comme `app2`/`app4`). Si la règle actuelle est un motif `sources/app*`, ajouter explicitement `sources/kpi-layer/` | Lecture du diff du wrapper : la nouvelle condition est présente |☑ |
| 3 | 📦 `vps-manager` | Déployer la nouvelle version du wrapper sur le VPS (`git -C /data/vps-manager pull`) | `/home/deploy/deploy-wrapper.sh` (symlink) contient la nouvelle condition | ☑ |
| 4 | 📦 `vps-manager` | **Ne pas** ajouter `beta.*` aux `SMOKE_URLS_*` avant la bascule (une panne du beta ne doit pas déclencher de rollback) | `SMOKE_URLS_PREPROD` / `_PRODUCTION` inchangés | ☑ |

> **Ligne 2** : version modifiée de `deploy-wrapper.sh` fournie le 09/10/2026 (brique `app3` déclenchée par
> `sources/app3/` **ou** `sources/kpi-layer/`, **non bloquante**, reconstruite au rollback ; un changement d'app3
> seul ne régénère plus app2/app4). À déposer sur `vps-manager`, puis ligne 3.

> Le certificat TLS est obtenu automatiquement par Traefik (`certresolver=myresolver`) au premier appel, **une
> fois le DNS propagé**. Avant : erreur de certificat sur `beta.*`, sans conséquence pour le reste.

### 1.4 🌐 🖥 Préprod (`/data/kpi_preprod`)

Le merge de la PR sur `main` déclenche « Deploy preprod ». Le diff touchant `docker/`, le wrapper fait un
`docker_preprod_rebuild` (down + build + up) : **courte coupure de toute la préprod**, comme pour tout changement
de `docker/`.

| # | Commande (🖥 dans `/data/kpi_preprod`) | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | 🌐 Actions → « Deploy preprod » | vert, smoke tests OK | ☑ |
| 2 | `docker ps --filter name=kpi_preprod_app3` (nom = `${APPLICATION_NAME}_app3`) | conteneur `Up` (puis `healthy` après le build) | ☑ |
| 3 | `make app3_generate_preprod` *(seulement si le wrapper ne l'a pas fait)* | `✨ Build complete!` puis `✅ kpi_preprod_app3 redémarré` | ☑ |
| 4 | `make app3_logs lines=20` | `Listening on http://0.0.0.0:3000` ; pas de « app3 non construit » | ☑ |
| 5 | `curl -s https://beta.preprod.kayak-polo.info/healthz` | `{"status":"ok"}` | ☑ |
| 6 | `curl -sI https://beta.preprod.kayak-polo.info/ \| grep -iE "^HTTP\|x-robots"` | `HTTP/2 200`, `x-robots-tag: noindex, nofollow` | ☑ |
| 7 | Navigateur `https://beta.preprod.kayak-polo.info` | Rendu identique au dev ; événements de la base de préprod ; liens de menu vers `https://preprod.kayak-polo.info/kp….php` | ☑ |
| 8 | `docker inspect -f '{{.State.Health.Status}}' kpi_preprod_app3` | `healthy` | ☑ |

**Non-régression préprod** : `https://preprod.kayak-polo.info` (WordPress + `kp*.php`), `/admin2`,
`app.preprod.kayak-polo.info`, `/api2/doc` répondent comme avant ; `make media_status` → 6/6. ☑

### 1.5 ⌨️ 🌐 🖥 Production (`/data/kpi`)

```bash
git checkout main && git pull
make release_tag version=X.Y.Z      # tag de release contenant la phase 1
```

🌐 Actions → « Deploy production » → `ref` = `vX.Y.Z` → approuver.

| # | Commande (🖥 dans `/data/kpi`) | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | Workflow « Deploy production » | vert | ☑ |
| 2 | `docker ps --filter name=kpi_app3` | `Up … (healthy)` | ☑ |
| 3 | `make app3_generate_production` *(si non fait par le wrapper)* | build OK + redémarrage | ☑ |
| 4 | `curl -s https://beta.kayak-polo.info/healthz` | `{"status":"ok"}` | ☑ |
| 5 | `curl -s https://beta.kayak-polo.info/robots.txt` | `Disallow: /` | ☑ |
| 6 | Navigateur `https://beta.kayak-polo.info` | Événements réels ; menus vers `https://www.kayak-polo.info/kp….php` | ☑ |

**Non-régression prod** : `www.kayak-polo.info`, `app.kayak-polo.info`, `/admin2`, `/api2/doc`. ☑

### 1.6 Retours de recette du 08/10/2026 (PR suivante)

Specs mises à jour et **validées** : SITE_LAYOUT (lien admin2 dans l'en-tête, tous les liens app2 en nouvel onglet),
PAGE_HOME (titre « en France et à l'international », section « Prochains événements »), SITE_NAVIGATION (app2 en
nouvel onglet). api2 : `/events/{mode}` expose en plus `start` / `end` (ajout seulement, app2 non concerné).

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | `make app3_test` | vert (60 tests) ; nouveaux critères `LAY-09`, `HOME-07`, `HOME-08` | ☑ |
| 2 | `make api2_test` | vert ; `testEventsExposeStartAndEndDates` | ☑ |
| 3 | `https://beta.kpi.localhost` | « Le kayak-polo, en France et à l'international » ; « Prochains événements » (le plus proche d'abord, badge « En cours ») puis « Événements récents » ; dates sur les cartes | ☑ |
| 4 | En-tête | « ⚙ Administration » → `https://kpi.localhost/admin2/` (icône seule sous 640 px) | ☑ |
| 5 | Clic « En direct », bouton « Suivre un événement en direct », pied de page, carte d'événement | app2 s'ouvre dans un **nouvel onglet** | ☑ |
| 6 | app2 (`https://app.kpi.localhost`) : liste des événements | inchangée | ☑ |
| 7 | Préprod / prod | comme § 1.4 / § 1.5 ; le diff touche `sources/api2/` → **`make api2_restart`** si le wrapper ne l'a pas fait | ☑ |

### 1.7 Retour arrière

| Situation | Action |
|---|---|
| app3 en erreur, le reste fonctionne | 🖥 `docker compose -f docker/compose.<env>.yaml stop app3` — seul `beta.*` est coupé |
| Build app3 KO pendant un déploiement | Corriger sur `main` (PR) ; en attendant, `stop app3` |
| Problème hors app3 lié à la release | Procédure standard du [runbook § 4](../infrastructure/DEPLOYMENT_RUNBOOK.md) |

---

## Phase 2 — Résultats (compétitions, événements, groupes)

Specs : [API_PUBLIC_RESULTS](../../specs/public/API_PUBLIC_RESULTS.md) (api2, critères `API-*`),
[PAGE_COMPETITIONS](../../specs/public/PAGE_COMPETITIONS.md) (`CPL-*`),
[PAGE_COMPETITION](../../specs/public/PAGE_COMPETITION.md) (`CMP-*`),
[PAGE_EVENT_GROUP](../../specs/public/PAGE_EVENT_GROUP.md) (`EVT-*`, `GRP-*`, `AGG-*`).
Statut : ✅ specs **validées** le 08/10/2026 (retours intégrés), ✅ **livrée en production**.

### 2.0 Décisions (prises le 08/10/2026)

| # | Décision | Retenu | ☑ |
|---|---|---|---|
| 1 | D-P2-1 : `r_1_id` / `r_2_id` (licences d'arbitres) | **retirés** de `/group/…/games` et `/event/{id}/games` | ☑ |
| 2 | D-P2-2 : liens PDF | PDF publics appelés en GET (`S`, `Compet`, `lang`, `idEvenement`, `listMatch`) — déjà supportés, vérifiés | ☑ |
| 3 | Onglet par défaut d'une compétition | `ranking` si terminée, sinon `games` | ☑ |
| 4 | Déroulement / Phases | **un seul onglet** `progress`, bascule horizontal / vertical | ☑ |
| 5 | Médailles | rangs 1–3 si `END` et tour final (`Code_tour = 10`) | ☑ |
| 6 | Statistiques | endpoint extensible `/stats/{kind}` (buteurs en phase 2) | ☑ |
| 7 | Accès à l'événement | encarts sur Compétitions (100 % du groupe) et Compétition (≥ 75 %) | ☑ |

### 2.1 Contenu (branche `claude/public_site_redesign_strategy`, une PR, commits relisibles séparément)

| Commit | Contenu | Impact hors beta |
|---|---|---|
| test(api2) | fixtures « résultats » + tests de caractérisation (snapshots JSON) des 4 endpoints d'app2, **avant** tout changement | aucun |
| refactor(api2) | `ResultsScope` / `PublicResultsService` / repository ; endpoints d'app2 délégués, snapshots **inchangés** | api2 (app2) — **vérifier app2** |
| fix(api2) | D-P2-1 (licences d'arbitres retirées) et D-P2-3 (rien de non publié dans les tableaux) : snapshots modifiés par **suppressions seulement** | app2 : plus de `r_1_id`/`r_2_id`, plus de phases de journées non publiées |
| feat(api2) | 10 endpoints publics (tag « 7. Site public ») | ajouts seulement |
| feat(app3) | pages Compétitions, compétition (6 onglets), événement, groupe ; menu `competitions-list` `ready: true` ; accueil → `/events/{id}` | aucun (beta) |

### 2.2 ⌨️ Tester en local

```bash
git fetch origin && git checkout <branche de la PR> && git pull
make docker_dev_up
make api2_test              # unit + integration (recharge SQL/fixtures/) = job CI tests-api2
make app3_test              # unit + nuxt + e2e
```

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | `make api2_test` | unit 48 + integration 50 tests verts (dont `PublicResultsCharacterizationTest`, `PublicCompetitionEndpointsTest`) | ☑ |
| 2 | `git log -p -- sources/api2/tests/Integration/__snapshots__` | le commit refactor ne touche pas les snapshots ; le commit fix ne fait que des suppressions | ☑ |
| 3 | `curl -sk https://kpi.localhost/api2/seasons` | `{"active":"…","seasons":[…]}` | ☑ |
| 4 | `curl -sk https://kpi.localhost/api2/competition/<saison>/<code>/stats/scorers?limit=5 \| grep -i matric` | aucune sortie (pas de licence) | ☑ |
| 5 | `curl -sk -o /dev/null -w '%{http_code}' https://kpi.localhost/api2/competition/2026/INCONNU` | `404` ; `…/competition/abcd/X` → `400` | ☑ |
| 6 | `https://kpi.localhost/api2/doc` | tag « 7. Site public » avec les nouveaux endpoints | ☑ |
| 7 | app2 `https://app.kpi.localhost` : un événement et un groupe (matchs, tableaux) | inchangé | ☑ |
| 8 | `make app3_test` | 144 tests verts (unit 69 dont kpi-layer, nuxt 61, e2e 14) ; tests nommés `CPL-*`, `CMP-*`, `EVT-*`, `GRP-*`, `AGG-*` | ☑ |
| 9 | `https://beta.kpi.localhost/competitions` | redirige vers la saison active ; menu « Compétitions et résultats » sans icône externe | ☑ |
| 10 | Une compétition CHPT, une CP, une MULTI : tous les onglets | contenu conforme ; onglets utilisables sans JavaScript (désactiver JS) | ☑ |
| 11 | `https://beta.kpi.localhost/events/<id>` et `/groups/<saison>/<code>` | matchs de toutes les compétitions, puces vers chaque compétition | ☑ |
| 12 | Clic sur une équipe / un match | équipe → `kpequipes.php` (legacy) ; match → app2 `/game/<id>` (nouvel onglet) | ☑ |
| 13 | Liens PDF (classement, liste des matchs, feuille de marque) | le PDF s'ouvre, **sans session** legacy (navigation privée) | ☑ |
| 14 | Accueil : carte d'un événement | ouvre `/events/<id>` (vue événement du site) | ☑ |
| 15 | Compétition terminée du tour final (préprod) | médailles 1-2-3 dans la liste et l'onglet Classement | ☑ |

### 2.3 ⌨️ 🌐 PR et CI

Jobs attendus : `tests-api2`, `phpstan-api2`, `lint-api2`, `smoke-api2` ; `lint-nuxt`, `build-nuxt`,
`tests-app3` ; `ci-summary` vert. ☑

### 2.4 🖥 Préprod (`/data/kpi_preprod`)

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | 🌐 « Deploy preprod » (PR touchant `sources/api2/`) | vert ; le wrapper fait composer/cache puis **`make api2_restart`** | ☑ |
| 2 | `make api2_logs_errors lines=50` | aucune erreur nouvelle | ☑ |
| 3 | `curl -s https://preprod.kayak-polo.info/api2/seasons` | JSON avec la saison active | ☑ |
| 4 | app2 préprod : un événement en cours ou récent | matchs et tableaux identiques à avant | ☑ |
| 5 | `make app3_generate_preprod` *(si non fait par le wrapper)* | build OK + redémarrage | ☑ |
| 6 | **Grille de parité** ([PAGE_COMPETITION § 7](../../specs/public/PAGE_COMPETITION.md)) sur une CHPT, une CP, une MULTI + un événement et un groupe ([PAGE_EVENT_GROUP](../../specs/public/PAGE_EVENT_GROUP.md) AGG-03) | mêmes matchs, scores, classements, stats que `kp*.php` | ☑ |
| 7 | Un jour de compétition : page Matchs ouverte | rafraîchissement toutes les 60 s (onglet réseau), arrêt quand l'onglet est masqué | ☑ |

**Non-régression préprod** : `kpclassements.php`, `kpmatchs.php` (legacy), app2, `/admin2`. ☑

### 2.5 Production

Comme le § 1.5 (`make release_tag`, « Deploy production »), puis :
- 🖥 `make api2_restart` si le wrapper ne l'a pas fait (worker FrankenPHP : sinon l'ancien code reste en mémoire) ; ☑
- `curl -s https://www.kayak-polo.info/api2/seasons` ; app2 prod sur un événement ; ☑
- grille de parité réduite (une compétition) sur `beta.kayak-polo.info`. ☑

### 2.6 Retour arrière

| Situation | Action |
|---|---|
| app2 régresse (matchs / tableaux) | Revert des commits refactor/fix api2 sur `main` (les tests de caractérisation restent) puis déploiement ; en prod, redéployer le tag précédent ([runbook § 4](../infrastructure/DEPLOYMENT_RUNBOOK.md)) |
| Page app3 en erreur | Repasser l'entrée de menu à `ready: false` (repli legacy) ou `stop app3` (§ 1.7) |

---

## Phase 3 — Transverse (calendrier, ICS, historique, équipes, clubs, recherche)

Specs : [API_PUBLIC_TRANSVERSE](../../specs/public/API_PUBLIC_TRANSVERSE.md) (`API3-*`),
[PAGE_CALENDAR](../../specs/public/PAGE_CALENDAR.md) (`CAL-*`), [PAGE_HISTORY](../../specs/public/PAGE_HISTORY.md) (`HIS-*`),
[PAGE_TEAM](../../specs/public/PAGE_TEAM.md) (`TEA-*`), [PAGE_CLUBS](../../specs/public/PAGE_CLUBS.md) (`CLB-*`),
[FEATURE_SEARCH](../../specs/public/FEATURE_SEARCH.md) (`SRC-*`).
Statut : ✅ specs **validées** le 09/10/2026 (décisions ci-dessous), ✅ **livrée en production**.

### 3.0 Décisions (prises le 09/10/2026)

| # | Question | Retenu | ☑ |
|---|---|---|---|
| 1 | Q-P3-1 moteur de recherche | SQL `LIKE`, sans moteur dédié (à revoir au-delà de 200 ms) | ☑ |
| 2 | Q-P3-2 e-mail des clubs | conservé (structure), en texte | ☑ |
| 3 | Q-P3-3 photo d'équipe | **couleurs et photo d'équipe maintenues** (comme `kpequipes.php`) jusqu'à l'étude RGPD | ☑ |
| 4 | Q-P3-4 vue du calendrier | agenda + grille mensuelle sur grand écran, sans FullCalendar | ☑ |
| 5 | Q-P3-5 fond de carte | Leaflet auto-hébergé, tuiles OSM chargées après un clic | ☑ |

### 3.1 Contenu (branche `claude/public_site_redesign_strategy`, commits relisibles séparément)

| Commit | Contenu | Impact hors beta |
|---|---|---|
| docs | décisions Q-P3, specs validées | aucun |
| feat(api2) | 11 endpoints publics (tag « 7. Site public ») : calendrier, ICS, historique, équipes, clubs, recherche ; fixtures SQL (clubs, comités, équipes, saison 2998) | **`/groups/{season}`** (app2) : sections calculées par un helper partagé, sortie identique ; **`trusted_proxies`** (X-Forwarded-For du réseau privé seulement) ; **`PUBLIC_SITE_URL`** ajouté aux 3 compose → `docker/` modifié |
| feat(app3) | pages Calendrier, Historique, Équipes, Clubs (carte Leaflet au clic), Recherche (en-tête + page) ; menus `ready: true` ; liens d'équipe internes ; abonnements ICS dans l'onglet Infos ; `leaflet` ajouté | aucun (beta) |

Écarts assumés par rapport au legacy (détaillés dans les specs) : historique **par groupe strict** (plus d'agrégation
`N…` / `CF…`) ; composition incluant les joueurs **sans statistique** ; club **sans équipe** jamais publié.

### 3.2 ⌨️ Tester en local

```bash
git fetch origin && git checkout claude/public_site_redesign_strategy && git pull
make docker_dev_up          # docker/ a changé : api2 reçoit PUBLIC_SITE_URL
make api2_test              # recharge SQL/fixtures (nouvelles tables kp_club, kp_cd, kp_cr, kp_equipe)
make app3_npm_ci            # nouvelle dépendance leaflet
make app3_test && make app3_lint
```

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | `make api2_test` | unit 66 + integration 74 (dont `PublicSiteEndpointsTest` 24, tests `API3-*`) | ☑ |
| 2 | `make app3_test` | 190 tests verts (unit 87, nuxt 85, e2e 18) ; tests nommés `CAL-*`, `HIS-*`, `TEA-*`, `CLB-*`, `SRC-*` | ☑ |
| 3 | `curl -sk 'https://kpi.localhost/api2/calendar?start=2026-06-01&end=2026-06-30' \| head -c 300` | JSON des journées publiées | ☑ |
| 4 | `curl -sk https://kpi.localhost/api2/competition/<saison>/<code>/calendar.ics` | `BEGIN:VCALENDAR`, un `VEVENT` par journée, aucune donnée personnelle | ☑ |
| 5 | `curl -sk https://kpi.localhost/api2/team/<numéro>/roster/<saison>/<code> \| grep -iE "matric\|sexe\|naiss"` | aucune sortie | ☑ |
| 6 | `curl -sk https://kpi.localhost/api2/club/<code d'un club sans équipe>` | `404` | ☑ |
| 7 | `https://beta.kpi.localhost/calendar` | mois courant, navigation mois précédent / suivant, flèches mois et année, filtres section (couleur par section) et groupe filtré par section (désactiver JS : fonctionnent) ; grille du mois à partir de 1024 px | ☑ |
| 8 | Une compétition → onglet Infos | « S'abonner au calendrier » (`webcal://`), « Télécharger (.ics) », « Ajouter à mon agenda » par journée | ☑ |
| 9 | `https://beta.kpi.localhost/history` | redirige vers le 1er groupe national ; podiums avec médailles, classement complet repliable | ☑ |
| 10 | `https://beta.kpi.localhost/teams?q=<nom>` puis une équipe | suggestions au clavier ; fiche : club, couleurs et photo d'équipe (si présentes), palmarès, composition (sélecteur) | ☑ |
| 11 | Une page de résultats : clic sur une équipe | ouvre `/teams/{n}?season=…&competition=…` (plus de `kpequipes.php`) | ☑ |
| 12 | `https://beta.kpi.localhost/clubs` puis « Carte » | aucune requête vers `tile.openstreetmap.org` avant le clic sur « Afficher la carte » (onglet réseau) | ☑ |
| 13 | Champ de recherche de l'en-tête | suggestions groupées après 2 caractères, Échap ferme ; Entrée → `/search?q=…` | ☑ |
| 14 | 31 recherches en moins d'une minute depuis une IP publique (préprod) | la 31e affiche « Trop de recherches… » ; en dev (IP privée) pas de limite | ☑ |

**Non-régression locale** : app2 (liste des groupes d'une saison, `/groups/{saison}`), `/admin2`, legacy. ☑

### 3.3 ⌨️ 🌐 PR et CI

Jobs attendus : `tests-api2`, `phpstan-api2`, `lint-api2` ; `lint-nuxt`, `build-nuxt`, `audit-npm`, `tests-app3` ;
`lint-docker`, `trivy-config` (compose modifiés) ; `ci-summary` vert. ☑

### 3.4 🖥 Préprod (`/data/kpi_preprod`)

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | 🌐 « Deploy preprod » | vert. Le diff touche `docker/` (compose) → **`docker_preprod_rebuild`** : courte coupure de toute la préprod | ☑ |
| 2 | `docker exec kpi_preprod_api2 printenv PUBLIC_SITE_URL` | `https://beta.preprod.kayak-polo.info` | ☑ |
| 3 | `make app3_generate_preprod` *(si le wrapper 📦 n'est pas encore à jour, § 1.3)* | build OK + redémarrage | ☑ |
| 4 | Abonnement ICS d'une compétition dans Google Agenda, Apple Calendrier, Thunderbird | journées en « toute la journée », lien vers la page de la compétition sur `beta.preprod…` | ☑ |
| 4b | Onglet Infos : « Copier le lien d'abonnement » puis tutoriel « Comment s'abonner ? » | lien copié ; étapes Google / Outlook / Apple | ☑ |
| 4c | `https://beta.kpi.localhost/events` puis un événement | menu « Événements » ; bandeau marine « Événement », panneau « n journées sur total », bouton rouge « Suivre en direct », onglet Infos en premier, vainqueurs en gras dans Matchs | ☑ |
| 5 | Grille de parité avec `kpcalendrier.php`, `kphistorique.php`, `kpequipes.php`, `kpclubs.php` | mêmes journées, palmarès, compositions, clubs (aux écarts assumés du § 3.1 près) | ☑ |
| 6 | Recherche depuis un poste extérieur : 31 requêtes / minute | 429 à la 31e (preuve que l'IP du visiteur traverse Traefik → app3 → api2) | ☑ |

**Non-régression préprod** : app2 (événements, groupes), `/admin2`, legacy `kp*.php`. ☑

### 3.5 Production

Comme le § 1.5 (`make release_tag`, « Deploy production » — rebuild de la stack car `docker/` change), puis
`docker exec kpi_api2 printenv PUBLIC_SITE_URL` → `https://beta.kayak-polo.info` ; parité réduite sur
`beta.kayak-polo.info` (un mois du calendrier, un palmarès, une équipe, un club). ☑

### 3.6 Retour arrière

| Situation | Action |
|---|---|
| Une page phase 3 en erreur | Repasser son entrée de menu à `ready: false` (repli legacy) ; `teamLink` peut revenir au legacy de la même façon |
| Limite de débit trop stricte / IP mal relayée | Retirer temporairement `trusted_proxies` n'est pas la solution (limite globale) : augmenter `SearchThrottle::LIMIT` |
| Problème hors app3 lié à la release | Procédure standard du [runbook § 4](../infrastructure/DEPLOYMENT_RUNBOOK.md) |

## Phase 4 — Éditorial (4a) et formulaires (4b)

Specs : [FEATURE_CMS](../../specs/public/FEATURE_CMS.md) (`CMS-*`), [PAGE_NEWS](../../specs/public/PAGE_NEWS.md)
(`NEWS-*`), [PAGE_CONTENT](../../specs/public/PAGE_CONTENT.md) (`CNT-*`), [FEATURE_FORMS](../../specs/public/FEATURE_FORMS.md)
(`FRM-*`), écrans app4 [PAGE_CMS](../../specs/PAGE_CMS.md) (`ADM-CMS-*`). Statut : ✅ specs **validées** le 11/10/2026
(retours des 13 et 14/10 intégrés), ✅ **livrée en production** et validée le 17/10/2026 (PR #346). 4a et 4b sont
parties dans la même release (même schéma, même rubrique app4).

### 4.0 Décisions (prises le 11/10/2026)

| # | Question | Retenu | ☑ |
|---|---|---|---|
| 1 | Q-P4-1 droit d'édition | capacité **Rédacteur** (case dans la fiche utilisateur d'app4) + profils 1–2 | ☑ |
| 2 | Q-P4-2 éditeur | **TipTap** (`UEditor` de Nuxt UI) | ☑ |
| 3 | Q-P4-3 auteur | **signature libre** par article (défaut « La CNA Kayak-Polo »), aucun compte exposé | ☑ |
| 4 | Q-P4-4 pages reprises | 2849, 2711, 2286, 2270, 2267, 1881, 1723, 1591, 1581, 1480, 1049, 987 publiées ; 313 et 1579 en **brouillon** | ☑ |
| 5 | Q-P4-5 médias repris | sans réponse → défaut retenu : **seuls les médias des contenus repris** (albums « Articles » / « Pages ») | ☑ |
| 6 | Catégories (à la place des étiquettes) | 4 catégories fixes, filtre `?category=` sur `/news` | ☑ |
| 7 | Q-P4-6 à 9 formulaires | profils 1–2 + rédacteurs ; pas de captcha ; Ninja Forms **19** repris non publié ; HelloAsso = simple lien | ☑ |

### 4.1 Contenu (branche `claude/public_site_redesign_strategy`, commits relisibles séparément)

| Commit | Contenu | Impact hors beta |
|---|---|---|
| docs | specs validées, `PAGE_CMS.md`, droits § Éditorial | aucun |
| feat(api2) | CMS public et admin, médiathèque (WebP), formulaires, purge RGPD, import WordPress ; migration `SQL/migrations/2026-10-11_public_site_cms_forms.sql` | **schéma** : nouvelles tables `kp_cms_*`, `kp_form*`, `kp_mail_log`, `kp_user_capability` (aucune table existante modifiée) ; recherche globale : catégories `news` et `pages` |
| feat(app4) | rubrique **Admin › Éditorial** (articles, pages, médias, menu, accueil, redirections, formulaires) ; case « Rédacteur du site public » | **app4** : nouvelle rubrique, fenêtre utilisateur ; dépendances `@tiptap/extension-table`, `@tiptap/extension-youtube` |
| feat(app3) | `/news`, `/news/{slug}`, pages `/{slug}`, menu « Le kayak-polo », accueil éditorial, `/forms/{slug}` (+ liste publique), contenus liés, `/rss.xml`, `/sitemap.xml`, purge, anciens permaliens | aucun (beta) |
| chore(docker) | GD `--with-webp` (`Dockerfile.api2`), montage `HOST_MEDIA_PATH/content` → `/var/www/html/media/content`, `APP3_PURGE_TOKEN`, `WORDPRESS_DATABASE_URL`, médias WordPress montés en lecture seule dans api2 (`WORDPRESS_UPLOADS_DIR`) | **rebuild** d'api2 et redémarrage de la stack |
| retours du 13/10 | événement d'un seul groupe (panneau masqué, ICS `/event/{id}/calendar.ics`, calendrier → événement) ; terrains : icône de statut, phase des coupes ; menu éditorial sur 3 niveaux ; reprise : catégories, médias rangés dans les albums « Articles » / « Pages », WordPress sous `/wordpress` | api2 : champs **ajoutés** (`group`, `single_group`), nouvel endpoint ICS ; aucun changement legacy ni app2 |
| retours du 17/10 | reprise : la 1re image du corps d'un article devient son image de une et sort du corps (FR et EN), repli sur l'image mise en avant WordPress (CMS-15) ; relancer l'import réel pour l'appliquer aux articles déjà repris | aucun (commande d'import seulement) |

### 4.2 ⌨️ Tester en local

```bash
git fetch origin && git checkout claude/public_site_redesign_strategy && git pull
# docker/.env : APP3_PURGE_TOKEN=$(openssl rand -hex 32) ; WORDPRESS_DATABASE_URL=mysql://…@kpi_dbwp:3306/<base wp>
make docker_dev_rebuild     # Dockerfile.api2 (WebP) et compose ont changé
make db_migrate file=SQL/migrations/2026-10-11_public_site_cms_forms.sql
make api2_test              # recharge les fixtures (schéma + migration + données)
make app4_npm_install && make app4_bash   # puis `npm test` (utils de la rubrique Éditorial)
make app3_test && make app3_lint
```

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | `make api2_test` | unit 126 + integration 132 (tests `CMS-*`, `FRM-*`) | ☑ |
| 2 | `make app3_test` | 322 tests verts (unit 144, nuxt 149, e2e 29) ; tests nommés `NEWS-*`, `CNT-*`, `FRM-*`, `CMS-*` | ☑ |
| 3 | `docker exec kpi_api2 php -r 'var_dump(gd_info()["WebP Support"]);'` | `bool(true)` | ☑ |
| 4 | Admin › Utilisateurs : cocher « Rédacteur du site public » sur un profil 8 | l'utilisateur voit Admin › Éditorial (sans Menu / Accueil / Redirections) | ☑ |
| 5 | Admin › Éditorial › Médias : envoyer une photo de téléphone | variantes WebP créées dans `HOST_MEDIA_PATH/content/AAAA/MM/` ; EXIF absent (`exiftool`) ; SVG refusé | ☑ |
| 6 | Créer un article (catégorie, image, tableau, vidéo YouTube), « Prévisualiser » | ouvre `beta.kpi.localhost/news/{slug}?preview=…` ; publier sans catégorie → refusé | ☑ |
| 7 | Publier, puis `https://beta.kpi.localhost/news` | l'article apparaît **tout de suite** (purge) ; filtre catégorie, pagination sans JS | ☑ |
| 8 | L'article : vidéo, images, partage | aucune requête vers YouTube avant le clic ; visionneuse au clic (flèches, Échap) ; « Partager » | ☑ |
| 9 | Créer une page « le-kayak-polo » + enfant, les mettre au menu (Admin › Éditorial › Menu) | entrée « Le kayak-polo » entre Équipes et clubs et En direct ; `/arbitrage` → 301 vers `/le-kayak-polo/arbitrage` | ☑ |
| 10 | Admin › Éditorial › Accueil : bandeau « important », à la une, partenaires | ordre et bandeau sur `beta.kpi.localhost/` | ☑ |
| 11 | `docker exec kpi_api2 ls /var/wordpress-uploads` puis `docker exec kpi_api2 php bin/console app:import-wordpress --dry-run --report=var/import.md` | années des médias WordPress listées ; rapport sans écriture : articles, 14 pages (313 et 1579 en brouillon), médias, catégories WordPress sans équivalent, shortcodes non convertis | ☑ |
| 12 | Import réel (même commande sans `--dry-run` ; pages, brouillons et formulaire 19 par défaut ; `--uploads-dir` si `wp-content/uploads` est monté), relancé une 2e fois | contenus repris avec leurs catégories ; aucun `wp-content` dans les corps ; médias dans les albums « Articles » et « Pages » de la médiathèque ; 2e passage sans doublon ; formulaire 19 en brouillon | ☑ |
| 13 | Créer un formulaire rattaché à un événement, ouvert, capacité 1, liste d'attente, lien de paiement | proposé sur la page de l'événement ; 2e inscription → « en attente » ; e-mails dans Mailpit | ☑ |
| 14 | Le formulaire **JavaScript désactivé** : envoi vide puis correct | erreurs rendues par le serveur avec récapitulatif ; confirmation + lien de paiement | ☑ |
| 15 | Admin : confirmer l'inscription en attente, exporter CSV / Excel | e-mail « confirmée » ; une ligne par inscription | ☑ |
| 16 | `docker exec kpi_api2 php bin/console app:forms:purge` | inscriptions échues supprimées, nombre d'inscrits conservé (`archived_entries`) | ☑ |

**Non-régression locale** : app4 (utilisateurs, opérations images), app2, `/admin2`, legacy, recherche globale. ☑

### 4.3 ⌨️ 🌐 PR et CI

Jobs attendus : `tests-api2` (migration chargée entre `schema.sql` et `data.sql`), `phpstan-api2`, `lint-api2` ;
`lint-nuxt`, `build-nuxt`, `audit-npm`, `tests-app3`, tests unitaires app4 ; `lint-docker`, `trivy-config` ; `ci-summary` vert. ☑

### 4.4 📦 🌍 Prérequis serveur (préprod puis prod)

| # | Action | ☑ |
|---|---|---|
| 1 | `docker/.env` : `APP3_PURGE_TOKEN` (`openssl rand -hex 32`, différent par environnement) et `WORDPRESS_DATABASE_URL` (base WordPress de l'environnement, lecture seule) | ☑ |
| 2 | `mkdir -p "$HOST_MEDIA_PATH/content"` (créé aussi par `make media_init`), propriétaire = `USER_ID` du conteneur api2 | ☑ |
| 3 | Cron quotidien de purge RGPD : `15 3 * * * docker exec <APPLICATION_NAME>_api2 php bin/console app:forms:purge >> /var/log/kpi/cron_forms_purge.log 2>&1` ([CRON_DOCUMENTATION](../infrastructure/CRON_DOCUMENTATION.md) § 3) | ☑ |
| 4 | Envoi d'e-mails d'api2 opérationnel (`MAILER_DSN`, msmtp) : « mot de passe oublié » d'app4 reçu | ☑ |

### 4.5 🖥 Préprod (`/data/kpi_preprod`)

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | 🌐 « Deploy preprod » | vert ; `docker/` change → **`docker_preprod_rebuild`** (api2 reconstruit avec WebP) | ☑ |
| 2 | `make db_migrate file=SQL/migrations/2026-10-11_public_site_cms_forms.sql` | tables créées, 4 catégories et 4 blocs d'accueil ; relançable sans erreur | ☑ |
| 3 | `make app4_generate_preprod` puis `make app3_generate_preprod` | rubrique Éditorial visible ; `beta.preprod…/news` répond | ☑ |
| 4 | `docker exec kpi_preprod_api2 printenv APP3_INTERNAL_URL APP3_PURGE_TOKEN` et `docker exec kpi_preprod_app3 printenv NUXT_APP3_PURGE_TOKEN` | même secret des deux côtés | ☑ |
| 5 | Import WordPress `--dry-run` puis réel ; relire le rapport (shortcodes, liens cassés, médias introuvables) | contenus et médias repris ; redirections créées | ☑ |
| 6 | Tests 4–10 et 13–15 du § 4.2 sur `beta.preprod.kayak-polo.info` | idem | ☑ |
| 7 | Inscription depuis un poste extérieur : 6 envois en 10 min | 429 au 6e (IP relayée app3 → api2) | ☑ |

**Non-régression préprod** : app4 (utilisateurs, images), app2, legacy, WordPress inchangé. ☑

### 4.6 Production

Comme le § 1.5 (`make release_tag`, « Deploy production » — rebuild car `docker/` change), puis § 4.4,
`make db_migrate file=…`, `make app4_generate_prod`, `make app3_generate_production`, import WordPress (dry-run, puis
réel) ; vérifier `beta.kayak-polo.info/news`, une page, le menu, un formulaire de test (puis le supprimer). ☑

### 4.7 Retour arrière

| Situation | Action |
|---|---|
| Une page éditoriale ou les actualités en erreur | Repasser `news` à `ready: false` dans `app/utils/navigation.ts` (repli legacy) ; vider le menu éditorial (entrée masquée) |
| Purge sans effet | Vérifier les deux secrets (§ 4.5 n° 4) ; à défaut le cache expire seul en 60 s |
| Import incorrect | Relancer l'import (idempotent) ; supprimer les contenus depuis l'app4 ; les tables sont indépendantes du legacy |
| Problème hors app3 lié à la release | Procédure standard du [runbook § 4](../infrastructure/DEPLOYMENT_RUNBOOK.md) ; les nouvelles tables peuvent rester en place |

## Fonction transverse — Médailles de match

Checklist dédiée (touche api2, app3, app2 et app4), close le 14/11/2026 : [MATCH_MEDALS_ROLLOUT_CHECKLIST.md](../archive/features/MATCH_MEDALS_ROLLOUT_CHECKLIST.md).

## Phase 5 — Bascule de `www`

**Date** : lundi 7 décembre 2026 (pas de compétition le week-end précédent). Branche : `claude/phase5-bascule-www` ·
Spec : [SITE_REDIRECTS.md](../../specs/public/SITE_REDIRECTS.md) (routage § 3, table § 5, critères RDR-01 à RDR-22).

**Principe** : la PR change le routage Traefik de `docker/compose.prod.yaml`. **La release prod qui la contient EST la
bascule** : ne pas la déployer avant le jour J. Une autre release prod d'ici là se fait depuis un tag antérieur à la fusion.
`beta.*` est redirigé (301/308) vers le site, chemin et requête conservés (RDR-22, décision du 07/12/2026, qui remplace
« pas de maintien » du 20/11).

**Décisions du 05/12/2026** : P1 (scoring publié aux profils 1 à 6 et 9) et Q-R8 validés ; relecture du contenu WordPress
(C4) faite ; `/admin/`, `Login.php` et `AdminChoice.php` **restent sur Apache** jusqu'à la phase 6 (quatre PDF d'app4 passent
encore par `admin/Feuille*.php`, et l'admin legacy reste un recours), retirés du menu d'app4.

### 5.1 ⌨️ Tester en local (dev : app3 reste sur `beta.kpi.localhost`, le middleware répond sur tous les hôtes)

```bash
git fetch origin && git checkout claude/phase5-bascule-www && git pull
make app4_dev_restart        # menu KPI renommé ; ajouter PUBLIC_SITE_URL=https://beta.kpi.localhost à sources/app4/.env
make app3_test               # unit + nuxt + e2e
```

| # | Commande / action | Résultat attendu | ☐ |
|---|---|---|---|
| 1 | `make app3_test` | tous verts, dont `legacy-paths.spec.ts` (90 cas RDR) et les RDR de `platform.spec.ts` | ☐ |
| 2 | `curl -skI 'https://beta.kpi.localhost/kpclassement.php?lang=en&Saison=2025&Compet=N1H&Css=' \| grep -iE '^HTTP\|^location'` | `301`, `location: /en/competitions/2025/N1H/ranking` | ☐ |
| 3 | `curl -skI https://beta.kpi.localhost/kpmatchs.php?Compet=N1H \| grep -i location` | `/competitions/<saison active>/N1H/games` | ☐ |
| 4 | `curl -skI -H 'Sec-Fetch-Dest: iframe' 'https://beta.kpi.localhost/kpdetails.php?Saison=2025&Compet=ECM&Css=' \| grep -i location` | `/frame_details.php?Saison=2025&Compet=ECM&Css=` | ☐ |
| 5 | Navigateur : `https://beta.kpi.localhost/feuillemarque.php` | « Page supprimée » dans le gabarit du site, statut 410 | ☐ |
| 6 | Pied de page du site, page 404 | plus de lien « Site actuel » | ☐ |
| 7 | app4 : menu **KPI** | deux entrées : « Site public kayak-polo.info », « Application résultats en direct » ; plus de « KPI Public » ni « KPI Admin 1 (legacy) » | ☐ |

### 5.2 🌐 PR et CI

Jobs attendus : `lint-nuxt`, `build-nuxt`, `tests-app3` (unit, nuxt, e2e), tests unitaires app4, `lint-docker`, `trivy-config`,
`ci-summary` vert. **Fusionner samedi ou dimanche** : la préprod se déploie seule ; la prod ne bouge pas (déploiement manuel).

### 5.3 🖥 Préprod (`/data/kpi_preprod`, hôte unique `preprod.kayak-polo.info`)

« Deploy preprod » part à la fusion (`docker/` change : conteneurs recréés avec les nouveaux labels). Si app3 n'a pas été
reconstruit par le déploiement : `make app3_generate_preprod` puis `make app4_generate_preprod`.

| # | Commande / action | Résultat attendu | ☐ |
|---|---|---|---|
| 1 | `docker inspect kpi_preprod_app3 --format '{{index .Config.Labels "traefik.http.routers.app3_preprod.rule"}}'` | ``Host(`preprod.kayak-polo.info`) && !PathPrefix(`/api2`) && !PathPrefix(`/admin2`)`` | ☐ |
| 2 | Navigateur : `https://preprod.kayak-polo.info/` | accueil du **nouveau** site (bandeau bêta conservé en préprod, jamais indexée) | ☐ |
| 3 | `curl -sI 'https://preprod.kayak-polo.info/kpmatchs.php?Saison=2025&Compet=N1H' \| grep -iE '^HTTP\|^location'` | `301` → `/competitions/2025/N1H/games` | ☐ |
| 4 | `curl -sI https://preprod.kayak-polo.info/frame_matchs.php \| grep -i '^server'` | `Apache` (RDR-17) | ☐ |
| 5 | `curl -sI https://preprod.kayak-polo.info/PdfListeMatchs.php \| grep -i '^server'` ; idem `/kpqr.php`, `/img/KPI.png`, `/admin/` | `Apache` | ☐ |
| 6 | `curl -sI https://preprod.kayak-polo.info/img/brand/ffck.png \| grep -i '^server'` ; idem `/fonts/raleway/raleway-latin-wght-normal.woff2` | **pas** Apache (servis par app3) ; logo FFCK et police visibles sur le site | ☐ |
| 7 | `curl -sI https://preprod.kayak-polo.info/tv.php \| head -1` | `410` (RDR-20) | ☐ |
| 8 | `curl -s https://preprod.kayak-polo.info/api2/seasons` ; `https://preprod.kayak-polo.info/admin2/` | api2 répond ; app4 s'ouvre | ☐ |
| 9 | app4 › Éditorial : « Prévisualiser » un article | ouvre `https://preprod.kayak-polo.info/news/…?preview=…` (plus `beta.`) | ☐ |
| 10 | Un PDF avec QR code (api2) | le QR mène à `https://preprod.kayak-polo.info/…` | ☐ |
| 11 | **Parité RDR-16** : rejouer les 200 URL les plus demandées en prod (commande 5 de SITE_REDIRECTS.md § 11.1, sur le VPS de prod), voir ci-dessous | aucun `5xx`, aucune boucle ; `404` et `410` relus un par un | ☐ |
| 12 | `curl -sI 'https://beta.preprod.kayak-polo.info/competitions?x=1' \| grep -iE '^HTTP\|^location'` | `301` ou `308` → `https://preprod.kayak-polo.info/competitions?x=1` (RDR-22) | ☑ |

```bash
# 11. Parité : les 200 chemins legacy et WordPress les plus fréquents, rejoués sur la préprod (lecture seule)
awk '{print $2}' /tmp/legacy-top200.txt | while read -r path; do
  curl -s -o /dev/null -L --max-redirs 4 -w "%{http_code} %{num_redirects} $path\n" "https://preprod.kayak-polo.info$path"
done | tee /tmp/parite-preprod.txt | awk '{print $1}' | sort | uniq -c
grep -vE '^200 ' /tmp/parite-preprod.txt     # à relire : 404 = règle manquante ? 410 = voulu ?
```

**Non-régression préprod** : app4 (connexion, matchs, scoring, Éditorial), app2 (`app.preprod…`, appels `/api` et `/api2`),
PDF publics et admin, `frame_*.php`. ☐

### 5.4 Prérequis prod (samedi–dimanche)

| # | Action | ☐ |
|---|---|---|
| 1 | 🖥 `grep PUBLIC_SITE_URL /data/kpi/sources/app4/.env` : **absent** ou `https://www.kayak-polo.info` (sinon le menu d'app4 garde `beta.`) | ☐ |
| 2 | 📦 `vps-manager` : ajouter `https://www.kayak-polo.info/healthz` aux `SMOKE_URLS_PROD` (et `https://preprod.kayak-polo.info/healthz` aux `SMOKE_URLS_PREPROD`) ; retirer toute URL `beta.*` | ☐ |
| 3 | 🌐 Search Console : propriété de domaine `kayak-polo.info` vérifiée ; exporter Performances (pages, requêtes, 12 derniers mois) — référence avant/après | ☐ |
| 4 | 📊 Matomo M1 et M3 (ci-dessous) **avant** la bascule | ☐ |
| 5 | Aucune autre release prod en attente ; sinon la déployer dimanche depuis un tag antérieur à la fusion de cette PR | ☐ |

### 5.5 🖥 Production, lundi 7/12 (le matin : on a la journée pour surveiller)

```bash
git fetch origin && git checkout main && git pull
make release_tag version=X.Y.Z      # ⌨️ ; puis 🌐 « Deploy production », ref = vX.Y.Z, approuver
```

Puis sur le VPS (`/data/kpi`), si le déploiement ne l'a pas fait : `make app3_generate_production` et `make app4_generate_prod`.

| # | Commande / action | Résultat attendu | ☐ |
|---|---|---|---|
| 1 | `docker inspect kpi_app3 --format '{{index .Config.Labels "traefik.http.routers.app3.rule"}}'` et `docker exec kpi_app3 printenv NUXT_PUBLIC_BETA` | règle sur `www` ; `false` | ☐ |
| 2 | Navigateur : `https://www.kayak-polo.info/` | nouveau site, **sans** bandeau bêta | ☐ |
| 3 | `curl -sI https://kayak-polo.info/kpclassements.php \| grep -iE '^HTTP\|^location'` | `301` → `https://www.kayak-polo.info/kpclassements.php` (RDR-15), puis 301 vers app3 | ☐ |
| 4 | `curl -sI http://kayak-polo.info/ \| grep -iE '^HTTP\|^location'` | redirection HTTPS, puis `www` | ☐ |
| 5 | `curl -sI 'https://www.kayak-polo.info/kpmatchs.php?lang=en&Saison=2018&Group=CM&Compet=*&Round=&Css=welland2018&navGroup=1' \| grep -i location` | `/frame_matchs.php?…` (iframe de paddleworldwide.com, RDR-09) | ☐ |
| 6 | `curl -s https://www.kayak-polo.info/robots.txt` ; `curl -sI https://www.kayak-polo.info/ \| grep -i x-robots` | `Allow: /` + `Sitemap: https://www.kayak-polo.info/sitemap.xml` ; **aucun** `X-Robots-Tag` | ☐ |
| 7 | `curl -sI https://kayak-polo.info/api2/seasons \| head -1` ; `curl -sI https://kayak-polo.info/api/ \| head -1` | réponses directes, **sans** redirection (app2 les appelle en cross-origin) | ☐ |
| 8 | Tests 4 à 10 du § 5.3 sur `www.kayak-polo.info` | idem | ☐ |
| 9 | `curl -sI 'https://beta.kayak-polo.info/competitions?x=1' \| grep -iE '^HTTP\|^location'` | `301` ou `308` → `https://www.kayak-polo.info/competitions?x=1` (RDR-22) | ☑ |
| 10 | 🌐 Search Console : soumettre `https://www.kayak-polo.info/sitemap.xml` ; inspecter 10 anciennes URL (`kpclassement.php`, `kpmatchs.php`, un permalien, `/?p=ID`…) et demander l'indexation de leur cible | ☐ |
| 11 | 📊 Matomo M2 (annotation) | ☐ |
| 12 | Journal Traefik de la journée : proportion 301 / 404 / 5xx sur `www` | pic de 5xx = retour arrière | ☐ |
| 13 | Publier la brève Facebook « Le site change d'habit » (chantier 3, `DOC/communication/phase0-bascule-europe/TEXTES.md`) | ☐ |

**Retour arrière** (aucune donnée touchée) : 🌐 « Deploy production » avec `ref` = le tag précédent (labels Traefik,
`NUXT_PUBLIC_BETA` et `PUBLIC_SITE_URL` reviennent à l'état `beta.*`), puis `make app3_generate_production`. En urgence sur le
VPS : `git checkout <tag précédent> -- docker/compose.prod.yaml && docker compose -f docker/compose.prod.yaml up -d kpi app3 api2`.

### 5.6 Après la bascule

| Quand | Action | ☐ |
|---|---|---|
| J+1 à J+7, chaque jour | Matomo › Titres de pages › `404` : top 20 ; toute URL > 5 visites/jour reçoit une règle **avec test** (RDR-14) | ☐ |
| Chaque semaine, 8 semaines | Search Console › Pages (404, « Page avec redirection ») ; compteur `hits` de `kp_cms_redirect` | ☐ |
| Semaine 1 | Ajouter au sitemap les pages de données stables (SITE_REDIRECTS.md § 8) | ☐ |
| Avant la phase 7 | Prévenir les sites qui intègrent nos pages en iframe (chantier 4 du suivi) | ☐ |
| S+8 | Bilan (SITE_REDIRECTS.md § 9) ; puis archiver cette checklist | ☐ |

**Matomo** (en service depuis la beta, mise en service close :
[MATOMO_ROLLOUT_CHECKLIST.md](../archive/infrastructure/MATOMO_ROLLOUT_CHECKLIST.md)) — 📊 `https://matomo.kayak-polo.info` :

| # | Action | Détail | ☐ |
|---|---|---|---|
| M1 | 📊 URL du site app3 (site **8**, « KPI Site public ») | Ajouter `https://www.kayak-polo.info` et `https://kayak-polo.info` | ☐ |
| M2 | 📊 Annotations | « Bascule www → nouveau site » à la date de la bascule, sur le site 1 et sur le site 8 | ☐ |
| M3 | 📊 Suivi des 404 | Comportement › Titres de pages › ligne `404` : les anciennes URL fréquentes sans redirection sont à ajouter aux 301 | ☐ |
| M4 | 📊 Tableau de bord comparatif | Tous les sites : visites, actions, durée moyenne, avant/après, sites 1 + 8 | ☐ |
| M5 | Phase 6 | Après retrait du legacy public et de WordPress, le site 1 ne reçoit plus rien : le garder pour l'historique | ☐ |

## Phase 6 — Décommissionnement

*À compléter.* Prévoir : arrêt de `dbwp` après archive, suppression des `kp*.php`, adoption de `kpi-layer` par app2/app4.

## Phase 7 — Écrans / embeds

*À compléter.*
