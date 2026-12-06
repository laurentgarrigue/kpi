# Étude — Saisie d'un match à plusieurs postes (secrétaire, chronométreurs, statisticien)

> **Statut** : **à l'étude**, aucune ligne de code engagée (v1, 2026-12-06). Pas de développement avant la
> porte de validation **R1/R2** de la [checklist de déploiement du scoring](SCORING_ROLLOUT_CHECKLIST.md)
> (CLAUDE.md : « Do not open a new lot before R1/R2 »).
>
> **Contexte** : console Scoring d'app4 ([PAGE_SCORING.md](../../specs/PAGE_SCORING.md)), tirs et arrêts
> (§0.19, interrupteur T9 du bloc Paramètres › Saisie), côtés du terrain (§0.18), étude des statistiques
> étendues ([SCORING_EXTENDED_STATS_STUDY.md](SCORING_EXTENDED_STATS_STUDY.md), contraintes C2 et C3).
> **Terminologie** : « poste » = un appareil (ordinateur, tablette) ouvert sur la console d'un match ;
> « fait de jeu » = but, carton (PAGE_SCORING §0.4).

---

## 1. Objectif

Permettre de tenir **un même match à deux ou trois postes**, chacun ne commandant que **sa part** de la
table de marque, le reste étant affiché **en lecture seule** et à jour en direct :

- le **secrétaire** : faits de jeu (buts, cartons) ;
- le **chronométreur** : chrono de jeu (et pénalités, voir §2) ;
- le **chronométreur de tir** : chronomètre de tir ;
- un **statisticien** : tirs et arrêts.

Le réglage se fait **sur chaque appareil**, dans **Paramètres › Saisie**, et y est **mémorisé**. Un poste
seul continue de tout faire, comme aujourd'hui.

## 2. Ce que dit le règlement

Règlement sportif FFCK Kayak-Polo 2023-2026 (mise à jour de décembre 2023) :

| Article | Texte (extrait) | Conséquence pour les postes |
|---|---|---|
| **RP KAP 10.2** | « La table de marque est composée de : un secrétaire de table de marque, un chronométreur du temps de jeu, un chronométreur du temps d'action de but pour les compétitions où cette règle est appliquée. » | **trois rôles distincts** ; le chronomètre de tir n'est obligatoire que sur certaines compétitions |
| **RP KAP 10.2.1** | Le secrétaire doit « consigner les détails du match (buts, cartons et justifications) », noter les joueurs concernés, l'heure de début et de fin, « disposer éventuellement des moyens permettant une gestion de match informatisée » | **faits de jeu**, coup d'envoi et clôture |
| **RP KAP 10.2.2** | Le chronométreur du temps de jeu doit « chronométrer le match », « signaler la fin de chaque période de jeu par un signal sonore », « **contrôler le temps d'expulsion des joueurs** », « contrôler le temps d'action de but à l'aide d'un affichage électronique » | **chrono de jeu, fins de période et pénalités** ; il **tient aussi le chronomètre de tir** quand il n'y a pas de chronométreur dédié |
| **RP KAP 10.2.3** | Le chronométreur du temps d'action de but « est en charge de gérer **spécifiquement** le chronomètre lié au temps d'action de but » | **chronomètre de tir seulement** (cohérent avec la contrainte C2 de l'étude des stats) |
| **RP KAP 21.2.1** | Les deux chronométreurs sont fournis par l'équipe « Arbitre 1 » ; le secrétaire par la structure organisatrice (RP KAP 21.1.1) | en compétition nationale, **trois personnes différentes** |

**Le chrono de jeu va donc au chronométreur du temps de jeu, jamais au chronométreur de tir.** Aucun
article n'autorise ni n'interdit au secrétaire de **cumuler** le chrono de jeu : en pratique (petites
compétitions, tables réduites) c'est courant, et la console doit le permettre. **Point qui change la
première ébauche** : les **pénalités** (temps d'expulsion) relèvent du **chronométreur**, pas du secrétaire.

> **À vérifier** : le règlement **ICF** (2025), chapitre des officiels, n'a pas été relu ; les sources
> secondaires décrivent la même répartition (scorekeeper / timekeeper / shot clock). Le texte FFCK cité
> est celui de 2023-2026 ; vérifier l'édition en vigueur au moment du développement.

## 3. Ce qui existe déjà

- **Plusieurs postes sur un même match** : chaque console s'abonne au match par Mercure ; à chaque
  message, elle **relit l'état canonique** (`GET /admin/scoring/state`, 304 si rien n'a changé), puis
  les tirs et arrêts. C'est ce qui permet déjà la **reprise sur un autre terminal** sans arrêter le jeu
  (PAGE_SCORING, « Reprise d'un match en cours »).
- **Horloges resynchronisées depuis le serveur** (chrono de jeu, chronomètre de tir, pénalités,
  pauses), à quelques dixièmes près.
- **Données déjà séparées par rôle** : horloges (`scoring_live_clock`), faits (`scoring_live_event`),
  tirs et arrêts (`scoring_live_stat`), commandes du chronomètre de tir (`scoring_live_shotclock_log`).
  Chaque poste écrirait dans **son** domaine : peu de risques de conflit d'écriture.
- **Un réglage par appareil** dans Paramètres › Saisie (interrupteur Tirs et arrêts, T9).

## 4. Proposition : « Ce poste tient… »

Plutôt que des rôles figés, le bloc **Saisie** liste les **responsabilités**, à cocher sur chaque poste.
Une table réduite **cumule** en cochant plusieurs cases ; un poste seul les coche toutes.

| Case | Comprend | Par défaut |
|---|---|---|
| **Faits de jeu** (secrétaire) | buts, cartons, motifs ; coup d'envoi (avec la vérification des côtés, D15), clôture et réouverture ; mode score seul | ☑ |
| **Chrono de jeu** (chronométreur) | démarrer / arrêter, ajustements, **périodes**, pauses, **pénalités**, **signal de fin de période** | ☑ |
| **Chronomètre de tir** | 60 s gauche / droite, 40 s, arrêt, **signal du chronomètre de tir** ; inversion des côtés (D4) | ☑ |
| **Tirs et arrêts** (statisticien) | boutons et touches Tir / Arrêt, bloc Tirs et arrêts, corrections (SHOT-18 à 21) | ☐ (remplace l'interrupteur T9) |

Les paramètres du match (officiels, compositions) restent modifiables sur tout poste qui tient les
**faits de jeu**.

### 4.1 Règles

| # | Règle | Pourquoi |
|---|---|---|
| M1 | **Ce qu'un poste ne tient pas est affiché en lecture seule** : boutons absents ou désactivés, zone marquée « Lecture seule — tenu par un autre poste ». Les touches clavier correspondantes ne font rien et ne sont ni listées dans Raccourcis clavier, ni imprimées sur les boutons. | un clic qui ne fait rien doit se voir avant d'être tenté |
| M2 | **Les signaux sonores** ne sonnent que sur le poste qui tient l'horloge correspondante (fin de période sur le poste du chrono de jeu, fin du temps d'action de but sur celui du chronomètre de tir). | deux buzzers décalés de quelques dixièmes sèment le doute sur le bassin |
| M3 | **Le temps d'un fait de jeu** suit le chrono **affiché** (resynchronisé), comme aujourd'hui, sur le poste du secrétaire. | le secrétaire n'a pas la main sur le chrono mais date les faits |
| M4 | **L'équipe d'un tir ou d'un arrêt** vient de la **possession partagée** (prérequis P1), quel que soit le poste qui a tapé le 60 s. | sans elle, le poste du statisticien n'a jamais d'équipe |
| M5 | **Au moins un poste doit tenir chaque horloge.** Si aucun poste connecté ne tient le chrono de jeu (ou le chronomètre de tir, sur une compétition qui l'applique), un bandeau l'indique sur tous les postes, avec « Prendre la main ». | une table où personne ne tient le chrono ne doit pas passer inaperçue |
| M6 | **Deux postes peuvent cocher la même case** (relève, panne) ; un bandeau prévient « Le chrono de jeu est aussi tenu par un autre poste ». Pas de verrou exclusif. | la résilience (reprise sur un autre terminal) prime ; un verrou bloquerait la reprise si le poste d'origine est tombé |
| M7 | **Le réglage est ergonomique, pas une sécurité** : le serveur accepte toujours toute écriture d'un utilisateur autorisé sur le match. | tous les postes sont tenus par des officiels de la table ; un seul poste doit pouvoir tout reprendre |
| M8 | **Le poste du secrétaire** voit en permanence le chrono, le chronomètre de tir et les pénalités (lecture seule), comme le **tableau de score**. | il doit dater les faits et signaler les cumuls de cartons à l'arbitre (RP KAP 10.2.1) |

## 5. Prérequis techniques

| # | Prérequis | Pourquoi | Ampleur |
|---|---|---|---|
| **P1** | **Possession partagée** : la dernière commande 60 s (côté, période) est renvoyée dans `GET /admin/scoring/state` et diffusée en direct ; la console la lit au lieu de sa mémoire locale (`lastPossession`). | aujourd'hui seul le poste qui tape le 60 s connaît la possession : sur un autre poste, tous les tirs sortent « équipe ? ». `GET /admin/scoring/possession` ne sert que la reconstruction après match | api2 + app4, petit |
| **P2** | **Anti-écho par émetteur** : chaque écriture porte l'identifiant du poste ; un poste n'ignore que **ses** messages. | l'anti-écho actuel ignore **tout** message pendant 2 s après une écriture locale : un statisticien qui saisit souvent recevrait les buts du secrétaire en retard | api2 (contrat d'écriture) + app4, moyen |
| **P3** | **Lecture seule** (bandeau) et masquage par responsabilité dans la console (boutons, touches, touches imprimées, Raccourcis clavier). | M1 | app4, moyen (beaucoup de points de branchement) |
| **P4** | **Présence des postes** (qui est connecté et ce qu'il tient), pour M5 et M6 : battement de cœur léger, ou abonnements Mercure. | sans elle, M5/M6 ne sont pas possibles | api2 + app4, à étudier |
| **P5** | **Signaux sonores conditionnés** (M2). | — | app4, petit |

**Ordre conseillé** : P1 (utile même à un seul poste qui tape le 60 s sur un pavé déporté branché à un
autre ordinateur), puis P3 + P5 (le cœur de la fonction), P2, enfin P4 (bandeaux M5/M6).

## 6. Critères d'acceptation (provisoires)

| # | Étant donné | Quand | Alors |
|---|---|---|---|
| **MULTI-01** | un appareil neuf | j'ouvre Paramètres › Saisie | Faits de jeu, Chrono de jeu et Chronomètre de tir sont cochés, Tirs et arrêts décoché ; la console se comporte comme aujourd'hui |
| **MULTI-02** | un poste qui ne tient que les faits de jeu, match en cours | je regarde la console et j'appuie sur `Espace` puis `/` | le chrono et le chronomètre de tir s'affichent et défilent, sans boutons de commande, marqués « Lecture seule » ; les touches ne font rien ; je saisis un but, il est daté au temps affiché |
| **MULTI-03** | poste 1 = chrono de jeu + chronomètre de tir, poste 2 = faits de jeu | le poste 1 lance le chrono ; le poste 2 saisit un but | le poste 2 voit le chrono partir (à quelques dixièmes) ; le poste 1 voit le but et le score en moins de 2 s |
| **MULTI-04** | poste 1 = chronomètre de tir, poste 3 = tirs et arrêts | le poste 1 tape `/` (60 s gauche, A à gauche), puis le poste 3 tape `T` | le tir est attribué à A sur le poste 3 (possession partagée, P1) |
| **MULTI-05** | trois postes, la fin de période arrive | — | le signal de fin de période ne sonne que sur le poste qui tient le chrono de jeu |
| **MULTI-06** | un poste « faits de jeu » seul connecté, match en cours | — | un bandeau « Personne ne tient le chrono de jeu » propose « Prendre la main » ; un clic coche Chrono de jeu sur ce poste |
| **MULTI-07** | deux postes cochent Chrono de jeu | — | chacun affiche « Le chrono de jeu est aussi tenu par un autre poste » ; les deux peuvent le commander |
| **MULTI-08** | le statisticien saisit un tir toutes les 3 s | le secrétaire saisit un but | le but apparaît sur le poste du statisticien en moins de 2 s (anti-écho par émetteur, P2) |
| **MULTI-09** | un poste qui ne tient pas les pénalités | un carton jaune est saisi ailleurs | la pénalité apparaît et décompte sur ce poste, sans bouton pour la modifier |

## 7. Risques

- **Réseau du bassin** : trois postes doublent le trafic Mercure ; un poste qui perd la connexion
  affiche des données périmées. Le bandeau « Connexion perdue » existe ; à éprouver sur une vraie
  journée.
- **Décalage entre postes** : les horloges sont resynchronisées à quelques dixièmes ; un fait daté
  par le secrétaire peut différer d'un dixième du chrono du chronométreur. Acceptable (le temps d'un
  fait est à la seconde sur la feuille).
- **Mauvais réglage d'un poste** (personne ne tient le chrono) : traité par M5.
- **Formation** : trois personnes à la même console ; le réglage par défaut (tout coché) évite de
  casser les habitudes d'une table à un seul poste.

## 8. Questions ouvertes

| # | Question |
|---|---|
| Q1 | Les **périodes** (passage M1 → M2, prolongations) : chronométreur (fin de période, RP KAP 10.2.2) ou secrétaire (feuille) ? Proposition : chronométreur. |
| Q2 | Le **coup d'envoi** et la **vérification des côtés** (D15) : secrétaire seul, ou aussi le chronométreur de tir, dont les touches dépendent des côtés ? |
| Q3 | L'**inversion manuelle des côtés** (D4) : chronomètre de tir seul, ou aussi faits de jeu (le secrétaire voit le bandeau D11 « côtés inversés ? ») ? |
| Q4 | Faut-il un **verrou** optionnel (« ce poste seul tient le chrono ») pour les compétitions nationales, ou les bandeaux M5/M6 suffisent-ils ? |
| Q5 | Le **règlement ICF** confirme-t-il la même répartition (pénalités au timekeeper) ? |
| Q6 | La **présence** (P4) : battement de cœur api2 ou abonnements du hub Mercure (API de présence) ? |
