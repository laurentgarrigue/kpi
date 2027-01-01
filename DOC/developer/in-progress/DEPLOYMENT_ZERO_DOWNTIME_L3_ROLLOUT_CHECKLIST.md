# Déploiement sans coupure, lot L3 — checklist de mise en service

**Créée le** : 30 décembre 2026 — **cochée au fil de l'eau**.
**Spec** : [DEPLOYMENT_ZERO_DOWNTIME.md](../../specs/DEPLOYMENT_ZERO_DOWNTIME.md) § 6 (critères ART-01 à ART-07, et
RTC-08 du lot L2).
**Étape en cours** : § 1, tests en local. Branches `feat/github-builds-l3` (KPI) et `feat/github-builds-l3`
(`vps-manager`), ni commitées ni poussées.

> **Convention** (comme le [runbook](../infrastructure/DEPLOYMENT_RUNBOOK.md)) : ⌨️ poste de dev ·
> 🖥 VPS (SSH, en tant que `laurent`) · 🌐 interface GitHub · 📦 autre dépôt (`vps-manager`, privé).

**Ce que change L3** : app2, app3 et app4 sont construites **sur GitHub**, une fois par commit
(`.github/workflows/build-releases.yml`), sans valeur propre à un environnement. Le workflow copie les archives sur
le VPS (`/home/deploy/incoming/<sha>/`). Le wrapper les vérifie avant de toucher quoi que ce soit, les installe
dans `.releases/`, puis bascule comme avant. Le VPS ne lance plus ni `npm` ni `nuxt`. La prod réutilise les builds
de la préprod pour le même commit.

**Repli** : sans archives (cron `--check-expiry`, appel du wrapper à la main), ou pour un commit antérieur au lot L3,
le wrapper construit sur le VPS comme avant.

**Retour arrière** : revert de la PR KPI. Les workflows n'envoient alors plus `--artifacts` et le wrapper construit
sur le VPS. Le wrapper du lot L3 peut rester en place.

**Ordre imposé** : la PR `vps-manager` est mergée **et tirée sur le VPS avant** le merge de la PR KPI. Un ancien
wrapper refuse l'option `--artifacts` (« Option inconnue »), le déploiement serait en échec et une PR de revert
serait ouverte.

---

## 1. ⌨️ Tester en local (dev)

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | `make ci_scripts_test` | Vert. `release.test.mjs` couvre `package`, `verify` et `install` (ART-01, ART-03) ; `ssh-deploy.test.mjs` couvre la copie des archives et les options expérimentales | ☑ |
| 2 | Relire `git diff main` dans KPI et `git diff main` dans `~/Documents/dev/vps-manager` | Workflows (`build-releases.yml` nouveau, `deploy-preprod*.yml`, `deploy-prod.yml`), `scripts/deploy/`, doc ; wrapper : option `--artifacts` | ☑ |

## 2. 📦 🖥 `vps-manager` d'abord

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | 📦 Commit, push et PR `feat/github-builds-l3` → `main` dans `vps-manager`, puis merge | — | ☑ |
| 2 | 🖥 `cd /data/vps-manager && git pull` puis `grep -n -- '--artifacts)' deploy-wrapper.sh` | Une ligne (analyse des options) | ☑ |
| 3 | 🖥 `df -h /home/deploy` | Au moins 1 Go libre (les archives d'un commit pèsent quelques dizaines de Mo, supprimées après chaque déploiement) | ☑ |
| 4 | 🖥 Un déploiement sans `--artifacts` marche toujours : 🌐 Actions › « Deploy preprod » › *Run workflow* (`main`) | Vert. Même SHA que la version en place, donc diff vide : « rebuild COMPLET par précaution », puis « Apps Nuxt : build preprod à côté de la version servie » (les workflows de `main` n'envoient pas encore d'archives). Quelques minutes, sans coupure | ☑ |

## 3. ⌨️ 🌐 PR KPI et merge

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | ⌨️ Commit, push, 🌐 PR `feat/github-builds-l3` → `main` | CI verte (dont `tests-ci-scripts`) | ☐ |
| 2 | ⌨️ Lancer la sonde : `make downtime_probe duration=600 urls="https://app.preprod.kayak-polo.info/ https://preprod.kayak-polo.info/admin2/ https://preprod.kayak-polo.info/"` **puis** 🌐 merger la PR | « Deploy preprod » se lance seul avec les jobs `resolve` → `build / build (app2, app3, app4)` → `build / bundle` → `deploy` | ☐ |

## 4. 🌐 🖥 Préprod

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | 🌐 Run « Deploy preprod » du merge, encart *Artifacts* | **ART-01** : un artifact `releases-<sha>` (3 archives `app2-`, `app3-`, `app4-<sha>.tar.gz` + `SHA256SUMS`), gardé 30 jours. Les `release-part-*` expirent en 1 jour | ☐ |
| 2 | 🌐 Journal du job `deploy`, étape « Déployer via SSH » | « archives GitHub vérifiées », « Apps Nuxt : installation des builds GitHub », une ligne « installé » par app concernée, **aucune** ligne « construit » (**ART-02**) | ☐ |
| 3 | 🌐 Durée de l'étape « Déployer via SSH » | **< 2 min** (**ART-05**). Noter la durée : ……… | ☐ |
| 4 | ⌨️ Fin de la sonde du § 3 n° 2 | Aucune coupure (DPL-01/02 toujours vrais) | ☐ |
| 5 | 🖥 `ls /home/deploy/incoming/` | Vide : le wrapper a supprimé les archives | ☐ |
| 6 | 🖥 `cat /data/kpi_preprod/sources/app2/.output/RELEASE` | `app=app2`, `sha=<sha du merge>`, `built_at=…`, `installed_at=…`, sans ligne `env=` (build indépendant de l'environnement) | ☐ |
| 7 | Navigateur : `https://app.preprod.kayak-polo.info/` et `https://preprod.kayak-polo.info/admin2/` (connexion) | Fonctionnent ; appels d'API vers `preprod.kayak-polo.info/api2` (le build ne porte plus aucune URL de préprod : seule la config d'exécution les donne) | ☐ |
| 8 | **ART-03**, archives fausses, 🖥 en tant que `deploy` (`sudo -iu deploy`) : `sha=$(git -C /data/kpi_preprod rev-parse HEAD) && mkdir -p /home/deploy/incoming/$sha && echo faux > /home/deploy/incoming/$sha/SHA256SUMS && /home/deploy/deploy-wrapper.sh preprod $sha --artifacts /home/deploy/incoming/$sha; echo "exit=$?"` | `❌ archives GitHub refusées … → rien n'est modifié`, `exit=1` ; `ls /home/deploy/incoming/` vide ; préprod inchangée (`git -C /data/kpi_preprod rev-parse HEAD` = `$sha`, sites OK) | ☐ |
| 9 | **ART-07** : 🖥 `ls -la /home/deploy` | Aucun fichier de jeton ou de secret GitHub ajouté ; seul `incoming/` est nouveau | ☐ |
| 10 | Préprod expérimentale : ⌨️ pousser une branche de test `test/l3-experimental` qui modifie un fichier de `sources/app2/` (un commentaire suffit : sans cela, le retour à `main` du n° 11 ne reconstruit pas app2), puis 🌐 Actions › « Deploy preprod (experimental) » › cette branche, `ttl_hours` = `1` | Vert, mêmes jobs `resolve` → `build` → `deploy` ; journal : « installé » ; bandeau fuchsia dans app2 et admin2 | ☑ 31/12 : run 52969276573 vert, app2 et app4 « installé », RELEASE avec `installed_at` et sans `env=` (vaut aussi pour le n° 6), bandeau vu |
| 11 | **ART-06** : 1 h après le n° 10 (cron `--check-expiry`), 🖥 `cat /data/kpi_preprod/sources/app2/.output/RELEASE` | Retour à `main` **construit sur le VPS** (repli sans archives) : `env=preprod`, pas de ligne `installed_at` ; bandeau disparu, sites OK. Supprimer ensuite la branche de test | ☑ 31/12, validé sans attendre le cron : un déploiement de `main` (#551) a remplacé l'expérimental avant son expiration. Branche de test supprimée |

## 5. 🌐 🖥 Production : promotion du build de la préprod

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | ⌨️ Sonde : `make downtime_probe duration=600 urls="https://app.kayak-polo.info/ https://www.kayak-polo.info/admin2/ https://www.kayak-polo.info/"` | — | ☑ 31/12 (sur `kayak-polo.info/`) |
| 2 | ⌨️ `make release_tag version=X.Y.Z` (le tag pointe sur le dernier commit de `main`, déjà déployé en préprod), puis 🌐 « Deploy production » avec ce tag ; approuver | Vert ; sonde : aucune coupure sur app2 et admin2, `www` 5 s au plus | ☑ 31/12, v3.0.15 (run 52989257768). app2, admin2 : 0 échec. Site public : 2 × 2 s de 404 (4 s ≤ 5 s, DPL-02 tenu) — `kpi_app3` recréé (variable ajoutée dans `compose.prod.yaml`) puis redémarré après sa bascule |
| 3 | 🌐 Récapitulatif du run | **ART-04** : « ♻️ Builds repris de la préprod (run …) : aucun build » ; job `build` **sauté** | ☑ « ♻️ Builds repris de la préprod (run 52987144442…) », `build` sauté ; app2, app3, app4 « installé » |
| 4 | **RTC-08**, mêmes octets : 🖥 `for a in app2 app4; do for d in /data/kpi_preprod /data/kpi; do r=$(readlink -f $d/sources/$a/.output); printf "%s %s " $a $d; (cd $r/public && { cat ../ASSETS; find . -type f ! -path "./_nuxt/*" ! -name experimental-flag.json ! -name runtime-config.json \| sed "s\|^\./\|\|"; } \| LC_ALL=C sort \| xargs sha256sum \| sha256sum); done; done` (seuls les fichiers du build : `activate` reporte les `_nuxt` de la version précédente, qui diffère entre les deux serveurs, et `runtime-config.json` est propre à chaque environnement) | Deux empreintes identiques pour app2, deux identiques pour app4 | ☑ 31/12 : app2 `c6ec2ac3…` (47 fichiers `_nuxt`), app4 `0dabf094…` (189) des deux côtés ; même `built_at` dans `RELEASE` |
| 5 | Navigateur : `https://app.kayak-polo.info/`, `https://www.kayak-polo.info/admin2/` (connexion), Matomo sites 6 et 7 | API vers `kayak-polo.info/api2` (app2) et `www.kayak-polo.info/api2` (admin2) ; visites reçues dans le bon site | ☑ 31/12 : `runtime-config.json` prod = `kayak-polo.info/api2` + Matomo 6 (app2), `www.kayak-polo.info/api2` + Matomo 7 (admin2) ; navigateur par le propriétaire |

## 6. Clôture des lots L2 et L3 (spec § 9, étape 5)

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | ⌨️ PR KPI : `release.sh build` n'utilise plus `.env.<env>` (repli VPS sans fichier d'environnement, comme le build GitHub) | CI verte | ☐ Codé le 31/12, branche `chore/l3-closure-env-independent-vps-build` : ni `.env.<env>` ni `APP_ENV` dans le build VPS (test RTC-08 avec un faux `docker`), `make init_env_app2` / `check_env` limités au dev |
| 2 | 🖥 Après le déploiement de cette PR en préprod et en prod : `rm /data/kpi_preprod/sources/app2/.env.preprod /data/kpi_preprod/docker/.env.avant-l2 /data/kpi/sources/app2/.env.production /data/kpi/docker/.env.avant-l2`, et `sources/app4/.env` des deux serveurs s'il existe | — | ☐ |
| 3 | ⌨️ Claude : mise à jour du [runbook](../infrastructure/DEPLOYMENT_RUNBOOK.md), de [TARGET_ARCHITECTURE.md](TARGET_ARCHITECTURE.md) (et republication de l'artifact « Architecture cible KPI »), de `PWA_AUTO_UPDATE.md` § 6 et de `CLAUDE.md` ; spec passée en ✅ ; checklist archivée | — | ☐ Doc faite le 31/12 (même branche ; artifact republié) ; reste l'archivage de cette checklist après le n° 2 |
