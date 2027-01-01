# Spécification - Incrustation directe (sans événement ni worker)

> **Statut : 📝 PROPOSITION (2027-01-01)**, à valider avant tout code. Points à trancher : § 9.
> Complète [PAGE_INCRUSTATION.md](PAGE_INCRUSTATION.md) et [PAGE_SCORING.md](PAGE_SCORING.md), sans modifier le
> fonctionnement par événement.

## 1. Objectif

Depuis la vue **Paramètres** de la console Scoring, envoyer le match chargé vers une incrustation vidéo :

- **tester** une incrustation sans événement, sans match daté du jour, sans worker ni jeton à créer ;
- **diffuser au dernier moment** une rencontre modeste : un **lien unique par terrain**, donné une fois à la régie, affiche
  le match que la table de marque décide d'envoyer.

## 2. Principe : le canal direct

Un **canal direct** est une case « terrain → match envoyé », sans lien avec un événement. La console remplit la case,
l'incrustation affiche ce qu'elle contient.

| | Par événement (existant, inchangé) | Canal direct (nouveau) |
|---|---|---|
| URL | `/live/overlay?event=236&pitch=2&token=…` | `/live/overlay?pitch=2` |
| Choix du match | calculé : date, heure, statut | **décidé** par la table |
| Conditions sur le match | événement, date du jour, publié, terrain | aucune |
| Verrou | jeton d'affichage | canal **actif** + envoi explicite + expiration |
| Temps réel | outbox, publiée par le conteneur `event-cache-worker` | signal Mercure envoyé par api2 |

**La présence de `event` dans l'URL choisit le mode.** Une URL sans `event` est aujourd'hui toujours refusée : aucun lien
en service ne change de sens.

## 3. Règles

| # | Règle |
|---|---|
| R1 | Le nom du canal vaut par défaut le terrain du match (`1` si vide). Il est modifiable : 1 à 20 caractères parmi `a-z`, `0-9`, `-`. `bastia-1` évite donc une collision entre deux rencontres simultanées. |
| R2 | Un canal porte **un seul match**. Envoyer un autre match le remplace, sans changer le lien. |
| R3 | Si le canal porte un **autre match non terminé**, l'envoi demande confirmation en nommant ce match et l'heure d'envoi. |
| R4 | **Arrêter** rend le canal inactif : l'incrustation devient vide, le lien reste valable pour le prochain envoi. |
| R5 | Un canal **expire 12 h** après le dernier envoi : un lien oublié ne diffuse pas indéfiniment. |
| R6 | Date, publication, événement et terrain du match ne sont **jamais** contrôlés. |
| R7 | Match « En attente » : présentation du match. « En cours » : score et chronos. « Terminé » : score final, jusqu'à l'envoi suivant ou l'arrêt. |
| R8 | Canal inactif, expiré ou inconnu : page vide et transparente, qui s'anime seule au prochain envoi. |

## 4. Droits et activation

- Nouveau droit `scoring.directOverlay` dans `sources/app4/utils/permissions.ts` : **profil 1**. Même règle côté api2
  (voter dédié), en plus de l'accès au match déjà contrôlé par la console.
- **Lot 1** : pour le profil 1, envoyer **active** le canal. Aucune action préalable.
- **Lot 2, ouverture à d'autres profils** : le profil 1 active un canal (TV → Incrustations) pour une durée choisie ; les
  profils autorisés envoient leurs matchs **uniquement vers un canal déjà actif**. L'activation devient l'interrupteur
  amont, sans changer le modèle de données.

## 5. Interface (console, vue Paramètres)

Bloc **« Incrustation directe »**, visible avec `scoring.directOverlay`, accompagné de `<RightsBadge>` :

- champ **Canal**, pré-rempli avec le terrain ;
- état : « Rien à l'antenne », « Ce match est à l'antenne », ou « À l'antenne : match 12, A - B » ;
- boutons **Envoyer ce match** / **Arrêter** ;
- **Ouvrir l'incrustation** (nouvel onglet, fond `magenta` pour la visualiser) et **Copier le lien** (fond transparent,
  pour OBS).

En mode direct, `blocks` vaut par défaut `score,clock,shotclock,penalty,next` : le lien court suffit. Les autres paramètres
(`skin`, `bg`, `lang`…) restent utilisables.

## 6. Conception technique

**Données** : migration Doctrine, table `scoring_direct_display` (`channel` clé primaire, `id_match`, `active`, `sent_by`,
`sent_at`, `expires_at`). L'ajouter aux tables suivies par `MatchRenumberer`.

**api2**

| Route | Accès | Rôle |
|---|---|---|
| `GET /admin/scoring/direct/{channel}` | droit § 4 | occupation du canal |
| `PUT /admin/scoring/direct/{channel}` | droit § 4 | envoi `{matchId, force}` ; **409** avec l'occupant (R3) |
| `DELETE /admin/scoring/direct/{channel}` | droit § 4 | arrêt |
| `GET /scoring/direct/{channel}` | public | programme **et** état en une réponse, avec `ETag` et JWT d'abonné limité à ce canal |

La réponse publique garde la forme de `/scoring/program` et `/scoring/state` : `overlay.vue` ne change que sa source de
données. Pour un match « En attente », `next` contient le match lui-même, ce qui affiche le bloc de présentation existant.
Envois et arrêts sont journalisés.

**Temps réel sans worker** : l'incrustation recharge déjà l'état complet à chaque message. Un **signal sans contenu**
suffit donc :

1. `ScoringLiveService` note les matchs modifiés pendant la requête ;
2. après la réponse (`kernel.terminate`), si le match est sur un canal actif, api2 publie un message `program` sur
   `/scoring/direct/{channel}/program` ;
3. un échec est journalisé et n'affecte jamais la saisie. L'incrustation directe se resynchronise aussi toutes les 10 s
   (304 si rien n'a changé), contre 5 min en mode événement.

L'outbox et son ordre de publication ne sont pas touchés. La liste des matchs modifiés est remise à zéro entre deux
requêtes (`ResetInterface`), car FrankenPHP garde les services en mémoire.

## 7. Critères d'acceptation

| # | Étant donné | Quand | Alors |
|---|---|---|---|
| DIR-01 | un match sans événement, non publié, daté de l'an dernier | le profil 1 l'envoie sur le canal `2` | `/live/overlay?pitch=2` l'affiche |
| DIR-02 | le conteneur `event-cache-worker` arrêté | un but est saisi | le score change en 2 s au plus |
| DIR-03 | l'incrustation ouverte sur un canal vide | un match y est envoyé | il apparaît sans rechargement |
| DIR-04 | un match à l'antenne | un autre est envoyé sur le même canal | le lien inchangé affiche le nouveau |
| DIR-05 | un autre match non terminé sur le canal | j'envoie le mien | 409, confirmation, puis remplacement si je confirme |
| DIR-06 | un match à l'antenne | j'arrête, ou 12 h passent | l'incrustation devient vide |
| DIR-07 | un profil 2 à 10 | il ouvre Paramètres, ou appelle l'API | bloc absent, 403 |
| DIR-08 | deux canaux actifs | un but sur l'un | l'autre ne reçoit rien ; son JWT ne permet pas d'écouter le premier |
| DIR-09 | le hub Mercure arrêté | je saisis à la console | la saisie réussit ; l'incrustation suit en 10 s environ |
| DIR-10 | une URL avec `event` | avec, puis sans jeton valide | comportement actuel inchangé (affichage, puis 401) |

## 8. Lots

1. **Lot 1** : table, routes, signal, mode direct de l'incrustation, bloc Paramètres, profil 1.
2. **Lot 2** : activation en amont par le profil 1, ouverture à d'autres profils.
3. **Lot 3, si utile** : « suivre cette console », qui envoie automatiquement chaque match chargé.

## 9. Points à trancher

| # | Question | Proposition |
|---|---|---|
| Q1 | Un lien **sans jeton** contredit la décision de [PAGE_INCRUSTATION.md § 11bis](PAGE_INCRUSTATION.md) (« le jeton est le vrai verrou »). | L'accepter **pour le canal direct seulement**. Le lien étant devinable, quiconque le connaît voit le match à l'antenne, même non publié, mais jamais un match qui n'a pas été envoyé. Le mode événement garde son jeton. |
