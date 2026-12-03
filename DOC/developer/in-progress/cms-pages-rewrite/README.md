# Réécriture des pages éditoriales « Le kayak-polo »

**Statut** : proposition à relire (03/12/2026). Aucun code modifié ; rien n'est publié tant que les pages ne sont pas
collées dans app4 **Admin › Éditorial › Pages**.

**Source unique** : [index.html](index.html) (aussi publiée en artifact pour la relecture). Pour chaque page : aperçu,
HTML à coller (bouton *Source HTML* de l'éditeur), titre, adresse, page parente, SEO, images et captures à prendre,
points à vérifier. Les 14 corps de page passent le filtre `App\Cms\HtmlSanitizer` sans perte (balises et texte
identiques).

## Périmètre

Les 13 pages reprises de WordPress, sauf « Commission Nationale d'Activité Kayak-Polo » (déjà refaite), plus une page
nouvelle « Guides KPI » qui oriente chaque rôle vers son outil (site, KPI App, Administration) et son guide.

Textes alignés sur les fonctionnalités livrées jusqu'à la PR #447 : feuilles de présence app4 (« Copier depuis »,
statut Suspendu), console Scoring (PR #435, V2/V3 supprimées), Désignations et rapports officiels (#428), cumuls de
cartons (#429), classement national des clubs (#426), carton noir (#442), abonnement ICS, KPI App.

## Menu « Le kayak-polo » proposé

```
Découvrir le kayak-polo
La CNA Kayak-Polo
  ├─ Construction du calendrier national
  └─ Classement national des clubs
Règlements ↗ (FFCK)
  ├─ Règlement sportif et annexes ↗
  └─ Documents utiles ↗
Guides KPI (nouvelle page)
  ├─ Responsables de club et d'équipe
  ├─ Table de marque
  └─ PC compétition
Responsables de compétition
  ├─ Missions et conseils
  ├─ Rétro-planning de la saison
  ├─ Préparer une journée dans KPI
  ├─ Programmer un tournoi
  └─ Affecter les arbitres
```

« Politique de confidentialité » reste hors menu et en brouillon (validation FFCK).

## Redirections à créer (Éditorial › Redirections)

| Ancienne adresse | Nouvelle adresse |
|---|---|
| `/description` | `/decouvrir-le-kayak-polo` |
| `/criteres-detablissement-du-calendrier-national-kayak-polo` | `/commission-nationale-dactivite-kayak-polo/calendrier-national` |
| `/retributions-et-classement-national-des-clubs` | `/commission-nationale-dactivite-kayak-polo/classement-national-des-clubs` |
| `/manuel-utilisateur-kayak-polo-info-profils-7-responsables-de-club-ou-dequipe` | `/guides-kpi/responsables-d-equipe` |
| `/kpi-feuille-de-marque` | `/guides-kpi/table-de-marque` |
| `/kpi-pc-competition` | `/guides-kpi/pc-competition` |
| `/responsables-de-competition/etre-responsable-de-competition-n1d-ou-autre-division` | `/responsables-de-competition/missions` |
| `/trame-globale-de-la-saison-retro-planning` | `/responsables-de-competition/retro-planning` |
| `/guide-du-responsable-de-competitions` | `/responsables-de-competition/preparer-une-journee` |
| `/coupe-tournoi-creer-les-matchs` | `/responsables-de-competition/programmer-un-tournoi` |
| `/english-kpi-selection-des-arbitres` | `/responsables-de-competition/designer-les-arbitres` |

## Points ouverts (détail par page dans index.html)

- Délais des feuilles de présence (décidé le 03/12/2026) : la règle reste « à jour 7 jours avant » ; le verrouillage
  de KPI à moins de 6 jours (`app:update-competition-locks`) est présenté comme une marge de sécurité, pas comme un
  délai. Pénalité (10 € en 2015) et maximum de 12 joueurs encore à confirmer.
- Vocabulaire (décidé le 03/12/2026) : « console de scoring » partout, avec une fois le rappel « remplace la feuille de
  marque en ligne (V2/V3) » ; « feuille de marque » = document papier ou PDF, « feuille de match » = résultat publié.
- Adresse de la CNA (décidé le 03/12/2026) : `cn-kayak-polo@ffck.org`.
- Cinq modèles encore servis par WordPress, à téléverser dans la médiathèque puis à relier dans la page
  « Espace des responsables de compétition » :
  - `https://www.kayak-polo.info/wordpress/wp-content/uploads/2021/03/gestion_championnat_exemple.xlsx`
  - `https://www.kayak-polo.info/wordpress/wp-content/uploads/2021/03/modele-convocation-journee-.docx`
  - `https://www.kayak-polo.info/wordpress/wp-content/uploads/2021/03/modele-feuille-emargement-reunion.docx`
  - `https://www.kayak-polo.info/wordpress/wp-content/uploads/2021/03/modele-rapport-journee-.docx` (remplacé par le
    bilan de journée d'app4 : à archiver seulement)
  - `https://www.kayak-polo.info/wordpress/wp-content/uploads/2021/03/pv-infraction-KP.docx` (remplacé par le rapport
    d'incident d'app4 : à archiver seulement)
- Lien `/admin/FeuilleMatchVierge.php` (404) remplacé par `/FeuilleMatchVierge.pdf`.
- Dimensions du terrain et des buts, palmarès récent,
  responsable du traitement (politique de confidentialité).
- Les captures de l'ancien back-office sont retirées : liste des captures app4 à prendre dans chaque page.
- Photos libres de droits : Wikimedia Commons (catégorie *Canoe polo*) non consultable depuis la session ; licence à
  vérifier photo par photo.

Quand les pages sont publiées : `git mv` ce dossier vers `archive/features/` et mettre à jour
[DOC/README.md](../../../README.md) et [archive/README.md](../../archive/README.md).
