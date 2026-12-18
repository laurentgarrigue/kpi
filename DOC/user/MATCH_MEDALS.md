# Médailles de match

**Pour qui** : profil 1 seulement (page **Opérations › Médailles** de l'admin). Spec :
[FEATURE_MATCH_MEDALS.md](../specs/public/FEATURE_MATCH_MEDALS.md).

## Ce que c'est

À partir des buts et des cartons notés sur la feuille de match, KPI attribue des **médailles** aux équipes, aux
joueurs et aux arbitres (Premier but · Opener, Supériorité · Powerplay, Triplé · Hat-trick, Quadruplé · Four-goal Haul, Match couperet, Calme plat · Dead Calm pour l'arbitre d'un match sans but ni carton…), des
**étiquettes** aux matchs (Suspense · Thriller…) et calcule des **statistiques** par compétition. Rien n'est saisi en
plus.

- Seuls les matchs **validés et publiés** comptent ; les médailles apparaissent une fois le match validé.
- Les médailles liées au déroulé (premier but, supériorité…) demandent que chaque but ait son temps. Une feuille sans
  temps (ou avec des temps à `00:00`) n'attribue que les médailles liées au score.
- Les faits d'un match comptent pour ses **deux arbitres**, et seuls les arbitres **désignés nommément** comptent.

Où on les voit : la feuille de match et la **page équipe** d'**app2**, l'onglet **Stats** des compétitions, la fiche
des équipes et la page **/medals** (explications) du site public.

Une médaille se montre dans un **blason** à la couleur de sa famille, signé d'un petit « KPI » en haut à gauche ; un
chiffre en pastille (« ×3 ») dit combien de fois elle a été gagnée. Sur la page équipe d'app2, le nombre de buts d'un
joueur est le **ballon** avec la même pastille (« ×13 »), et les médailles de l'équipe et de ses joueurs portent sur
l'événement (ou le groupe) choisi.

## La page Médailles

| Onglet | Usage |
|---|---|
| **Catalogue** | Tous les éléments ; survoler une médaille affiche son explication (dans la langue de l'interface), et les seuils qu'elle utilise s'affichent sous son nom. La colonne **Attribuée à** dit qui la reçoit (Équipe, Joueur, Arbitre ; Match pour une étiquette, rien pour une statistique), avec un filtre du même nom. La colonne **Attributions** donne le nombre de médailles de la saison du contexte et leur proportion **par match** (le nombre de matchs sur lesquels elles se mesurent, feuilles complètes pour les médailles de timeline, matchs validés sinon, s'affiche au survol) : au-dessus de 1 par match pour une médaille d'équipe, ou très au-dessus pour une médaille de joueur, le seuil est probablement trop bas. Cocher **app2** ou **app3** publie un élément sur cette application ; l'historique s'affiche aussitôt, sans recalcul. La case sous l'en-tête **app2** ou **app3** coche ou décoche d'un coup **tous les éléments affichés** (filtres et recherche compris, éléments retirés exclus), après confirmation. **Retiré** le masque partout et arrête son calcul. Le crayon (**Modifier**) : noms français et anglais, explications. Les variables entre accolades (`{bounceBackSeconds}`) sont remplacées par les seuils de la saison. Chaque modification est inscrite au journal. La colonne **Étoiles** donne la rareté de l'élément (de ★, courant, à ★★★★★, très rare), mesurée au calcul de la saison sur les trois saisons nationales précédentes. La liste déroulante propose la valeur mesurée (« Auto ★★★ », sa part en dessous) et permet de choisir 1 à 5 étoiles pour la saison du contexte ; le choix s'affiche tout de suite et survit au recalcul. Un clic sur l'en-tête *Attribuée à*, *Données*, *Attributions*, *Étoiles* ou *Statut* trie la liste ; un second clic inverse l'ordre. La colonne **ES** (*Retirée en Esprit sportif*) coche les médailles qui ne sont pas attribuées dans les compétitions « Esprit sportif », pour la saison du contexte ; le changement s'applique au **prochain calcul** de la saison, que la carte de la saison rappelle. |
| **Saisons** | Les seuils utilisés pour calculer chaque saison et la version des règles. Une alerte signale une saison calculée avec une version antérieure. On peut modifier les **seuils par défaut** (formulaire replié, à afficher à la demande), **recalculer** une saison avec ces seuils et **supprimer** les calculs d'une saison, chaque fois après une confirmation. Une saison supprimée n'est pas recalculée automatiquement : un calcul explicite (bouton *Calculer*) la remet en service. Parmi les seuils, **Sport spirit competitions** liste les codes des compétitions « Esprit sportif » (séparés par des virgules) : on y récompense le jeu, pas l'écart (par défaut pas de *Large victoire*, ni des paliers 2 et 3 de *Série* et de *Buteur* ; médailles retirées réglables dans le Catalogue). Le bouton **Calculer les médailles de groupe** attribue *Fair-play du groupe*, *Muraille* et *Invaincu* sur les groupes terminés de la saison retenus dans **Groupes concernés par les médailles de groupe** (cases à cocher ; sans sélection enregistrée, tous les groupes terminés) (à lancer en fin de groupe ou de saison ; aussi `make api2_match_medals_groups season=AAAA`). **Fiabilité de la saisie par compétition** (dans chaque carte de saison) : les compétitions de la saison, les moins fiables d'abord, avec la part de matchs à la timeline fiable et les motifs d'écart. Deux motifs repèrent les feuilles remplies après coup : **chrono irréaliste** (une période d'au moins 4 moments de jeu espacés de moins de 20 s en moyenne, seuils *Compressed min events* et *Compressed max gap seconds*) et **compétition sans chrono réel**. *Déclarer sans chrono* ajoute la compétition à la liste *Untimed competitions* des seuils par défaut (*Retirer* l'enlève) ; ses matchs ne donnent plus que les médailles du score **au prochain calcul de la saison**. **Compétitions exclues de toute médaille** (codes séparés par des virgules) : les matchs de ces compétitions (amicaux, démonstrations, tests) ne donnent aucune médaille et ne comptent dans aucune statistique, là aussi au prochain calcul de la saison. |
| **Statistiques** | Toutes les statistiques actives, publiées ou non, sur le **contexte de travail** (saison et compétitions). |
| **Arbitrage** | Statistiques d'arbitrage (cartons par match, matchs fluides, moment et motifs des cartons, binômes…), à côté de la moyenne. Un indicateur ne s'affiche qu'à partir de 5 matchs arbitrés (« — » en dessous). Tri par nombre de matchs, jamais par cartons. |

Chaque onglet a un champ de **recherche** (sans accents ni majuscules) qui filtre ce qui est affiché : médailles, saisons et seuils, lignes d'une statistique.

## Partager une médaille

Une fois les médailles publiées, chaque blason des feuilles de match et des pages équipes (app2), de la fiche équipe,
de la page de partage et des « Dernières médailles » (site public) s'ouvre d'un toucher sur la fenêtre **Médaille** :
aperçu de la carte (format **Carré** ou **Story**), puis **Partager** (feuille de partage du téléphone, ou liens
Facebook, X, LinkedIn, WhatsApp, e-mail), **Télécharger l'image** et **Copier le lien**. Le lien mène à la page de
partage du site public ; un mineur y est nommé « Prénom I. ». Détail :
[FEATURE_MEDAL_SHARING.md](../specs/public/FEATURE_MEDAL_SHARING.md).

## Calcul et recalcul

- Valider ou dévalider un match dans l'admin calcule ou supprime ses médailles **aussitôt**.
- Les validations faites ailleurs (legacy) sont reprises toutes les 10 minutes.
- **Changer un seuil** (onglet Saisons ; le fichier `sources/api2/config/packages/match_medals.yaml` donne les valeurs d'origine) ne change rien tant qu'on ne recalcule pas
  une saison : bouton *Recalculer* (le calcul se fait en arrière-plan : la page indique « en cours » et peut être quittée), ou `make api2_match_medals_compute season=AAAA`. Les autres saisons gardent leurs résultats et leurs
  seuils.
