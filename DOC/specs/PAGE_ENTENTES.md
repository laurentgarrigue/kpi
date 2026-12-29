# Ententes entre clubs et règle « joueur d'un autre club »

**Statut** : ✅ Décisions validées (29/12/2026) — 🛠 implémentée, à recetter en dev — blocage dès la saison **2027**
**Surfaces** : app4, page **Ententes** (menu Référentiels) et feuille de présence — **Données** : api2, `kp_entente`

Vocabulaire : [GLOSSARY.md](../../GLOSSARY.md) (entente). Règles d'éligibilité :
[PLAYER_ELIGIBILITY_RULES.md](../developer/reference/PLAYER_ELIGIBILITY_RULES.md). Classement des clubs :
[PAGE_CLASSEMENT_NATIONAL_CLUBS.md](PAGE_CLASSEMENT_NATIONAL_CLUBS.md).

## 1. Objectif

Les ententes (équipes bi-club ou multi-clubs) et l'alerte « joueurs d'un autre club sans entente » étaient enfermées
dans le classement national des clubs, réservé au profil 1 et utilisé en fin de saison. Elles en sortent pour servir :

1. au **classement national des clubs**, qui lit les ententes sans les gérer ;
2. à la règle **« joueur en règle »** des compétitions nationales : un licencié d'un autre club ne peut pas être inscrit
   comme joueur tant que son club n'est pas dans une entente déclarée avec le club de l'équipe.

## 2. Décisions du propriétaire (29/12/2026)

| # | Décision |
|---|---|
| D1 | Les ententes sont gérées par les **profils 1 et 2**, chaque saison. |
| D2 | La règle ne vise que les statuts **Joueur** et **Capitaine** : un encadrant (E) ou un arbitre non joueur (A) d'un autre club s'ajoute librement. |
| D3 | Une entente vaut pour **une équipe et une saison**, dans toutes ses compétitions. KPI n'exclut aucune division (le projet d'annexe 7.1.3 reste à l'appréciation des profils 1 et 2). |
| D4 | La règle bloque **dès la saison 2027**. KPI ne connaît que le club actuel d'un licencié : l'appliquer aux saisons passées signalerait à tort les joueurs mutés depuis. |
| D5 | Les ententes de la saison précédente sont **proposées à la reconduction, à cocher** ; rien n'est repris automatiquement. |

Conséquences assumées sur les décisions antérieures du classement des clubs :

- l'alerte `multi_club_team` (seuil d'un joueur, décidé le 21/12/2026) quitte l'onglet Alertes du classement pour la
  page Ententes, avec le même seuil. Elle lit désormais les **feuilles de présence** (statuts Joueur et Capitaine) et
  non plus les seuls joueurs ayant joué, comme la règle « joueur en règle » ;
- une équipe **ayant** une entente est signalée si elle aligne un joueur d'un club qui n'en fait pas partie ;
- la gestion des ententes n'est plus verrouillée par la validation du classement. Les lignes d'un classement validé
  restent figées ; la saison est seulement marquée « à recalculer » en cas de réouverture.

## 3. Règle « joueur d'un autre club »

Clubs autorisés d'une équipe = club de l'équipe engagée + clubs associés de son entente pour la saison.

| | |
|---|---|
| Code d'erreur | `Autre_club` (`PlayerEligibilityRules::ERROR_OTHER_CLUB`) |
| Compétitions | Nationales seulement (codes `N…` et `CF…`) |
| Saisons | 2027 et suivantes (`CLUB_CHECK_FROM_SEASON`) |
| Statuts | Joueur et Capitaine (`PLAYING_ONLY_ERRORS`) |
| Exemption | Équipes de **sélection** CR / CD : leurs joueurs viennent par nature de plusieurs clubs |
| Forçage | Comme les autres critères : profils 1 et 2, au changement de statut vers Joueur ou Capitaine |
| Club du licencié inconnu | Non conforme, comme toute donnée de licence manquante |

La règle suit le comportement existant du niveau national : ajout refusé, changement vers Joueur / Capitaine refusé,
joueur copié d'une autre feuille passé Inactif. Un encadrant d'un autre club porte le triangle gris (information).

Supprimer une entente ne retire personne des feuilles de présence : les joueurs concernés y apparaissent non conformes
et l'équipe revient dans la liste « à vérifier ».

## 4. Page Ententes (profils 1 et 2)

Saison de travail de l'en-tête. Trois blocs :

1. **Ententes déclarées** : équipe, club de l'équipe, clubs associés (retrait un par un). Ajout : une équipe et un club
   associé ; un club de plus par ligne ajoutée (ententes à plus de deux clubs).
2. **À vérifier** : équipes de compétitions nationales alignant un joueur d'un club non couvert, avec les joueurs, un
   lien vers chaque feuille de présence et un bouton par club pour déclarer l'entente.
3. **Reconduire** : ententes de la saison précédente absentes de la saison, à cocher.

Contrôles de l'ajout : équipe et club existants, club différent de celui de l'équipe, équipe qui n'est pas une
sélection. L'équipe n'a pas besoin d'être déjà engagée : l'entente se déclare avant les compositions.

## 5. API (`ROLE_ADMIN`, profils 1 et 2)

| Méthode | Route | Rôle |
|---|---|---|
| `GET` | `/admin/ententes?season=2027` | `{ season, ententes, toCheck, renewable }` |
| `POST` | `/admin/ententes` `{ season, teamNumber, club }` | Déclarer un club associé |
| `DELETE` | `/admin/ententes/{season}/{teamNumber}/{club}` | Retirer un club associé |
| `POST` | `/admin/ententes/renew` `{ season, teams: [101] }` | Reconduire les équipes cochées depuis la saison précédente |

Les anciennes routes `/admin/club-ranking/{season}/ententes` disparaissent. Chaque écriture est journalisée
(`Ajout entente`, `Suppression entente`, `Reconduction ententes`).

## 6. Données

`kp_entente` (`season`, `team_number`, `club_code`, clé primaire sur les trois) remplace `kp_club_ranking_entente`. La
migration recopie les lignes existantes. L'ancienne table n'est plus lue ; elle reste en place le temps d'une version
pour permettre un retour arrière du code, puis sera supprimée par une migration ultérieure.

La fusion de deux équipes reporte les ententes de l'équipe source sur l'équipe cible ; la suppression d'équipes jamais
engagées supprime leurs ententes.

## 7. Critères d'acceptation

- **ENT-01** — Un profil 3 reçoit 403 sur toutes les routes ; les profils 1 et 2 gèrent les ententes.
- **ENT-02** — Une entente accepte plus de deux clubs et les liste par leur nom, club de l'équipe en premier.
- **ENT-03** — Une équipe ou un club inconnu, le club de l'équipe lui-même et une équipe de sélection sont refusés (422).
- **ENT-04** — Une équipe nationale alignant un joueur d'un autre club est « à vérifier » ; plus une fois le club déclaré.
- **ENT-05** — Un club hors de l'entente déclarée reste signalé.
- **ENT-06** — Encadrants, arbitres, inactifs, sélections et compétitions non nationales ne sont jamais signalés.
- **ENT-07** — Les ententes N-1 absentes de la saison sont proposées ; seules les équipes cochées sont reconduites.
- **ENT-08** — En national 2027, l'ajout comme Joueur d'un licencié d'un autre club est refusé avec `Autre_club`, puis
  accepté une fois l'entente déclarée.
- **ENT-09** — Le même licencié s'ajoute comme encadrant ; le passer ensuite Joueur est refusé.
- **ENT-10** — Aucun contrôle en 2026, en régional, ni pour une sélection.
- **ENT-11** — Une copie de feuille passe Inactif le joueur d'un autre club sans entente.
- **ENT-12** — Le classement des clubs lit les mêmes ententes ; toute modification marque un classement calculé comme périmé.
- **ENT-13** — La fusion d'équipes conserve les ententes.

## 8. Hors périmètre

- La feuille d'un **match** : seuls les inscrits de la feuille de présence y entrent, mais le statut y est modifiable
  sans contrôle « joueur en règle » (tous critères confondus, comportement antérieur).
- L'historique des clubs d'un licencié (mutation en cours de saison) : KPI ne lit que le club actuel du PCE.
