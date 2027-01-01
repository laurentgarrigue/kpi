# Spécification - Incrustation directe (sans événement ni worker)

> **Statut : lot 1 codé (2027-01-01), à valider en dev** ; lot 2 non commencé. Décisions : § 9.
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
| URL | `/live/overlay?event=236&pitch=2&token=…` | `/live/overlay?pitch=corbeil-essonnes-1` |
| Choix du match | calculé : date, heure, statut | **décidé** par la table |
| Conditions sur le match | événement, date du jour, publié, terrain | aucune |
| Verrou | jeton d'affichage | canal **actif** + envoi explicite + expiration |
| Temps réel | outbox, publiée par le conteneur `event-cache-worker` | signal Mercure envoyé par api2 |

**La présence de `event` dans l'URL choisit le mode.** Une URL sans `event` est aujourd'hui toujours refusée : aucun lien
en service ne change de sens.

## 3. Règles

| # | Règle |
|---|---|
| R1 | Le nom du canal vaut par défaut **`<lieu>-<terrain>`** (lieu de la journée), en minuscules, sans accents, mots séparés par des tirets : `corbeil-essonnes-1`. Sans lieu : le terrain seul ; sans terrain : `1`. Il est modifiable (100 caractères au plus), et toute écriture est ramenée à cette forme. |
| R1bis | Le nom est une **clé opaque** : il est construit à partir du lieu et du terrain, mais **jamais redécoupé**. Un tiret dans le lieu n'a donc aucun effet. |
| R2 | Un canal porte **un seul match**. Envoyer un autre match le remplace, sans changer le lien. |
| R3 | Si le canal porte un **autre match non terminé**, l'envoi demande confirmation en nommant ce match et l'heure d'envoi. |
| R4 | **Arrêter** rend le canal inactif : l'incrustation devient vide, le lien reste valable pour le prochain envoi. Un match envoyé entre-temps par une autre table reste à l'antenne. |
| R5 | Un canal **expire 12 h** après le dernier envoi **manuel** : un lien oublié ne diffuse pas indéfiniment. |
| R6 | Date, publication, événement et terrain du match ne sont **jamais** contrôlés. |
| R7 | Match « En attente » : présentation du match. « En cours » : score et chronos. « Terminé » : score final, jusqu'à l'envoi suivant ou l'arrêt. |
| R8 | Canal inactif, expiré ou inconnu : page vide et transparente, qui s'anime seule au prochain envoi. |

### 3bis. Enchaînement des matchs (2027-01-01)

Après un envoi manuel, les matchs suivants **ouverts dans la même console** (le même onglet) sont envoyés
automatiquement sur le même canal, même renommé, jusqu'à l'arrêt manuel ou l'expiration.

| Cas | Comportement |
|---|---|
| Match suivant, même lieu et même terrain | envoyé automatiquement, signalé à l'opérateur |
| Match à l'antenne encore **en cours** | confirmation : il ne quitte pas l'antenne en silence |
| Match d'un **autre lieu ou terrain** | confirmation |
| Match ouvert déjà **terminé** | jamais envoyé automatiquement : il est ouvert pour consultation ou correction |
| Canal arrêté, expiré ou repris par une autre table | rien n'est envoyé, la console cesse l'enchaînement et le signale |

Un envoi automatique **ne prolonge pas** les 12 h : une console oubliée finit par s'éteindre. Un nouvel envoi manuel
les relance.

## 4. Droits et activation

- Nouveau droit `scoring.directOverlay` dans `sources/app4/utils/permissions.ts` : **profil 1**. Même règle côté api2
  (`ROLE_SUPER_ADMIN`). Le profil 1 a accès à toutes les journées ; le lot 2 devra contrôler l'accès au match.
- **Lot 1** : pour le profil 1, envoyer **active** le canal. Aucune action préalable.
- **Lot 2, ouverture à d'autres profils** : le profil 1 active un canal (TV → Incrustations) pour une durée choisie ; les
  profils autorisés envoient leurs matchs **uniquement vers un canal déjà actif**. L'activation devient l'interrupteur
  amont, sans changer le modèle de données.

## 5. Interface (console, vue Paramètres)

Bloc **« Incrustation directe »**, visible avec `scoring.directOverlay`, accompagné de `<RightsBadge>` :

- champ **Canal**, pré-rempli avec `<lieu>-<terrain>`, ou avec le canal où ce match est déjà à l'antenne ;
- état : « Rien à l'antenne », « Ce match est à l'antenne », ou « À l'antenne : match 12, A - B » ;
- boutons **Envoyer ce match** / **Arrêter** ;
- **Ouvrir l'incrustation** (nouvel onglet, fond `magenta` pour la visualiser) et **Copier le lien** (fond transparent,
  pour OBS).

En mode direct, `blocks` vaut par défaut `score,clock,shotclock,penalty,next` et `skin` vaut `club` (noms complets) : le
lien court suffit. Tous les paramètres (`blocks`, `skin`, `bg`, `lang`…) restent utilisables.

## 5bis. Contrôle et options (app4, TV → Incrustations)

Section **« Incrustations directes »**, visible avec `scoring.directOverlay`, sans événement à sélectionner :

- **À l'antenne** : canal, match, statut, heure et auteur de l'envoi, expiration ; **Ouvrir**, **Copier le lien**,
  **Options** (règle ce canal), **Arrêter** (avec confirmation). L'envoi d'un match reste réservé à la console ;
- **Options de l'affichage** : pour **tous les canaux**, ou pour un canal déjà utilisé.

Priorité : **URL → canal → tous les canaux → défaut**. Les options survivent à l'arrêt et au changement de match, et
s'appliquent aussitôt à l'antenne, sans changer le lien.

**Toute option se choisit dans une liste** (règle valable aussi pour les incrustations par événement). Les listes sont
définies une fois, dans api2 (`App\Scoring\OverlayOptions`), qui les envoie à app4 et refuse toute autre valeur. Une valeur
enregistrée avant les listes reste proposée et acceptée tant qu'on ne la change pas.

| Option | Valeurs | Défaut direct | Défaut événement |
|---|---|---|---|
| Blocs affichés (plusieurs) | score, chrono, chronomètre de tir, pénalités, match suivant | tous | ceux du lien |
| Noms des équipes | complets, 3 premières lettres | complets | 3 premières lettres |
| Langue | français, anglais | français | français |
| Fond | transparent, magenta, vert, bleu, noir | transparent | transparent |
| Score mi-temps après, score final après | 0 s à 600 s | 5 s | 5 s |
| Durée du score final, prochain match après, durée de la présentation | 0 s à 600 s | sans objet | 120 s, 10 s, jusqu'au coup d'envoi |

Ne sont pas proposés, car sans effet à l'écran aujourd'hui : faits de jeu, compositions, style.

## 6. Conception technique

**Données** : migration Doctrine, table `scoring_direct_display` (`channel` clé primaire, `id_match`, `active`, `sent_by`,
`sent_at`, `expires_at`). L'ajouter aux tables suivies par `MatchRenumberer`. Les options sont dans `scoring_display_settings`, avec `id_event = 0` et le canal
dans `pitch` (`NULL` = tous les canaux) ; cette portée est refusée sur les routes des événements, ouvertes au profil 2.

**api2**

| Route | Accès | Rôle |
|---|---|---|
| `GET /admin/scoring/direct` | droit § 4 | canaux à l'antenne, canaux connus, options, défauts et listes |
| `PUT /admin/scoring/direct` | droit § 4 | options d'un canal connu, ou de tous (`pitch` vide) ; **400** hors liste |
| `GET /admin/scoring/direct/match/{matchId}` | droit § 4 | canal proposé pour ce match, et son occupation |
| `GET /admin/scoring/direct/{channel}` | droit § 4 | occupation du canal |
| `PUT /admin/scoring/direct/{channel}` | droit § 4 | envoi `{matchId, force}` ; **409** avec l'occupant (R3) |
| `POST /admin/scoring/direct/{channel}/follow` | droit § 4 | enchaînement `{from, matchId, force}` ; `outcome` dit ce qui a été fait (§ 3bis) |
| `DELETE /admin/scoring/direct/{channel}?matchId=` | droit § 4 | arrêt de ce match |
| `GET /scoring/direct/{channel}` | public | programme **et** état en une réponse, avec `ETag` et JWT d'abonné limité à ce canal |

La réponse publique garde la forme de `/scoring/program` et `/scoring/state` : `overlay.vue` ne change que sa source de
données. Pour un match « En attente », `next` contient le match lui-même, ce qui affiche le bloc de présentation existant.
Envois et arrêts sont journalisés.

**Temps réel sans worker** : l'incrustation recharge déjà l'état complet à chaque message. Un **signal sans contenu**
suffit donc :

1. `ScoringLiveService` signale à `ScoringDirectDisplayNotifier` les matchs modifiés pendant la requête ;
2. après la réponse (`kernel.terminate`), si le match est sur un canal actif, api2 publie un message `program` sur
   `/scoring/direct/{channel}/program` ;
3. un échec est journalisé et n'affecte jamais la saisie. L'incrustation directe se resynchronise aussi toutes les 10 s
   (304 si rien n'a changé), contre 5 min en mode événement.

L'outbox et son ordre de publication ne sont pas touchés. La liste des matchs modifiés est remise à zéro entre deux
requêtes (`ResetInterface`), car FrankenPHP garde les services en mémoire.

## 7. Critères d'acceptation

| # | Étant donné | Quand | Alors |
|---|---|---|---|
| DIR-01 | un match sans événement, non publié, daté de l'an dernier | le profil 1 l'envoie sur un canal | `/live/overlay?pitch=<canal>` l'affiche |
| DIR-02 | le conteneur `event-cache-worker` arrêté | un but est saisi | le score change en 2 s au plus |
| DIR-03 | l'incrustation ouverte sur un canal vide | un match y est envoyé | il apparaît sans rechargement |
| DIR-04 | un match à l'antenne | un autre est envoyé sur le même canal | le lien inchangé affiche le nouveau |
| DIR-05 | un autre match non terminé sur le canal | j'envoie le mien | 409, confirmation, puis remplacement si je confirme |
| DIR-06 | un match à l'antenne | j'arrête, ou 12 h passent | l'incrustation devient vide |
| DIR-07 | un profil 2 à 10 | il ouvre Paramètres, ou appelle l'API | bloc absent, 403 |
| DIR-08 | deux canaux actifs | un but sur l'un | l'autre ne reçoit rien ; son JWT ne permet pas d'écouter le premier |
| DIR-09 | le hub Mercure arrêté | je saisis à la console | la saisie réussit ; l'incrustation suit en 10 s environ |
| DIR-10 | une URL avec `event` | avec, puis sans jeton valide | comportement actuel inchangé (affichage, puis 401) |
| DIR-11 | un match à « Corbeil-Essonnes », terrain 1 | j'ouvre Paramètres | le canal proposé est `corbeil-essonnes-1` |
| DIR-12 | un match envoyé, puis terminé | j'ouvre le suivant du même terrain dans la même console | il passe à l'antenne sans action ; l'expiration ne change pas |
| DIR-13 | un canal arrêté, expiré ou repris | j'ouvre le match suivant | rien n'est envoyé, l'enchaînement cesse |
| DIR-14 | un match à l'antenne | j'ouvre un match terminé | l'antenne ne change pas |
| DIR-15 | un match à l'antenne en cours, ou un match d'un autre terrain | j'ouvre ce match | confirmation avant tout changement |
| DIR-16 | un canal à l'antenne | je change une option de tous les canaux, puis du canal | l'écran suit sans changer le lien ; le canal l'emporte sur le général, et l'URL sur les deux |
| DIR-17 | une valeur hors liste, ou un canal jamais utilisé | je l'enregistre par l'API | 400, rien n'est enregistré |
| DIR-18 | des canaux à l'antenne | j'ouvre TV → Incrustations | ils sont listés sans événement ; « Arrêter » demande confirmation puis vide l'écran |
| DIR-19 | deux noms de longueurs très différentes, ou un score 12 - 8 | le bandeau s'affiche | le tiret du score est au centre de l'écran, les deux moitiés ont la même largeur, chaque nom est à la même distance de ses points |
| DIR-20 | deux équipes avec logo | le bandeau s'affiche | chaque logo est entre le nom et les points ; à défaut de logo d'équipe : logo du club, puis drapeau de la nation |
| DIR-21 | une seule équipe avec logo, puis aucune | le bandeau s'affiche | la case de l'autre reste vide (score centré) ; sans aucun logo, pas de case |
| DIR-22 | un fichier de logo introuvable | le bandeau s'affiche | traité comme une équipe sans logo, jamais d'image cassée à l'antenne |

## 8. Lots

1. **Lot 1** : table, routes, signal, mode direct de l'incrustation, bloc Paramètres, enchaînement, contrôle et options dans TV, profil 1.
2. **Lot 2** : activation en amont par le profil 1, ouverture à d'autres profils.

## 9. Décisions du propriétaire

| # | Décision | Date |
|---|---|---|
| D1 | **Lien sans jeton, pour l'incrustation directe seulement** : exception à [PAGE_INCRUSTATION.md § 11bis](PAGE_INCRUSTATION.md). Le lien est devinable : quiconque le connaît voit le match à l'antenne, même non publié, mais jamais un match qui n'a pas été envoyé. Le mode événement garde son jeton. | 2027-01-01 |
| D2 | Canal nommé par défaut `<lieu>-<terrain>`, pour limiter les collisions entre rencontres simultanées. | 2027-01-01 |
| D3 | Enchaînement automatique des matchs de la même console, jusqu'à l'arrêt manuel ou l'expiration (§ 3bis). | 2027-01-01 |
| D4 | Options réglées dans TV → Incrustations (pas de modale dans la console), choisies dans des **listes fermées** chaque fois que possible. | 2027-01-01 |
