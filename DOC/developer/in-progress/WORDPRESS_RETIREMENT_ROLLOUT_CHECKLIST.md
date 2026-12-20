# Retrait de WordPress — checklist de mise en service

**Créée le** : 20 décembre 2026 — **cochée au fil de l'eau**, une section par étape de la spec (§ 8).
**Spec** : [WORDPRESS_RETIREMENT.md](../../specs/public/WORDPRESS_RETIREMENT.md) (critères WPR-01 à WPR-17).
**Étape en cours** : archive finale (§ 5), puis lot W2. W1 terminé le 20/12/2026 (bilan en fin de § 4).

> **Convention** (comme le [runbook](../infrastructure/DEPLOYMENT_RUNBOOK.md)) : ⌨️ poste de dev ·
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
| 1 | 🖥 Nombre de pièces jointes de la base vivante : `docker exec kpi_dbwp sh -c 'mariadb -N -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE" -e "SELECT COUNT(*) FROM wp_posts WHERE post_type = \"attachment\""'` | `553` (20/12) ; noter : ……… | ☐ |
| 2 | 🖥 Dump : `mkdir -p /data/backups/wordpress-final && docker exec kpi_dbwp sh -c 'mariadb-dump --single-transaction -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"' \| gzip > /data/backups/wordpress-final/kpiwordpress_$(date +%F).sql.gz` (sans `--routines` : `mysql.proc` est endommagée dans `kpi_dbwp`, WordPress n'a pas de routines) | Pas de message d'erreur | ☑ |
| 3 | 🖥 `ls -lh /data/backups/wordpress-final/ && zcat /data/backups/wordpress-final/kpiwordpress_*.sql.gz \| tail -n 1` | ≈ 4 Mo (4,2 Mo le 20/12), comme les dumps quotidiens de `/data/backups/kpi_wordpress/daily/` ; dernière ligne `-- Dump completed on …` | ☐ |
| 4 | 🖥 Fichiers : `tar -czf /data/backups/wordpress-final/wordpress-files_$(date +%F).tar.gz -C /data wordpress` | Quelques minutes, aucun message (`Permission denied` = un fichier manque dans l'archive : le signaler) | ☐ |
| 5 | 🖥 `tar -tzf /data/backups/wordpress-final/wordpress-files_*.tar.gz \| wc -l` puis `find /data/wordpress \| wc -l` | Les deux nombres égaux | ☐ |
| 6 | 🖥 Empreintes : `cd /data/backups/wordpress-final && sha256sum *.gz > SHA256SUMS && cat SHA256SUMS && ls -lh` | Deux lignes ; l'archive des fichiers pèse un peu moins de 933 Mo (photos déjà compressées) | ☐ |
| 7 | ⌨️ `mkdir -p ~/Archives/kpi-wordpress-final && scp -P 22 'laurent@93.127.163.83:/data/backups/wordpress-final/*' ~/Archives/kpi-wordpress-final/` | Trois fichiers copiés | ☐ |
| 8 | ⌨️ `cd ~/Archives/kpi-wordpress-final && sha256sum -c SHA256SUMS` | `kpiwordpress_….sql.gz: OK` et `wordpress-files_….tar.gz: OK` | ☐ |
| 9 | ⌨️ Relire le dump dans une base jetable et compter :<br>`docker run -d --name wpfinal-check -e MARIADB_ROOT_PASSWORD=check -e MARIADB_DATABASE=wp mariadb:11.5`<br>`sleep 20`<br>`gunzip -c ~/Archives/kpi-wordpress-final/kpiwordpress_*.sql.gz \| docker exec -i wpfinal-check mariadb -uroot -pcheck wp`<br>`docker exec wpfinal-check mariadb -N -uroot -pcheck wp -e "SELECT COUNT(*) FROM wp_posts WHERE post_type = 'attachment'"`<br>`docker rm -f wpfinal-check` | Le même nombre qu'au n° 1 | ☐ |
| 10 | ⌨️ Un fichier au hasard : `tar -xzf ~/Archives/kpi-wordpress-final/wordpress-files_*.tar.gz -C /tmp wordpress/wp-content/uploads/2019/01/GOLD.gif && file /tmp/wordpress/wp-content/uploads/2019/01/GOLD.gif` | `GIF image data …` | ☐ |
| 11 | ⌨️ Seconde copie du dossier `~/Archives/kpi-wordpress-final` (disque externe ou stockage en ligne personnel) : où ? ……… | Une copie hors du poste | ☐ |

Le dossier `/data/backups/wordpress-final/` reste sur le VPS jusqu'à la suppression des données WordPress
(étape 7 de la spec). Quand la sauvegarde externe S3 existera : `make offsite-archive tag=wordpress-final
paths=/data/backups/wordpress-final` (vps-manager #5), puis il pourra être supprimé du VPS.

## 6. Suite (sections écrites au début de chaque étape)

- ☐ Lot W2 : coupure de WordPress (spec § 5, WPR-14, WPR-15) ; le middleware d'app3 (WPR-11 à WPR-13) est déjà
  livré avec W1.
- ☐ Contrôle à 30 jours, puis suppression des données WordPress (spec § 8, étapes 6 et 7).
- ☐ Lot W3 : nettoyage (spec § 7, WPR-17) ; retirer alors les cibles `wordpress_media_*` du Makefile.
