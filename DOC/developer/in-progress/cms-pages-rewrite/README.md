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

- Délais des feuilles de présence : le texte dit « à jour 7 jours avant », KPI verrouille à moins de 6 jours
  (`app:update-competition-locks`) ; à aligner sur le règlement 2027-2030, ainsi que la pénalité (10 € en 2015).
- Console Scoring présentée comme la feuille de match en ligne : à confirmer selon l'avancement de
  [SCORING_ROLLOUT_CHECKLIST.md](../SCORING_ROLLOUT_CHECKLIST.md).
- Cinq modèles .docx / .xlsx encore servis par `/wordpress/wp-content/uploads/2021/03/` : à téléverser dans la
  médiathèque avant le retrait de WordPress.
- Lien `/admin/FeuilleMatchVierge.php` (404) remplacé par `/FeuilleMatchVierge.pdf`.
- Adresse de la CNA (deux variantes dans l'ancienne page), dimensions du terrain et des buts, palmarès récent,
  responsable du traitement (politique de confidentialité).
- Les captures de l'ancien back-office sont retirées : liste des captures app4 à prendre dans chaque page.
- Photos libres de droits : Wikimedia Commons (catégorie *Canoe polo*) non consultable depuis la session ; licence à
  vérifier photo par photo.

Quand les pages sont publiées : `git mv` ce dossier vers `archive/features/` et mettre à jour
[DOC/README.md](../../../README.md) et [archive/README.md](../../archive/README.md).
