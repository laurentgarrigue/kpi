# Quand créer un événement

**Pour qui** : profils 1 et 2 (création, page **Référentiels › Événements** de l'admin), et les organisateurs qui
leur demandent d'en créer un. Étude technique : [EVENT_OPTIONAL_FEASIBILITY.md](../developer/in-progress/EVENT_OPTIONAL_FEASIBILITY.md).

## Ce qu'est un événement

Un **événement** est un **rassemblement** : un même lieu, des dates qui se suivent (souvent 2 à 5 jours), une même
équipe d'organisation. Il regroupe des **journées / phases**, qui peuvent venir de **compétitions différentes**,
même de groupes différents (exemple : les finales des championnats de France, qui réunissent plusieurs divisions et
catégories).

Il ne remplace pas la compétition : chaque compétition garde ses équipes, ses matchs et son classement. L'événement
les **réunit** pour le public, la diffusion et l'organisation sur place. Partout dans KPI, il se reconnaît à son
pictogramme, le **billet étoilé**.

## Créer un événement quand…

| Situation | Pourquoi l'événement est nécessaire |
|---|---|
| **Streaming, incrustations vidéo** | Les incrustations (scores, chronos, présentation du match suivant) suivent un **terrain d'un événement** : elles passent seules d'un match à l'autre. Le panneau TV et le cache d'événement fonctionnent aussi par événement. |
| **Plusieurs compétitions sur le même site** (et surtout de groupes différents) | L'événement les montre ensemble : une page publique, un programme, un agenda. Une table de marque enchaîne les matchs de son terrain même quand ils appartiennent à des compétitions différentes. |
| **Suivi en direct par le public sur place** | Les **affiches à QR codes** (« QR codes », « QR code de l'application ») se tirent pour un événement, et l'application résultats en direct (app2) suit un tournoi par son événement. |
| **Plusieurs terrains tenus en direct** | Les terrains d'un événement sont la base de l'enchaînement automatique des matchs à l'écran et des réglages d'affichage. |
| **Une vitrine pour le rassemblement** | Page de l'événement sur le site public, calendrier à s'abonner, programme PDF de tous les matchs, médailles des équipes sur l'événement. |
| **Une équipe locale à qui donner des droits limités** | Un compte ou un mandat peut être limité à un ou plusieurs événements. |

## Inutile de créer un événement pour…

- **Une journée ordinaire de championnat** sans diffusion, sans affichage sur place : la compétition suffit.
- **Les pages publiques** d'une compétition (matchs, terrains, déroulement, classement, stats) et son **calendrier**
  à s'abonner : elles existent sans événement.
- **La table de marque en direct** : elle fonctionne match par match ; sans événement, le « match suivant » est cherché
  dans la même journée.
- **Le contexte de travail**, les **feuilles de présence**, le **contrôle équipement** : ils se règlent par
  compétition (ou par journée pour les droits).
- **Regrouper des compétitions dans un classement** : c'est le rôle des groupes et du type multi-compétition, pas de
  l'événement.
- **Couvrir une saison entière ou plusieurs sites** : ce n'est plus un rassemblement.

> À venir : des affiches à QR codes pour **une compétition** (et une journée de championnat), sans événement
> ([spec validée](../specs/FEATURE_COMPETITION_QR_CODES.md)).

## Mettre en place un événement

1. **Référentiels › Événements › Ajouter** : libellé (le nom que verra le public), lieu, dates de début et de fin.
2. Icône **Associer** de sa ligne : cocher les **journées / phases** de toutes les compétitions qui se jouent sur
   place.
3. **Publié** : l'événement apparaît sur le site public (page, calendrier, programme, QR codes).
4. **App** : l'événement est proposé dans l'application résultats en direct et sa page affiche « Suivre en direct ».
5. Sur place : **Documents › Événement** pour le programme et les affiches à QR codes ; contexte de travail
   « Événement » pour travailler sur toutes ses compétitions à la fois ; pour la diffusion, le
   [cache d'événement](EVENT_CACHE_MANAGER.md) et le contrôle TV.
