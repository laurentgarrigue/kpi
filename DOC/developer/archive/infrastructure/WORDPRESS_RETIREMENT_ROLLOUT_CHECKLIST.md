# Retrait de WordPress — checklist de mise en service

**Créée le** : 20 décembre 2026 — **cochée au fil de l'eau**, une section par étape de la spec (§ 8).
**Spec** : [WORDPRESS_RETIREMENT.md](../../../specs/public/WORDPRESS_RETIREMENT.md) (critères WPR-01 à WPR-17).
**Close le** : 2 janvier 2027 (données supprimées ; lot W3 déployé en préprod, #560).

**Reste à faire à l'archivage**, hors checklist :

- `vps-manager` : pousser et fusionner `chore/wordpress-preserve-removal`, puis `git pull` dans `/data/vps-manager`.
  Tant que le wrapper préserve `sources/.htaccess`, les serveurs gardent l'ancien fichier ; le nouveau s'applique au
  déploiement suivant.
- Prod : le lot W3 part avec la prochaine version.

> **Convention** (comme le [runbook](../../infrastructure/DEPLOYMENT_RUNBOOK.md)) : ⌨️ poste de dev ·
> 🖥 VPS (SSH, en tant que `laurent`) · 🌐 interface GitHub · 📦 autre dépôt (`vps-manager`, privé).

**Déroulé de chaque import** (runbook § 1.4) : déployer → dump → simulation → relire → importer → vérifier.
Tant que le lot W2 n'est pas déployé, WordPress reste servi par Apache : le versement ne change rien pour les
visiteurs, il remplit la médiathèque et prépare les redirections.

---

## 1. ⌨️ Tester en local (dev)

Branche : `feat/wordpress-remaining-media`.

```bash
git fetch origin && git checkout feat/wordpress-remaining-media && git pull
make api2_restart              # le worker FrankenPHP recharge le code
```

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | `make wordpress_media_dry_run` | Liste « Non versé : … » (gif, mpg, exe, txt, et 16 « fichier vide » aux noms mal encodés, `CompÃ©tition…` : doublons vides, présents aussi en prod, l'original est versé), puis `Versés par type : jpg 145, pdf 133, png 97, …`, `Taille totale versée : 254,7 Mo` et la dernière ligne `Simulation (rien n'est écrit) — versés: 420, non versés: 35, déjà présents: 95, redirections créées: 547` (base de dev du 20/12) | ☑ |
| 2 | `make wordpress_media_import` | Même rapport sans « Simulation », mêmes comptes (WPR-08) ; ≈ 45 s | ☑ |
| 3 | `make wordpress_media_dry_run` (relance) | `versés` absent, `déjà présents: 515`, `redirections déjà présentes: 547`, ligne `Rien de nouveau : …` (WPR-09) | ☑ |
| 4 | admin2 › Éditorial › Médiathèque, album **Archives WordPress** | ≈ 420 médias ; une photo a un texte alternatif, les mots clés `wordpress` et l'année | ☑ |
| 5 | admin2 › Éditorial › Redirections | Lignes `/wordpress/wp-content/uploads/…` → `/media/content/…` (301) | ☑ |
| 6 | `curl -sk 'https://kpi.localhost/api2/redirect?path=/wordpress/wp-content/uploads/2019/01/GOLD.gif'` | 404 : un gif n'est pas versé | ☑ |
| 7 | Copier une ligne « from_path » de l'étape 5, puis `curl -sk 'https://kpi.localhost/api2/redirect?path=<from_path>'` | `{"to":"/media/content/…","code":301}` ; ouvrir `https://kpi.localhost<to>` → le fichier s'affiche | ☑ |
| 8 | `curl -skI https://kpi.localhost/wordpress/wp-content/uploads/<même fichier>` | Toujours **200** servi par Apache : le middleware d'app3 n'est pas encore sollicité (W2) | ☑ |

> Pour revenir à l'état d'avant en dev : recharger la base depuis un dump de prod, comme d'habitude.

## 2. ⌨️ 🌐 PR, CI et merge

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | 🌐 PR `feat/wordpress-remaining-media` → `main` | CI verte (tests api2 et app3, PHPStan, cliquet de couverture) | ☑ |
| 2 | 🌐 Merge | « Deploy preprod » se lance seul, vert ; le wrapper redémarre api2 | ☑ |

## 3. 🖥 Préprod

```bash
cd /data/kpi_preprod
```

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | `docker exec kpi_preprod_api2 php bin/console app:import-wordpress --help \| grep remaining-media` | La ligne de l'option `--remaining-media` | ☑ |
| 2 | **Dump** des tables touchées : `docker exec kpi_preprod_db sh -c 'mariadb-dump -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE" kp_cms_media kp_cms_media_keyword kp_cms_album kp_cms_redirect' \| gzip > /data/backups/kpi_preprod/avant-medias-wordpress_$(date +%F_%H%M%S).sql.gz` puis `ls -lh /data/backups/kpi_preprod/avant-medias-wordpress_*` | Un fichier de quelques dizaines de Ko | ☑ |
| 3 | `make wordpress_media_dry_run` | Même forme qu'en dev ; chiffres attendus proches (≈ 420 à 430 versés, ≈ 20 à 35 non versés, ≈ 95 à 127 déjà présents) | ☑ |
| 4 | `cat sources/api2/var/wordpress-media-dry-run.txt` | Le rapport complet, relu : les « fichier vide » et « contenu non reconnu » ont-ils un original versé ? | ☑ |
| 5 | `time make wordpress_media_import` | Rapport sans « Simulation », mêmes comptes que la simulation (WPR-08) ; noter la durée : non notée | ☑ |
| 6 | `make wordpress_media_dry_run` (relance) | `Rien de nouveau` (WPR-09) | ☑ |
| 7 | admin2 de préprod › Médiathèque, album **Archives WordPress** | Les médias, avec textes et mots clés | ☑ |
| 8 | `curl -s 'https://preprod.kayak-polo.info/api2/redirect?path=<un from_path de admin2 › Redirections>'` puis ouvrir `https://preprod.kayak-polo.info<to>` | `{"to":"/media/content/…","code":301}`, le fichier s'affiche | ☑ |
| 9 | Site public de préprod : un article et une page repris avant | Images et liens PDF inchangés (WPR-10) | ☑ |

**En cas de problème** : restaurer le dump de l'étape 2
(`gunzip -c /data/backups/kpi_preprod/avant-medias-wordpress_<date>.sql.gz | docker exec -i kpi_preprod_db sh -c 'mariadb -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"'`).
Les fichiers déjà copiés dans la médiathèque restent sur le disque sans être référencés : sans effet, ils seront
recopiés sous un autre nom au prochain import.

## 4. 🖥 Production (Q3 : la liste des non-versés est relue avant l'import)

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | ⌨️ `make release_tag version=X.Y.Z` puis 🌐 « Deploy production » avec ce tag, approuver (runbook § 1.2) | Workflow vert | ☑ |
| 2 | `cd /data/kpi` puis le **dump** de § 3 n° 2 avec `kpi_db` et `/data/backups/kpi/pre-migration/` | Un fichier de quelques dizaines de Ko | ☑ |
| 3 | `make wordpress_media_dry_run` puis `cat sources/api2/var/wordpress-media-dry-run.txt` | ≈ 430 versés, ≈ 127 déjà présents, la liste nominative des non-versés | ☑ |
| 4 | **Relire la liste des non-versés** (gif, vidéos mpeg, exe, txt, plus de 20 Mo) : un fichier à garder à part ? Le récupérer maintenant depuis `/data/wordpress/wp-content/uploads/…` (il reste aussi dans l'archive finale, § 5) | Décision : rien de signalé (« tout est ok », 20/12) | ☑ |
| 5 | `time make wordpress_media_import` | Mêmes comptes que la simulation ; durée : non notée | ☑ |
| 6 | `make wordpress_media_dry_run` (relance) | `Rien de nouveau` | ☑ |
| 7 | admin2 › Médiathèque, album **Archives WordPress** ; admin2 › Redirections | Médias et lignes présents | ☑ |
| 8 | `curl -s 'https://www.kayak-polo.info/api2/redirect?path=<un from_path>'` puis ouvrir `https://www.kayak-polo.info<to>` | `{"to":"/media/content/…","code":301}`, le fichier s'affiche | ☑ |
| 9 | www : un article et une page repris avant | Images et liens inchangés | ☑ |

### Bilan W1 (20/12/2026, PR #520, v3.0.8)

Relance de la simulation après l'import, sur le VPS (« Rien de nouveau » dans les deux environnements) :

| Environnement | Médias WordPress dans la médiathèque | Non versés | Redirections 301 |
|---|---|---|---|
| Préprod | 515 | 35 | 547 |
| Prod | 545 | 28 : 16 fichiers vides, 9 gif, 2 exe, 1 txt | 550 |

- Les 16 « fichier vide » sont des doublons de 0 octet aux noms mal encodés (`CompÃ©tition…`) ; leur original est
  versé.
- Contrôle de bout en bout en prod : `/api2/redirect?path=/wordpress/wp-content/uploads/2025/01/KAYAK-POLO-U21.pdf`
  → `{"to":"/media/content/2026/12/kayak-polo-u21.pdf","code":301}`, le fichier répond 200 (`application/pdf`).
- Aucun fichier signalé à garder à part ; les non-versés restent de toute façon dans l'archive finale (§ 5).

## 5. Archive finale `wordpress-final` (spec § 6, WPR-16)

Une seule fois, en prod, **avant** le merge du lot W2. La sauvegarde externe S3 n'existe pas encore
(vps-manager, durcissement étape 5) : l'archive est **copiée sur ton poste** (décision du 20/12), puis versée
dans le S3 quand il existera. 🖥 = sur le VPS en tant que `laurent`, ⌨️ = sur ton poste.

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | 🖥 Nombre de pièces jointes de la base vivante : `docker exec kpi_dbwp sh -c 'mariadb -N -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE" -e "SELECT COUNT(*) FROM wp_posts WHERE post_type = \"attachment\""'` | `553` (20/12 ; 560 à l'inventaire de la spec, 7 vidéos mpeg supprimées volontairement) ; noter : non noté | ☑ |
| 2 | 🖥 Dump : `mkdir -p /data/backups/wordpress-final && docker exec kpi_dbwp sh -c 'mariadb-dump --single-transaction -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"' \| gzip > /data/backups/wordpress-final/kpiwordpress_$(date +%F).sql.gz` (sans `--routines` : `mysql.proc` est endommagée dans `kpi_dbwp`, WordPress n'a pas de routines) | Pas de message d'erreur | ☑ |
| 3 | 🖥 `ls -lh /data/backups/wordpress-final/ && zcat /data/backups/wordpress-final/kpiwordpress_*.sql.gz \| tail -n 1` | ≈ 4 Mo (4,2 Mo le 20/12), comme les dumps quotidiens de `/data/backups/kpi_wordpress/daily/` ; dernière ligne `-- Dump completed on …` | ☑ |
| 4 | 🖥 Fichiers : `tar -czf /data/backups/wordpress-final/wordpress-files_$(date +%F).tar.gz -C /data wordpress` | Quelques minutes, aucun message (`Permission denied` = un fichier manque dans l'archive : le signaler) | ☑ |
| 5 | 🖥 `tar -tzf /data/backups/wordpress-final/wordpress-files_*.tar.gz \| wc -l` puis `find /data/wordpress \| wc -l` | Les deux nombres égaux | ☑ |
| 6 | 🖥 Empreintes : `cd /data/backups/wordpress-final && sha256sum *.gz > SHA256SUMS && cat SHA256SUMS && ls -lh` | Deux lignes ; l'archive des fichiers pèse un peu moins de 933 Mo (photos déjà compressées) | ☑ |
| 7 | ⌨️ `mkdir -p ~/Archives/kpi-wordpress-final && scp -P 22 'laurent@93.127.163.83:/data/backups/wordpress-final/*' ~/Archives/kpi-wordpress-final/` | Trois fichiers copiés | ☑ |
| 8 | ⌨️ `cd ~/Archives/kpi-wordpress-final && sha256sum -c SHA256SUMS` | `kpiwordpress_….sql.gz: OK` et `wordpress-files_….tar.gz: OK` | ☑ |
| 9 | ⌨️ Relire le dump dans une base jetable et compter :<br>`docker run -d --name wpfinal-check -e MARIADB_ROOT_PASSWORD=check -e MARIADB_DATABASE=wp mariadb:11.5`<br>`sleep 20`<br>`gunzip -c ~/Archives/kpi-wordpress-final/kpiwordpress_*.sql.gz \| docker exec -i wpfinal-check mariadb -uroot -pcheck wp`<br>`docker exec wpfinal-check mariadb -N -uroot -pcheck wp -e "SELECT COUNT(*) FROM wp_posts WHERE post_type = 'attachment'"`<br>`docker rm -f wpfinal-check` | Le même nombre qu'au n° 1 | ☑ |
| 10 | ⌨️ Un fichier au hasard : `tar -xzf ~/Archives/kpi-wordpress-final/wordpress-files_*.tar.gz -C /tmp wordpress/wp-content/uploads/2019/01/GOLD.gif && file /tmp/wordpress/wp-content/uploads/2019/01/GOLD.gif` | `GIF image data …` | ☑ |
| 11 | ⌨️ Seconde copie du dossier `~/Archives/kpi-wordpress-final` (disque externe ou stockage en ligne personnel) : où ? non noté | Une copie hors du poste | ☑ |

Le dossier `/data/backups/wordpress-final/` reste sur le VPS jusqu'à la suppression des données WordPress
(étape 7 de la spec). Quand la sauvegarde externe S3 existera : `make offsite-archive tag=wordpress-final
paths=/data/backups/wordpress-final` (vps-manager #5), puis il pourra être supprimé du VPS.

## 6. Lot W2 : couper WordPress (spec § 5, WPR-11 à WPR-15)

Deux PR à merger **ensemble** : KPI `feat/wordpress-shutdown` (routes Traefik, `dbwp`, montages, variables) et
vps-manager `chore/wordpress-backups-removal` (`.env.dist` : bases et dossier WordPress retirés des sauvegardes).
Le déploiement joue `docker compose up -d --remove-orphans` : le conteneur `dbwp` s'arrête seul, ses données
restent sur le disque jusqu'à l'étape 7 de la spec. **Retour arrière** jusque-là : revert de la PR KPI et
redéploiement (WordPress revient tel quel).

Adresses de contrôle (fichiers de prod, présents aussi en préprod) :

- versé : `/wordpress/wp-content/uploads/2025/01/KAYAK-POLO-U21.pdf`
- vignette d'un original versé : `/wordpress/wp-content/uploads/2025/01/kayak-polo-u21-2024-200x200.png`
- non versé (gif) : `/wordpress/wp-content/uploads/2019/01/GOLD.gif`

### 6.1 ⌨️ 🌐 📦 PR, CI et merge

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | ⌨️ (facultatif) Dev : `make docker_dev_up` puis `docker ps --format '{{.Names}}' \| grep -c dbwp` ; `curl -sk -o /dev/null -w '%{http_code}\n' https://kpi.localhost/wp-login.php` | `0` (après `docker rm -f kpi_dbwp` si l'ancien conteneur tourne encore : `make docker_dev_up` n'enlève pas les orphelins) ; `410` | ☑ |
| 2 | 🌐 PR KPI `feat/wordpress-shutdown` → `main` | CI verte | ☑ |
| 3 | 📦 🌐 PR vps-manager `chore/wordpress-backups-removal` → `main`, merge | — | ☑ |
| 4 | 🖥 `cd /data/vps-manager && git pull` | `.env.dist` sans ligne `wordpress` | ☑ |
| 5 | 🌐 Merge de la PR KPI | « Deploy preprod » se lance seul, vert | ☑ |

### 6.2 🖥 Préprod

Pendant le déploiement, sur ⌨️ :
`make downtime_probe duration=600 urls="https://preprod.kayak-polo.info/ https://preprod.kayak-polo.info/admin2/ https://preprod.kayak-polo.info/admin/"`
(à lancer juste avant le merge du n° 5 de § 6.1).

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | ⌨️ Résultat de la sonde | Aucune coupure (WPR-15) | ☑ |
| 2 | `docker ps --format '{{.Names}}' \| grep dbwp` | Seulement `kpi_dbwp` (prod), plus `kpi_preprod_dbwp` (WPR-14) | ☑ |
| 3 | `docker inspect kpi_preprod_php kpi_preprod_api2 --format '{{.Name}} {{range .Mounts}}{{.Source}} {{end}}' \| grep -c wordpress` | `0` (WPR-14) | ☑ |
| 4 | `curl -sI https://preprod.kayak-polo.info/wordpress/wp-content/uploads/2025/01/KAYAK-POLO-U21.pdf \| grep -iE '^(HTTP\|location)'` puis `curl -sI https://preprod.kayak-polo.info<location> \| head -1` | `301`, `location: /media/content/…` ; puis `200` (WPR-11) | ☑ |
| 5 | Même chose avec la vignette `…/2025/01/kayak-polo-u21-2024-200x200.png` | `301` vers l'original `…kayak-polo-u21-2024….png` (WPR-12) | ☑ |
| 6 | `for u in /wordpress/wp-content/uploads/2019/01/GOLD.gif /wp-login.php /wp-admin/ /wp-json/ /xmlrpc.php /wp-cron.php /wordpress/; do curl -s -o /dev/null -w "%{http_code} $u\n" https://preprod.kayak-polo.info$u; done` | Sept lignes `410` (WPR-13) | ☑ |
| 7 | Site public, admin2, `/admin/` (connexion legacy) de préprod | Normaux (WPR-14) | ☑ |
| 8 | **`docker/.env`** : `cd /data/kpi_preprod && cp docker/.env docker/.env.avant-w2 && grep -nE '^(HOST_WORDPRESS_PATH\|HOST_DBWP_PATH\|DBWP_\|WORDPRESS_)' docker/.env` | La liste des lignes WordPress | ☑ |
| 9 | Les supprimer : `sed -i -E '/^(HOST_WORDPRESS_PATH\|HOST_DBWP_PATH\|DBWP_[A-Z_]*\|WORDPRESS_[A-Z_]*)=/d' docker/.env` puis relancer la commande du n° 8 et `cd docker && docker compose -f compose.preprod.yaml config -q && cd ..` | Plus aucune ligne ; aucune erreur ni avertissement « variable is not set » | ☑ |
| 10 | **vps-manager** : `cd /data/vps-manager && cp .env .env.avant-w2 && nano .env` : dans `SERVICES_TO_BACKUP`, supprimer la ligne `"kpi_wordpress_preprod;kpi_preprod_dbwp;…"` | Plus de ligne `kpi_preprod_dbwp` (`grep -c kpi_preprod_dbwp .env` → `0`) | ☑ |
| 11 | Le lendemain : `tail -n 30 /data/logs/backups/backup.log` (ou le mail du matin) | Aucune erreur `kpi_wordpress_preprod` | ☑ 01/01 : sauvegardes du 21/12 au 01/01 toutes « 3/3 réussis », plus aucun service WordPress |

### 6.3 🖥 Production

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | ⌨️ Lancer la sonde : `make downtime_probe duration=900 urls="https://www.kayak-polo.info/ https://www.kayak-polo.info/admin2/ https://www.kayak-polo.info/admin/ https://app.kayak-polo.info/"` | — | ☑ |
| 2 | ⌨️ `make release_tag version=X.Y.Z` puis 🌐 « Deploy production » avec ce tag, approuver (runbook § 1.2) | Workflow vert ; sonde : aucune coupure (WPR-15) | ☑ |
| 3 | `docker ps --format '{{.Names}}' \| grep -c dbwp` | `0` (WPR-14) | ☑ |
| 4 | `docker inspect kpi_php kpi_api2 --format '{{.Name}} {{range .Mounts}}{{.Source}} {{end}}' \| grep -c wordpress` | `0` (WPR-14) | ☑ |
| 5 | § 6.2 n° 4 à 7 avec `https://www.kayak-polo.info` | `301` puis `200` ; `301` vers l'original ; sept `410` ; site, admin2 et admin legacy normaux | ☑ |
| 6 | `curl -s -o /dev/null -w '%{http_code}\n' https://kayak-polo.info/wp-login.php` (domaine nu) | `410` ou `301` vers `www` | ☑ |
| 7 | **`docker/.env`** : § 6.2 n° 8 et 9 dans `/data/kpi`, avec `compose.prod.yaml` | Plus aucune ligne WordPress ; `config -q` sans erreur | ☑ |
| 8 | **vps-manager** : `cd /data/vps-manager && nano .env` : supprimer la ligne `"kpi_wordpress;kpi_dbwp;…"` | `grep -c dbwp .env` → `0` | ☑ |
| 9 | Le lendemain : `tail -n 30 /data/logs/backups/backup.log` (ou le mail du matin) | Aucune erreur `kpi_wordpress` | ☑ 01/01 : idem § 6.2 n° 11 |
| 10 | Noter la date de la coupure en prod : 20/12/2026 (v3.0.9, Deploy production n° 56) | Départ des 30 jours (Q4) | ☑ |

Les dumps quotidiens déjà faits (`/data/backups/kpi_wordpress*`) et les copies `.env.avant-w2` restent jusqu'à
la suppression des données WordPress (§ 7).

### Bilan W2 (20/12/2026, PR #523, v3.0.9 ; vps-manager #6)

- Préprod puis prod déployées ; contrôles 301, 410, `docker ps` et `docker inspect` conformes (WPR-11 à WPR-14) ;
  lignes WordPress retirées des deux `docker/.env` et du `.env` de vps-manager.
- Sonde de la prod (≈ 100 mesures par adresse) : aucune coupure sur www, admin2 et app2 ; **admin legacy
  (`/admin/`) : 2 mesures en échec** (20:19:34 sans réponse, 20:19:44 404). Cause : le conteneur `kpi` (Apache) a
  été recréé (créé 20:19:31, démarré 20:19:42) parce que sa configuration changeait (montage et règle Traefik).
  Pendant ce redémarrage, `/admin/` n'a pas de routeur Apache et tombe sur app3 (404). Écart ponctuel à WPR-15 :
  il ne se reproduit qu'à un changement de la configuration du service `kpi`, pas à un déploiement de code.
  **Écart accepté par le propriétaire le 20/12/2026** (pas de suite à donner).

## 7. Suppression des données WordPress (spec § 8, étapes 6 et 7)

### 7.1 Contrôle avant suppression (01/01/2027, 12 jours après la coupure)

- Redirections en prod : 550 sous `/wordpress/wp-content/uploads/`, dont 360 déjà suivies, 5 540 accès. Elles
  pointent vers `/media/content/…` : la suppression ne les touche pas.
- 410 : non mesurés (ni app3 ni Traefik ne journalisent les accès). Un fichier non versé reste récupérable dans
  l'archive.
- Aucun conteneur ne monte `/data/wordpress*`, `mysqlwp` ni `kpiwp_preprod`.
- Archive sur le poste : `sha256sum -c SHA256SUMS` → deux `OK`.

### 7.2 🖥 Suppression (**irréversible** : il ne reste ensuite que l'archive)

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | ⌨️ Confirmer la seconde copie de `~/Archives/kpi-wordpress-final` hors du poste (§ 5 n° 11) | La copie existe | ☑ 01/01 : confirmée par le propriétaire |
| 2 | `sudo rm -rf /data/wordpress /data/wordpress_preprod` | ≈ 1,8 Go libérés | ☑ 01/01 |
| 3 | `sudo rm -rf /data/databases/mysqlwp /data/databases/kpiwp_preprod` (données de `dbwp`) | ≈ 440 Mo libérés | ☑ 01/01 |
| 4 | `sudo rm -rf /data/backups/kpi_wordpress /data/backups/kpi_wordpress_preprod` | ≈ 76 Mo libérés | ☑ 01/01 |
| 5 | `rm /data/kpi/docker/.env.avant-w2 /data/kpi_preprod/docker/.env.avant-w2 /data/vps-manager/.env.avant-w2 /data/logs/backups/state/kpi_wordpress*.state` | Pas d'erreur | ☑ 01/01 |
| 6 | `ls -d /data/wordpress* /data/backups/*wordpress*` ; ouvrir le site public, admin2 et un ancien lien PDF (§ 6 « Adresses de contrôle ») | Seul `/data/backups/wordpress-final` reste ; tout répond | ☑ 01/01 |

`/data/backups/wordpress-final/` (608 Mo) est **gardé** jusqu'à son versement dans la sauvegarde externe S3.

## 8. Lot W3 : nettoyage (spec § 7, WPR-17)

| # | Action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | Tag `archive/wordpress-import` sur `main` | Le code de reprise reste consultable | ☑ 01/01 : tag local sur `main` (`git push origin archive/wordpress-import` à faire) |
| 2 | api2 : supprimer `app:import-wordpress`, `src/Cms/Import/`, la connexion WordPress et leurs tests ; colonnes `legacy_*` gardées | CI verte | ☑ 01/01 : supprimés ; `make api2_test` vert (1987 tests), couverture 76,24 % |
| 3 | `Makefile` (section WORDPRESS), `docker/` (compose, `000-default.conf`, `auto-prepend-cors.php`, `docker/wordpress/.gitkeep`), `.gitignore`, `scripts/git-wt.sh`, `scripts/sync_prod_to_preprod.sh`, `sources/.htaccess` | `grep -rni wordpress` : commentaires historiques seulement | ☑ 01/01 : `.htaccess` réduit à `Options -Indexes` et au blocage de `.git` ; script `sync_prod_to_preprod.sh` supprimé |
| 4 | Documentation : `CLAUDE.md`, runbook, `TARGET_ARCHITECTURE.md` (et sa vue), `MEDIA_STORAGE.md`, `FEATURE_CMS.md` § 8 ; vps-manager : `docs/SERVER.md`, puis `PRESERVE_TRACKED` du wrapper | — | ☐ KPI fait le 01/01 (#560) ; vps-manager : commit local, à pousser et fusionner |
| 5 | ⌨️ Facultatif : le dossier local `docker/wordpress/` (820 Mo, hors git) | Supprimé si inutile | ☐ |
