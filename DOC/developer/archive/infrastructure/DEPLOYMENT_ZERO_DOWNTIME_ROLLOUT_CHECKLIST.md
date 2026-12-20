# Déploiement sans coupure — checklist de mise en service

**Créée le** : 20 décembre 2026 — lot **L1** (bascule sans coupure). **✅ Close le 20 décembre 2026** : L1 en prod
(v3.0.6, puis #517) ; déploiement préprod en 31 s et prod en 36 s (7 à 10 min avant). Lots L2 et L3 : checklist à
écrire au début de leur implémentation.
**Spec** : [DEPLOYMENT_ZERO_DOWNTIME.md](../../../specs/DEPLOYMENT_ZERO_DOWNTIME.md) ·
**Étude** : [DEPLOYMENT_DOWNTIME_STUDY.md](../../in-progress/DEPLOYMENT_DOWNTIME_STUDY.md) ·
**Runbook** : [DEPLOYMENT_RUNBOOK.md](../../infrastructure/DEPLOYMENT_RUNBOOK.md)

> **Convention** (comme le runbook) : ⌨️ poste de dev · 🖥 VPS (SSH, en tant que `laurent` sauf mention) ·
> 🌐 interface GitHub · 📦 dépôt `vps-manager`.

**Pourquoi cet ordre** : le script de déploiement (`/data/vps-manager/deploy-wrapper.sh`) est **commun** à la
préprod et à la prod. Le nouveau script exige `scripts/deploy/release.sh` dans le code KPI déployé, alors que
l'ancien script sait déjà utiliser le nouveau code KPI (ses cibles `make app*_generate_<env>` passent désormais par
une bascule). On déploie donc **d'abord le code KPI** (ancien script), **puis** le nouveau script.

---

## L1.0 — Mesure de référence (avant tout changement)

| # | Où | Commande / action | Résultat attendu | ☐ |
|---|---|---|---|---|
| 1 | ⌨️ | **Avant** le merge de la PR KPI. La sonde tourne sur le poste et ne dépend pas de ce qui est déployé, mais elle n'existe pas encore sur `main` : la lancer depuis la branche de la PR, sans changer de branche : `git fetch origin && bash <(git show origin/feat/deploy-zero-downtime-l1:scripts/deploy/downtime-probe.sh) 900 https://preprod.kayak-polo.info/healthz https://preprod.kayak-polo.info/admin2/ https://app.preprod.kayak-polo.info/ https://preprod.kayak-polo.info/api2/doc https://preprod.kayak-polo.info/admin/` (après le merge : `make downtime_probe duration=900 urls="…"`) | « Sonde lancée pour 900 s… » | ☑ |
| 2 | 🌐 | Juste après : Actions → « Deploy preprod » → Run workflow, branche `main`. Même SHA que celui déjà en place → diff vide → **rebuild complet** : c'est le pire cas | Run vert en ~7-10 min | ☑ |
| 3 | ⌨️ | Ctrl-C sur la sonde quand le run est vert ; noter le bilan ici : | Coupure de plusieurs dizaines de secondes à plusieurs minutes par URL (référence) | ☑ |

**Bilan de référence** (preprod, 2026-12-20, 13:21 → 13:36, rebuild complet ; un premier run a échoué sur un
timeout SSH sans rien couper, le second a réussi). Réussite = 2xx ou 3xx ; `404×244` = 244 réponses 404.

```
URL                 Échecs     Coupure principale                        Coupure secondaire
/healthz (app3)     273 / 828  13:25:59 → 13:30:25 (4 min 27 s)          13:33:23 → 13:33:50 (28 s) : 404×27
                               502×1 000×1 404×244
/admin2/            219 / 831  13:25:59 → 13:29:52 (3 min 54 s)          13:32:11 → 13:32:12 (2 s) : 500×2
                               502×1 000×1 404×215
app.                218 / 826  13:25:59 → 13:29:53 (3 min 55 s)          13:31:02 → 13:31:03 (2 s) : 500×2
                               502×1 000×1 404×214
/api2/doc           246 / 792  13:25:59 → 13:30:29 (4 min 31 s)          —
                               502×1 000×2 404×243
/admin/             220 / 828  ≈ 13:26 → 13:30 (≈ 4 min 30 s)            —
                               502×1 404×219 (le reste : 302 = réussite)
```

Lecture : la coupure principale (404 de Traefik sur **toutes** les URL = aucun conteneur en marche) est l'arrêt de
la stack avant la reconstruction, que le lot L1 supprime. Les coupures secondaires viennent des builds Nuxt faits
dans le dossier servi (500) et du redémarrage d'app3 (404), traités aussi par L1.

---

## L1.1 — Code KPI (avec l'ancien script de déploiement)

| # | Où | Commande / action | Résultat attendu | ☐ |
|---|---|---|---|---|
| 1 | ⌨️ | `make ci_scripts_test` | `# fail 0` (dont les 12 tests de `scripts/deploy/release.test.mjs`) | ☑ |
| 2 | ⌨️ | Pousser la branche `feat/deploy-zero-downtime-l1` du dépôt KPI, ouvrir la PR (`make pr_create`), `make pr_checks` | CI verte, job `tests-ci-scripts` compris | ☑ |
| 3 | ⌨️ | `make pr_merge` | Merge sur `main` → « Deploy preprod » démarre seul | ☑ |
| 4 | 🌐 | Suivre le run « Deploy preprod » | Vert. `docker/` a changé : ligne « Stack Docker … » ; apps reconstruites | ☑ |
| 5 | 🖥 | `ls -l /data/kpi_preprod/sources/app2/.output /data/kpi_preprod/sources/app4/.output /data/kpi_preprod/sources/app3/.output` | Trois **liens** `.output -> .releases/<id>` | ☑ |
| 6 | 🖥 | `cd /data/kpi_preprod && make release_list app=app2` (idem `app4`, `app3`) | « active : <id> » puis la liste : l'`<id>` actif + une version `…-initial` (l'ancien `.output`) | ☑ |
| 7 | 🖥 | `docker inspect kpi_preprod_app3 --format '{{range .Mounts}}{{.Source}} -> {{.Destination}}{{"\n"}}{{end}}'` | `…/sources/app3 -> /srv/app3` | ☑ |
| 8 | 🌐 | Navigateur : `https://preprod.kayak-polo.info/`, `/admin2/`, `https://app.preprod.kayak-polo.info/` | Les trois s'affichent normalement ; dans admin2, version affichée = celle du merge | ☑ |

> En cas d'échec à l'étape 4, le rollback automatique de l'ancien script s'applique (il reconstruit avec les
> anciennes cibles). Ne pas continuer : relever le log (§ 2 du runbook) et corriger.


**Bilan L1.1** (preprod, 2026-12-20, 14:24 → 14:29, merge de #512 : `docker/` et les trois apps reconstruits, ancien
wrapper). Connexion SSH du premier coup (nouveau `ssh-deploy.sh`).

```
URL                 Échecs     Coupures
/healthz (app3)      57 / 245  14:25:18 → 14:25:48 (31 s) : 404×29     recréation du conteneur (compose modifié)
                               14:28:21 → 14:28:51 (31 s) : 502×1 404×27   make app3_restart
/admin2/              0 / 248  aucune (référence : 3 min 54 s)
app.                  0 / 245  aucune (référence : 3 min 55 s)
/api2/doc             0 / 229  aucune (référence : 4 min 31 s)
/admin/               0 / 247  aucune (référence : ≈ 4 min 30 s)
```

Lecture : DPL-01 tenu. Les ~30 s d'app3 viennent du healthcheck : Traefik n'envoie rien à un conteneur pas encore
« healthy », et le premier contrôle n'avait lieu qu'au bout de `interval: 30s`. Corrigé par `start_interval: 1s`
(branche `fix/app3-healthcheck-start-interval`) ; DPL-02 se mesure en L1.3.
---

## L1.2 — Nouveau script de déploiement (📦 vps-manager)

| # | Où | Commande / action | Résultat attendu | ☐ |
|---|---|---|---|---|
| 1 | ⌨️ | Dans `~/Documents/dev/vps-manager` : pousser `feat/deploy-zero-downtime-l1`, PR, merge sur `main` | PR mergée | ☑ |
| 2 | 🖥 | `cd /data/vps-manager && git pull` | `deploy-wrapper.sh` et `.env.dist` mis à jour | ☑ |
| 3 | 🖥 | `grep -n '^SMOKE_URLS' /data/vps-manager/.env` | Les deux lignes actuelles `SMOKE_URLS_PREPROD` / `SMOKE_URLS_PRODUCTION` | ☑ |
| 4 | 🖥 | Éditer `/data/vps-manager/.env` (`nano /data/vps-manager/.env`) : ajouter **à la fin** de la valeur de `SMOKE_URLS_PREPROD` ` https://preprod.kayak-polo.info/healthz`, et de `SMOKE_URLS_PRODUCTION` ` https://www.kayak-polo.info/healthz` (séparées par une espace, à l'intérieur des guillemets) | Fichier enregistré | ☑ |
| 5 | 🖥 | `curl -s -o /dev/null -w '%{http_code}\n' https://preprod.kayak-polo.info/healthz https://www.kayak-polo.info/healthz` | `200` deux fois | ☑ |

---

## L1.3 — Validation en préprod

| # | Où | Commande / action | Résultat attendu | ☐ |
|---|---|---|---|---|
| 1 | ⌨️ | Relancer la sonde de L1.0 n° 1 | Sonde lancée | ☑ |
| 2 | 🌐 | Actions → « Deploy preprod » → Run workflow, branche `main` (diff vide → rebuild complet) | Run vert. Étapes visibles : « Stack Docker … (build puis recréation…) », « Apps Nuxt : build preprod à côté… », « Bascules », « Smoke tests » avec `/healthz`. **Plus** d'étape « Stack Docker preprod (restart) » | ☑ |
| 3 | ⌨️ | Ctrl-C sur la sonde ; bilan | **DPL-01** : 0 échec sur `/admin2/`, `app.`, `/api2/doc`, `/admin/` · **DPL-02** : ≤ 5 échecs sur `/healthz` | ☑ |
| 4 | 🖥 | `docker ps --format '{{.Names}} {{.Status}}' \| grep kpi_preprod` | `db`, `dbwp`, `php`, `api2`, `nginx_static`, `gotenberg` : « Up » depuis **avant** le déploiement. Seuls `app3` et `event_cache_worker` ont redémarré (et un conteneur dont l'image a changé) | ☑ |
| 5 | 🖥 | `ls /data/kpi_preprod/sources/app2/.releases/` | 3 versions au plus (active + 2) | ☑ |
| 6 | 🖥 | **DPL-06** : noter un fichier JS de l'**ancienne** version : `grep ' -> ' <(ls -l /data/kpi_preprod/sources/app4/.output)` puis `head -1 /data/kpi_preprod/sources/app4/.releases/<id précédent>/ASSETS` ; ⌨️ `curl -s -o /dev/null -w '%{http_code}\n' https://preprod.kayak-polo.info/admin2/<ce chemin>` | `200` | ☑ |
| 7 | 🖥 | **DPL-09** (rollback) : dans `/data/vps-manager/.env`, ajouter temporairement ` https://preprod.kayak-polo.info/nexiste-pas` à `SMOKE_URLS_PREPROD` ; 🌐 relancer « Deploy preprod » | Run **rouge** : « Smoke tests KO » puis « ⏪ ROLLBACK », « app2 rebasculé sur … », « Déploiement ANNULÉ » | ☑ |
| 8 | 🖥 | Retirer l'URL fictive de `/data/vps-manager/.env` ; `make -C /data/kpi_preprod release_list app=app2` | La version active est de nouveau celle d'avant l'essai | ☑ |
| 9 | 🌐 | Relancer « Deploy preprod » une dernière fois | Vert | ☑ |


**Bilan L1.3** (preprod, 2026-12-20 ~14:50, Run workflow sur `main`, diff vide → rebuild complet, nouveau wrapper).

- Connexion : la 1re machine GitHub (172.179.6.80) n'a pas joint le VPS en 3 essais → `deploy-retry` depuis une
  autre machine (172.190.118.186), connectée du premier coup. Pas de PR de revert : le retry de #512 est validé en
  conditions réelles.
- Durée côté VPS : ~3 min (build des trois apps à côté de la version servie, bascules, smoke `/healthz` compris).

```
URL                 Échecs     Coupures                                   Référence (L1.0)
/healthz (app3)       2 / 375  14:53:19 → 14:53:20 (2 s) : 404×2          4 min 27 s + 28 s
/admin2/              0 / 377  aucune                                     3 min 54 s
app.                  0 / 375  aucune                                     3 min 55 s
/api2/doc             0 / 353  aucune                                     4 min 31 s
/admin/               0 / 373  aucune                                     ≈ 4 min 30 s
```

**DPL-01 ✅** (0 échec hors app3) · **DPL-02 ✅** (2 s ≤ 5 s, redémarrage d'app3 avec `start_interval: 1s`, #513).
`docker ps` : seuls `app3` et `event_cache_worker` ont redémarré ; `.releases/` d'app2 = 3 versions.
---

## L1.4 — Production

| # | Où | Commande / action | Résultat attendu | ☐ |
|---|---|---|---|---|
| 1 | ⌨️ | `make release_tag version=X.Y.Z` sur `main` à jour | Tag poussé | ☑ |
| 2 | ⌨️ | Sonde prod : `make downtime_probe duration=900 urls="https://www.kayak-polo.info/healthz https://www.kayak-polo.info/admin2/ https://app.kayak-polo.info/ https://kayak-polo.info/api2/doc https://www.kayak-polo.info/admin/"` | Sonde lancée | ☑ |
| 3 | 🌐 | Actions → « Deploy production » → Run workflow, branche `main`, `ref` = le tag → approuver | Run vert ; « Bascules » ; smoke `www…/healthz` vert. Si la 1re machine n'atteint pas le VPS (« VPS injoignable… ») : le job `deploy-retry` attend une **2e approbation** | ☑ |
| 4 | ⌨️ | Ctrl-C ; bilan | Mêmes cibles que L1.3 n° 3 (coché par décision, voir la note sous le bilan) | ☑ |
| 5 | 🖥 | `ls -l /data/kpi/sources/app{2,3,4}/.output` et `docker ps` (comme L1.3 n° 4, conteneurs `kpi_*`) | Trois liens ; aucun redémarrage global | ☑ |


**Bilan L1.4** (prod, v3.0.6, 2026-12-20 ~15:22, Deploy production n° 53 ; premier déploiement prod avec `docker/`
modifié depuis f8d42d7). Connexion SSH du premier coup.

```
URL                      Échecs     Coupures
www…/healthz (app3)      10 / 265   15:23:32 → 15:23:38 (7 s) : 502×1 404×6    recréation (compose + db)
                                    15:26:54 → 15:26:57 (4 s) : 502×1 404×2    redémarrage d'app3
www…/admin2/              0 / 263   aucune
app.                      0 / 265   aucune
kayak-polo.info/api2/doc 29 / 244   15:23:33 → 15:24:06 (34 s) : 000×1 502×1 404×27
www…/admin/               0 / 266   aucune
```

Lecture : **n° 4 non tenu sur api2** (34 s) et app3 (11 s). Cause : `db`, `dbwp` et `api2` ont été **recréés**
(démarrés à 15:23:35) bien que leur Dockerfile n'ait pas changé. Leurs images avaient été reconstruites le matin
même par le rebuild complet de la préprod (`kpi-db` et `kpi_preprod-db_preprod` : même date, 13:26:44), et le
cache Docker est partagé entre préprod et prod : `docker compose build` en prod a repris ces couches, l'image a
changé d'ID, `up -d` a recréé les conteneurs. api2 a répondu 500 (« Connection refused » vers la base) puis 404
jusqu'à son premier healthcheck (30 s, celui de l'image FrankenPHP). Rattrapage ponctuel : en préprod, api2 n'a
rien coupé. Piste si le cas doit tenir les 5 s : healthcheck d'api2 avec `start_interval: 1s`, comme app3 (#513).

> **N° 4 coché le 2026-12-20 sur décision du responsable**, sans nouvelle mesure. Les 34 s d'api2 viennent d'un
> rattrapage ponctuel (recréation de `db` et `api2`) que le code de L1 ne provoque pas. #517 donne à api2 le même
> healthcheck qu'app3 (`start_interval: 1s`, « healthy » en 1,5 s en local au lieu de 30 s) : une recréation d'api2
> ne coupe plus que quelques secondes. #517 déployée en préprod (31 s) puis en prod (36 s). Limite connue : quand la
> base est recréée (image changée), api2 répond 500 pendant le redémarrage de MariaDB ; L1 ne l'empêche pas.
---

## L1.5 — Clôture

| # | Où | Action | ☐ |
|---|---|---|---|
| 1 | ⌨️ | Reporter les bilans de sonde dans la spec (§ 7) et passer le statut de L1 à ✅ | ☑ |
| 2 | ⌨️ | Mettre à jour le suivi des chantiers | ☑ |
