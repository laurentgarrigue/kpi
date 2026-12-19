# Étude — se passer d'un événement KPI : QR codes, suivi app2, scoring en direct

**Statut** : étude (19/12/2026). Suites décidées le 19/12/2026 : guide utilisateur sur l'existant
([DOC/user/EVENTS.md](../../user/EVENTS.md)) et QR codes de portée compétition
([FEATURE_COMPETITION_QR_CODES.md](../../specs/FEATURE_COMPETITION_QR_CODES.md)).
**Question du propriétaire** : pour le suivi en direct du public (QR codes, app2) et la table de marque en direct,
peut-on se passer d'un événement et travailler à la compétition ou à la journée ?

## 1. Réponse courte

| Besoin | Sans événement aujourd'hui ? | Pour s'en passer | Effort |
|---|---|---|---|
| Pages publiques (app3) d'une compétition, d'une journée | ✅ oui | rien | — |
| Calendrier ICS | ✅ oui (par compétition) | rien | — |
| Contexte de travail, droits, contrôle équipement, présence | ✅ oui | rien | — |
| QR codes d'affichage (PDF) | ❌ non | un document « QR codes » de portée compétition (± journée) | faible |
| app2 : suivre une journée | ⚠️ à moitié (API prête, sélecteur caché, championnat seulement) | réafficher le mode, ou une vraie route `/gameday/{id}` | faible à moyen |
| app2 : suivre une seule compétition | ⚠️ par son groupe + filtre de catégorie | routes `competition` dans app2 | moyen |
| Console de marque en direct | ✅ oui, match par match | rien | — |
| Enchaînement des matchs d'un terrain (console) | ✅ oui, dans la journée | rien | — |
| Incrustation (nouvelle page `/live/overlay`) | ❌ non (événement + terrain) | mode « match unique », ou portée « journée + terrain » | moyen / élevé |
| Incrustations legacy, TV, worker du cache | ❌ non | ne pas adapter : remplacés par le lot 4 | — |

L'événement reste nécessaire tant qu'il s'agit d'**enchaîner automatiquement des matchs de compétitions différentes
sur un même terrain** (tournoi multi-catégories) : seul l'événement dit quelles journées partagent le terrain. Pour une
compétition seule (ou une journée), les points 3 et 4 du guide peuvent devenir accessibles sans événement à un coût
raisonnable, sauf l'incrustation automatique par terrain.

## 2. QR codes d'affichage

**Aujourd'hui** : `qrcodes` et `qrcode-app` (`src/Pdf/Event/EventQrCodesDocument.php`) exigent `event` et
pointent vers app3 `/events/{id}/games` et `/progress`, et vers app2 `/event/{id}`.

**Ce qui existe déjà sans événement** :
- app3 : `/competitions/{saison}/{code}/games|progress|pitches|ranking`, et l'onglet Matchs accepte `?gameday=`
  (championnat) et `?day=` (`ResultsGamesTab.vue`) : l'adresse d'une journée existe donc déjà.
- app2 : `/group/{saison}/{groupe}` et `/event/{idJournée}` (voir § 3).
- Les PDF publics portent déjà un QR code de pied vers la page app3 équivalente (`PdfContent::publicPath`, utilisé
  par le classement).
- Le QR code d'app2 (`EventQrCode.vue`) gère déjà l'événement **et** le groupe.

**Pour s'en passer** : rendre `EventQrCodesDocument` paramétrable par portée (événement, ou `season` +
`competition` [+ `gameday`]) et produire les liens app3 de la compétition (± `?gameday=`). Le suivi analytique
(`evt-{id}`) prend une étiquette `cmp-{code}` / `day-{id}`. Petit lot : une portée de plus, ses tests, une entrée
dans le catalogue des documents d'app4.

## 3. app2 : suivre une journée, une compétition

**Journée** — déjà prévu côté API, par un contrat historique : un identifiant **≥ 3000** passé à `/event/{id}`,
`/event/{id}/games`, `/charts`, `/team/.../stats|medals` désigne une **journée** (`EventScopeFactory`,
`GamedayScope`), et `/events/champ` liste les journées. Limites :
- seules les journées de **championnat** (`Code_typeclt = 'CHPT'`), publiées, de la saison active ;
- le mode `champ` n'a plus de bouton dans `EventSelector` (seuls « Groupe » et « Événement ») : on n'y arrive que
  par un lien direct ou un QR code ;
- la convention ≥ 3000 suppose que tous les `kp_evenement.Id` restent < 3000 et tous les `kp_journee.Id` ≥ 3000.
  **Vérifié en prod le 19/12/2026** : `MAX(kp_evenement.Id) = 249` (marge confortable), mais
  `MIN(kp_journee.Id) = 1` : **les journées d'identifiant < 3000 (anciennes saisons) sont lues comme des
  événements** — la convention est fausse pour elles et ne doit plus servir à de nouveaux liens (QR codes compris).

Options : (a) réafficher un troisième mode « Journée » (faible, mais hérite de la convention fausse pour les anciennes
journées et du « CHPT seulement ») ; (b) une route explicite `/gameday/{id}` dans api2 et app2, sans le seuil 3000, ouverte à tout
type de compétition (moyen, et l'occasion de retirer la convention).

**Compétition seule** — app2 suit un **groupe** sur la saison (`/group/{saison}/{groupe}/games|charts`) puis filtre
par catégorie côté client. `CompetitionScope` existe dans api2 (pages app3, médailles) mais app2 n'a pas de route
`competition`. Faisable (routes games/charts/stats par compétition + un mode du sélecteur) : effort moyen. Utile
surtout pour un tournoi d'une seule compétition dont le groupe contient d'autres compétitions.

### 3.1 Renuméroter les journées à partir de 10000 ? (question du 19/12/2026)

**Données relevées en prod** : les journées d'identifiant ≤ 3000 vont jusqu'à la saison 2017 ;
`MAX(Id) WHERE Id < 20085061` = **10211** ; au-dessus, la plage reprend à **20085061**. Les identifiants ne sont pas
auto-incrémentés : `MyBdd::GetNextIdJournee` et api2 (`AdminGamedaysController`, `AdminCompetitionCopyController`)
prennent `MAX(Id) + 1` **sous 19000001**, la plage haute (≥ 19000001) est réservée à un autre usage historique.

**Ce qu'il faudrait réécrire** (aucune clé étrangère déclarée : tout à la main, en une transaction) :
- colonnes : `kp_match.Id_journee`, `kp_evenement_journee.Id_journee`, `kp_competition_equipe_journee.Id_journee`,
  `kp_card_suspension.journee_id`, `kp_journal.Journees` ;
- valeurs textuelles : `kp_designation.perimetre_id` et `kp_report.perimetre_id` (portée `JOURNEE`), filtres de
  journées des comptes et des mandats (listes séparées par des virgules) ;
- **adresses publiées hors de KPI**, qu'aucune migration n'atteint : calendriers abonnés `/gameday/{id}.ics`,
  liens `?gameday=` du site public, liens partagés d'app2, préférences d'app2 enregistrées dans les navigateurs,
  historique Matomo. Il faudrait une table de correspondance ancien → nouveau et des redirections, à garder
  indéfiniment.

**« À partir de 10000 »** entre en collision avec les journées 10000 à 10211 existantes : il faudrait partir
au-dessus du maximum courant, et le générateur continuerait de toute façon après.

**Recommandation : ne pas renuméroter.** Le seul problème est la convention « ≥ 3000 » d'app2, et il ne touche que
des journées des saisons ≤ 2017, qu'app2 ne propose jamais (le mode `champ` ne liste que la saison active) : il
faudrait un lien tapé à la main vers une vieille journée pour tomber dessus. La route explicite `/gameday/{id}`
(§ 3, option b) supprime la convention sans rien casser, pour un coût bien moindre.

**Constat annexe (à vérifier)** : `SeasonOperationsService::getNextJourneeId` prend `MAX(Id) + 1` **sans** le filtre
`< 19000001` ; s'il a servi, il a créé des journées dans la plage haute (`SELECT COUNT(*), MAX(Id) FROM kp_journee
WHERE Id >= 19000001;` le dira). À aligner sur les autres générateurs (correctif à part).

## 4. Scoring en direct

**Console de marque (app4 `games/[id]/scoreboard`)** : tout est rangé **par match** (`scoring_live_state`,
`_event`, `_clock`… clés `id_match`). Sans événement, les publications Mercure partent sur
`/scoring/match/{id}/…` au lieu de `/scoring/event/{e}/pitch/{p}/…` (`ScoringLiveService::topicBase`), et le
« match suivant sur ce terrain » se replie sur **la même journée** (`ScoringController` `next/{matchId}`). La table
de marque fonctionne donc déjà sans événement.

**Incrustation (`/live/overlay?event=&pitch=&token=`)** : liée à l'événement à quatre endroits :
1. le **programme du terrain** (`ScoringProgramService`, `INNER JOIN kp_evenement_journee`) choisit le match courant
   et le suivant ;
2. les **jetons d'affichage** et le JWT abonné Mercure sont limités à `/scoring/event/{e}/pitch/…` ;
3. les **réglages d'affichage** (`scoring_display_settings`) sont par `id_event` (± terrain) ;
4. l'**horloge** de l'événement (horloge simulée du worker du cache, `kp_event_worker_config`) — sans worker, heure
   réelle.

Deux voies :
- **Mode « match unique »** (`/live/overlay?match={id}&token=…`) : pas d'aiguillage, l'incrustation suit un match
  donné. Il faut un jeton de portée match, le JWT abonné sur `/scoring/match/{id}/…` **ou** le topic événement si le
  match en a un, et des réglages par défaut. Effort moyen-faible. Répond aussi à la capture du 19/12 : « tester une
  incrustation sur un match unique, sans événement, sans worker du cache d'événement actif ».
- **Portée « journée + terrain »** : généraliser programme, jetons, réglages et topics à une portée (événement *ou*
  journée). Effort élevé, touche tout le lot 4, et ne couvre pas le tournoi multi-catégories (plusieurs journées sur
  un terrain), qui garde besoin de l'événement.

⚠️ Le plan de déploiement du scoring (SCORING_ROLLOUT_CHECKLIST.md) interdit d'ouvrir un nouveau lot avant R1/R2 :
l'une ou l'autre voie attend la validation des lots 1–3, et le lot 4 n'a jamais tourné dans OBS.

**Legacy** : les incrustations actuelles, le panneau TV et le worker du cache (`event{e}_pitch{p}.json`) sont
**par événement** ; ils seront remplacés, pas adaptés.

## 5. Recommandation pour le guide utilisateur

1. Écrire le guide **sur l'existant** : un événement est nécessaire pour les QR codes d'affichage, le suivi app2 d'un
   tournoi, le streaming et les incrustations ; il ne l'est pas pour les pages publiques, le calendrier, la table de
   marque, le contexte de travail ni les droits.
2. Si l'on veut baisser la barrière, par ordre de rapport utilité / coût :
   1. QR codes de portée compétition (± journée) — petit lot, indépendant du scoring ;
   2. app2 : route explicite `/gameday/{id}` (et retrait de la convention ≥ 3000) ;
   3. incrustation « match unique » — après R1/R2 ;
   4. app2 par compétition, puis éventuellement la portée « journée + terrain » des incrustations.
3. Chaque lot retenu passe par une spec (spec first) ; le guide est mis à jour à la livraison.
