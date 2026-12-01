# Relais KPI du calendrier de l'avent du règlement 2027-2030

Trois relais des comptes KPI (page Facebook **kayak-polo.info**) aux posts de la page de la discipline
([TEXTES.md](../TEXTES.md), cases 3, 15 et 17). Règle du [plan § 4](../../../developer/in-progress/PLAN_COMMUNICATION_SAISON_2027.md) :
la discipline **publie d'abord** la règle, KPI **relaie dans les 48 h** avec la partie outil.

**Statut** : 📝 proposition à valider.

| # | Relais | Publié | Post de la discipline à partager | État de la fonction dans KPI |
|---|---|---|---|---|
| 1 | « Objectif zéro papier » | **sam. 5 déc.** | case 3, jeu. 3 déc. | Feuille de présence en ligne : disponible. Console de marque : **en construction** |
| 2 | « Le carton noir arrive dans KPI » | **jeu. 17 déc.** | case 15, mar. 15 déc. | **Pas en production** → « arrive », maquette « à venir » |
| 3 | « 60 ou 40 ? » | **sam. 19 déc.** | case 17, jeu. 17 déc. | **Pas en production** → « arrive », maquette « à venir » |

Pause KPI du 21 déc. au 3 janv. : aucun relais après le 19 décembre.

## Vérification C14 / C15 (relevé du 1er décembre 2026)

Le carton noir (C14) et le chrono de tir 60/40 (C15) ne sont **pas en production** : les relais 2 et 3 disent donc
« arrive dans KPI », sans date, avec une maquette marquée « à venir ».

| Constat dans le code | Conséquence |
|---|---|
| La **feuille de marque legacy** (`sources/admin/FeuilleMarque3.php`) fixe encore le chrono à 60 s (`shotclockDefault = 60`) et ne connaît pas le carton noir | La saisie en production reste celle de 2026 |
| La **console de marque d'app4** (refonte du scoring) sait déjà lancer un chrono de 60 s ou de 40 s (`Shotclock.vue`, `ScoringRules::shotclockTransition`) et saisir un carton noir (« exclusion définitive ») | Fonction présente en développement seulement |
| Cette console est **en dev, jamais validée** : la checklist [SCORING_ROLLOUT_CHECKLIST.md](../../../developer/in-progress/SCORING_ROLLOUT_CHECKLIST.md) a toutes ses étapes preprod (R3) et prod (R4) non cochées | Rien à montrer ni à promettre côté utilisateurs |
| Les suspensions liées au carton noir (`SuspensionCatalog`, [FEATURE_CARD_SUSPENSIONS.md](../../../specs/FEATURE_CARD_SUSPENSIONS.md)) sont fusionnées | Pas de nombre de matchs dans les textes : la discipline reste elle-même sur « une suspension » (case 15) |

**À refaire la veille de chaque publication** : si C14 ou C15 est passé en production entre-temps (et seulement si
l'écran réel a été vérifié en production), remplacer « arrive dans KPI » par « c'est dans KPI », retirer la pastille
« À venir » et la mention « Maquette », et remplacer la maquette par une capture sur données publiques. Sinon, ne rien
changer.

## Règles communes

- Charte **KPI** (fond sombre, bleus et rouges FFCK, Raleway), distincte de celle de l'avent (papier clair, orange CNA).
- Vocabulaire grand public : « application bord de terrain », « console de marque », « feuille de marque ». Jamais
  app2 / app3 / app4, jamais « gymnase ».
- **Aucune médaille de match**, ni dans les textes ni dans les visuels. Aucune capture : les maquettes sont dessinées
  (aucun nom de joueur, d'arbitre ou de club).
- Le règlement et ses annexes sont en cours de finalisation : on reste au niveau du principe, sans numéro d'article,
  sans durée de suspension.
- Lien marqué : `?mtm_campaign=saison2027&mtm_source=facebook&mtm_content=<sujet>` ; le pied des posts de la discipline
  n'est pas repris.
- Publier d'abord le **partage** du post de la discipline (bouton « Partager », avec le texte du relais), puis déposer
  le commentaire s'il y en a un (§ Commentaires).

---

## Relais 1 — samedi 5 décembre : « Objectif zéro papier »

**Partage de** : la case n° 3 de la discipline (jeudi 3 décembre).
**Visuel** : `relais-kpi-1-zero-papier.png` (1080×1350). Pastille « Console de marque : en construction ».

**Texte**

> 📱 Zéro papier, côté KPI : ce qui existe déjà et ce qui arrive.
>
> ✅ Les feuilles de présence se remplissent en ligne : le responsable d'équipe ou de club prépare la sienne depuis
> son téléphone, avant la journée, et peut copier une composition d'une équipe à l'autre.
> 🛠 La console de marque, pour tenir la table sans feuille papier, est en construction. Elle sera expérimentée avant
> d'être généralisée.
>
> Les résultats, eux, sont déjà dans votre poche, dans l'application bord de terrain :
> 👉 https://app.kayak-polo.info/?mtm_campaign=saison2027&mtm_source=facebook&mtm_content=avent-zero-papier
>
> #Règlement2027 #KayakPolo #KPIsaison2027

## Relais 2 — jeudi 17 décembre : « Le carton noir arrive dans KPI »

**Partage de** : la case n° 15 de la discipline (mardi 15 décembre).
**Visuel** : `relais-kpi-2-carton-noir.png` (1080×1350). Pastille « À venir dans KPI », étiquette « Maquette ».

**Texte**

> ⬛ Le carton noir arrive dans KPI.
>
> Il remplace le « carton rouge définitif » dans le règlement 2027-2030 : exclusion définitive du joueur, sans
> remplacement, avec une suspension.
>
> Notre travail : qu'il ait sa place partout où un carton apparaît, dans la feuille de marque à la table, puis dans
> la feuille de match et la frise de l'application bord de terrain. Il n'est pas encore disponible : l'image ci-dessus
> est une maquette.
>
> On vous prévient dès qu'il est là 👉 https://app.kayak-polo.info/?mtm_campaign=saison2027&mtm_source=facebook&mtm_content=avent-carton-noir
>
> Le règlement et ses annexes sont en cours de finalisation.
> #Règlement2027 #KayakPolo #KPIsaison2027

## Relais 3 — samedi 19 décembre : « 60 ou 40 ? »

**Partage de** : la case n° 17 de la discipline (jeudi 17 décembre).
**Visuel** : `relais-kpi-3-chrono-60-40.png` (1080×1350). Pastille « À venir dans KPI », étiquette « Maquette ».

**Texte**

> ⏱️ 60 ou 40 ? Le chrono de tir arrive dans KPI côté table de marque.
>
> Avec le règlement 2027-2030, le chrono se relance à 60 secondes après une prise de possession, ou à 40 secondes
> après un rebond offensif. À la table, ce seront deux boutons, un pour chaque cas, plus un bouton d'arrêt.
>
> Il n'est pas encore disponible : l'image ci-dessus est une maquette de la future console de marque.
>
> On vous prévient dès qu'il est là 👉 https://app.kayak-polo.info/?mtm_campaign=saison2027&mtm_source=facebook&mtm_content=avent-chrono-60-40
>
> Le règlement et ses annexes sont en cours de finalisation. Chez les jeunes : 60 s seulement en U18, pas de chrono
> de tir en U15.
> #Règlement2027 #KayakPolo #KPIsaison2027

---

## Commentaires à coller sous les posts de la discipline

Compte KPI, en **commentaire du post de la discipline** (pas du partage), une fois le relais publié. Remplacer
`[LIEN DU RELAIS]` par l'adresse du partage publié sur la page KPI.

**Sous la case n° 15 (carton noir), à coller le jeudi 17 décembre**

> ⬛ Côté KPI : comment le carton noir arrive dans la feuille de marque et dans l'application, c'est ici 👉 [LIEN DU RELAIS]

**Sous la case n° 17 (chrono de tir 60 / 40), à coller le samedi 19 décembre**

> ⏱️ Côté KPI : à quoi ressemblera le chrono 60 / 40 à la table de marque, c'est ici 👉 [LIEN DU RELAIS]

## Produire les visuels

Les 3 visuels sont dessinés dans [visuels.html](visuels.html) (un `<section class="visuel">` par relais) ; les
PNG sont écrits **hors du dépôt**, comme ceux du [kit de relais](../../visuels/kit-relais/README.md), dans
`~/Documents/dev/kpi_exports/relais-kpi/`.

```bash
python3 -m http.server 8765 --bind 127.0.0.1 &      # depuis la racine du dépôt (polices de kpi-layer)
node DOC/communication/avent-reglement-2027/relais-kpi/scripts/export.cjs
pkill -f "[h]ttp.server 8765"
```

## Points à valider

1. Relais 1 : la **feuille de présence en ligne** est annoncée comme disponible (« ✅ ») : à confirmer avant le 5/12.
2. Relais 2 et 3 : la formule « arrive dans KPI », sans date, convient-elle, alors que le plan visait la production le
   18 déc. (C14, C15) ? Relire la vérification ci-dessus la veille de chaque publication.
3. Le chrono 60 / 40 est décrit comme « prise de possession » / « rebond offensif », d'après la case 17 ; les boutons
   de la console s'appellent aujourd'hui « 60 s » et « 40 s ».
4. Lien : tous les relais pointent sur `app.kayak-polo.info` (pas de page dédiée au carton noir ni au chrono).
5. Commentaires : à poster depuis le compte KPI ; le lien du partage n'existe qu'après publication.
