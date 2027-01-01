# Renumérotation des identifiants de match (`kp_match.Id`)

> **Archivé le 2027-01-01** : livré, la migration a été jouée par le déploiement en production. Les mentions
> « pas encore jouée » ou « pas encore déployés » ci-dessous sont périmées.

> **Statut** : spec + code + migration écrits (2026-12-19, branche `feature/match-id-renumbering`), **pas encore
> déployés**. Modèle : [GAMEDAY_ID_GENERATOR.md](GAMEDAY_ID_GENERATOR.md) § 5 (renumérotation des journées, #502).
> **Décision du propriétaire (2026-12-19)** : option A (tout compacter), correspondance ancien → nouvel Id gardée
> **uniquement pour les matchs récents** (2026), perte assumée des JSON de cache, des URL d'incrustation, des consoles
> Scoring ouvertes ; aucune médaille publiée ni partagée.

## 1. Pourquoi

`kp_match.Id` va de 127 à 79 295 806 pour 39 232 matchs. Un Id court se saisit plus facilement (page Scoring, recherche
d'un match précis). Les trous viennent d'un `AUTO_INCREMENT` relevé par paliers d'environ 1,257 M par le passé (copies ou
restaurations historiques, origine exacte non retrouvée) et, dans le bloc récent, d'insertions en lot ou échouées
(13 622 Id perdus pour 26 586 matchs). Le code actuel ne produit pas de nouveaux paliers.

## 2. Décision

**Option A** : tous les matchs sont renumérotés de `1` à `N`, dans l'ordre `(Date_match, Id d'origine)` ; les matchs
sans date passent en premier. L'`AUTO_INCREMENT` repart de `N + 1`.

La correspondance ancien → nouvel Id est gardée dans `kp_match_renumber` **pour les matchs dont `Date_match` ≥ 2026-01-01**
(les seuls dont une feuille imprimée peut circuler : 2 323 matchs, 2026 et 2027 déjà planifiés). Les matchs plus anciens
ne gardent pas d'ancien Id : leur ancien lien devient « match introuvable » ou, si l'Id a été réattribué, un autre match.

**Pas d'ambiguïté possible** : les anciens Id gardés sont tous > `N` (le plus petit est 79 291 869 pour `N` ≈ 39 232) ;
la migration refuse de s'exécuter si ce n'était plus vrai.

## 3. Références à réécrire

| Table | Colonne | Remarque |
|---|---|---|
| `kp_match_detail`, `kp_match_joueur`, `kp_chrono` | `Id_match`, `Id_match`, `IdMatch` | clés étrangères `RESTRICT` |
| `kp_match_detail_old` | `Id_match` | |
| `kp_match_card`, `kp_match_insight`, `kp_match_medal`, `kp_match_referee`, `kp_medal_share`, `kp_card_suspension` | `match_id` | sans clé étrangère |
| `scoring_live_clock`, `scoring_live_event`, `scoring_live_shotclock_log`, `scoring_live_stat`, `scoring_live_state`, `scoring_outbox` | `id_match` | sans clé étrangère |
| `kp_stats` | `game` | |
| `kp_journal` | `Matchs` | texte : liste d'Id séparés par des virgules |

Hors périmètre, **perdus sciemment** : fichiers `sources/live/cache/<id>_match_*.json` (régénérés par le worker),
`kp_tv.Url` et URL d'incrustation OBS, consoles Scoring ouvertes. Les anciens Id des médailles partagées ne sont pas
redirigés (aucune n'est publiée).

## 4. Le cas qui compte : la feuille de match imprimée

Le QR code de la feuille (`ScoresheetSheet::scoringUrl`) ouvre `/admin2/games/{id}/scoring`, avec l'Id imprimé en
dessous. Une feuille imprimée avant la migration porte donc un **ancien Id**.

- api2 : `GET /admin/games/{id}/current` renvoie `{"id": <Id actuel>}` ; pour un ancien Id gardé dans `kp_match_renumber`
  c'est le nouvel Id, pour un Id actuel c'est lui-même, sinon `{"id": null}`.
- app4 : la page Scoring appelle ce point avant de charger le match et remplace l'URL par l'Id actuel.
- L'Id saisi à la main dans la recherche passe par la même résolution.

## 5. Critères d'acceptation (tests)

| Code | Critère |
|---|---|
| MID-1 | Après renumérotation, les Id sont `1…N` sans trou, ordonnés par `(Date_match, Id d'origine)` |
| MID-2 | Chaque table du § 3 suit le match (aucun orphelin, clés étrangères intactes) |
| MID-3 | `kp_journal.Matchs` : seuls les Id entiers sont remplacés (`7954` n'est pas `79540`) |
| MID-4 | `kp_match_renumber` ne contient que les matchs de `Date_match` ≥ date de coupe, ancien Id → nouvel Id |
| MID-5 | Rejouer la migration ne change rien |
| MID-6 | `GET /admin/games/{ancien}/current` → nouvel Id ; un Id actuel → lui-même ; inconnu → `null` |
| MID-7 | Refus (exception, rien d'écrit) si un ancien Id gardé est ≤ `N` |
| MID-8 | app4 : une URL Scoring portant un ancien Id est remplacée par l'Id actuel |

## 6. Déploiement

1. Sauvegarde de la base juste avant. Essai sur une copie de la base de dev (2026-12-19) : 20 s, 34 Mo de mémoire, 27 lignes `kp_stats` orphelines supprimées, 0 orphelin ensuite, `AUTO_INCREMENT` = 39 233.
2. Hors période de matchs en cours ; **aucune console Scoring ouverte**.
3. La migration (`Version20261219130000`) tourne au déploiement, puis `make api2_restart` (fait par le wrapper de déploiement).
4. Contrôle : `SELECT COUNT(*), MIN(Id), MAX(Id) FROM kp_match` → `N, 1, N` ; ouvrir une ancienne feuille de 2026.

Test en local : `make api2_migrations_migrate` puis `make api2_restart` (la base de dev est une copie de la prod).
`down()` est irréversible : restaurer la sauvegarde (`kp_match_renumber` garde la correspondance pour 2026+).

## 7. Hors périmètre (suite possible)

Trois endroits d'api2 numérotent encore en `MAX(Id) + 1` au lieu de `AUTO_INCREMENT` (`AdminGamesController` ×2,
`AdminGamedaysController`) : même famille de défaut que les journées, sans effet sur la renumérotation. À traiter à part.
