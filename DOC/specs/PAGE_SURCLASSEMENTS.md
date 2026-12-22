# Spécification - Page Surclassements (app4)

## Statut : ✅ VALIDÉE (2026-12-22) · implémentée en TDD, à recetter en dev

**Fonctionnalité** : [FEATURE_SURCLASSEMENTS_CNA.md](FEATURE_SURCLASSEMENTS_CNA.md) (règle, données, droits, protection PCE)
**Route** : `/surclassements` · **API** : `GET /admin/surclassements`, et les `POST` / `PUT` / `DELETE` existants
`/admin/athletes/{matric}/surclassement`

## 1. Objectif

Lister et administrer les surclassements d'une saison, et voir d'un coup d'œil les demandes en attente de la CNA.
La page remplace la statistique « Surclassements » (`ListeSurclassements`), qui est en réalité une liste.

## 2. Accès

Menu **Référentiels › Surclassements**.

| Profil | Accès |
|---|---|
| 1, 2 | Consultation et gestion (ligne PCE : profil 1 seul, avec alerte) |
| 3 à 8 | Consultation (comme la consultation des athlètes) |
| 9, 10 | Aucun |

Le profil 9 n'a pas besoin de consulter les surclassements (confirmé par le propriétaire le 2026-12-23).

## 3. Contenu

1. **En-tête** : titre, saison de travail.
2. **Compteurs** : demandés, validés, refusés. Un clic sur un compteur filtre la liste.
3. **Filtres** : état (tous par défaut), source (PCE / KPI), recherche sur le nom, la licence ou le club.
4. **Tableau**, une ligne par surclassement de la saison, les demandes en attente d'abord, puis par date décroissante :

   | Colonne | Contenu |
   |---|---|
   | Joueur | NOM Prénom (lien vers sa fiche athlète), licence, sexe |
   | Club | Code et libellé |
   | Catégorie | Catégorie d'âge de la saison, catégorie de surclassement |
   | Date | Date de la demande ou du surclassement, date de décision |
   | Source | PCE ou KPI |
   | État | Demandé · Validé · Refusé |
   | Actions (profils 1 et 2) | **Valider**, **Refuser**, **Supprimer** |

5. **Ajouter** (profils 1 et 2) : recherche d'un athlète (nom ou licence), état `DEM` ou `VAL`, date. Saison : celle
   du contexte de travail.
6. **Exports** XLSX et PDF de la liste filtrée.

## 4. Critères d'acceptation

1. `GET /admin/surclassements?saison=` rend les surclassements de cette seule saison, **tous états confondus**, avec
   joueur, club, catégories, source, état et dates ; 400 sans saison valide ; 403 pour les profils 9 et 10.
2. Les paramètres `statut` et `source` filtrent la liste ; les compteurs par état portent sur toute la saison.
3. Les demandes `DEM` sont listées en premier.
4. Valider ou refuser passe l'état à `VAL` / `REF`, renseigne la date de décision et met à jour compteurs et ligne.
5. Profil 2 sur une ligne PCE : aucune action proposée. Profil 1 : actions proposées, alerte d'écrasement à confirmer.
6. Profils 3 à 8 : ni bouton d'action ni « Ajouter » ; l'API refuse l'écriture (403).
7. L'ajout d'un second surclassement pour le même joueur et la saison affiche le message de l'API (`ALREADY_EXISTS`).
8. Les exports XLSX et PDF contiennent les lignes filtrées, avec la source et l'état.
9. La statistique `ListeSurclassements` n'est plus proposée dans Statistiques (types, exports, libellés i18n).
10. Libellés FR / EN.

## 5. Impact

- Remplace la statistique `ListeSurclassements` (qui ne montrait que les validés, de la saison choisie **et des
  suivantes**) : la page ne montre que la saison de travail.
- Reprend le critère 5 bis de FEATURE_SURCLASSEMENTS_CNA.md, « la liste se filtre par état », **non implémenté** à ce
  jour sur la liste des athlètes : il sera porté par cette page, et la spec mise à jour.
- [DROITS_PAR_PROFIL.md](../developer/reference/DROITS_PAR_PROFIL.md) : nouvelle ligne.
- Le bloc surclassements de la fiche athlète reste en place (toutes les saisons d'un joueur).

## 6. Catégorie de surclassement (ajout du 2026-12-23)

Chaque demande porte une **catégorie de surclassement**, choisie dans une liste administrée. Elle est
**informative** (décision du propriétaire du 2026-12-23) : le contrôle des compositions ne la lit pas, une demande
validée vaut pour toutes les compétitions concernées. Une seule ligne par joueur et par saison : « U15 → SeniorD »
couvre aussi le U18, « U16 → Senior » couvre aussi les U21.

**Liste** (`kp_surclassement_categorie` : libellé unique, première saison, active) : initialisée par migration avec,
à partir de 2027, `U14 → U18`, `U15 → U18`, `U15 → SeniorD`, `U16 → Senior`. Une catégorie est proposée pour une
saison si elle est active et si sa première saison est antérieure ou égale.

**API** : `GET /admin/surclassements/categories` (`?saison=` : celles proposées ; sans saison : toutes), profils 1 à 8 ;
`POST`, `PUT /{id}`, `DELETE /{id}` réservés au **profil 1**. `POST` et `PUT` d'un surclassement acceptent
`categorieId` ; la catégorie de la base s'appelle `Categorie_id` (`kp_surclassement`).

**Critères** :
11. À la création, la catégorie est obligatoire si la saison en propose ; une catégorie inconnue, inactive ou d'une
    saison postérieure est refusée (400 `INVALID_CATEGORY`). Sans catégorie proposée (saisons ≤ 2026), elle est omise.
12. À la modification, la catégorie peut changer ; si elle n'est pas envoyée (valider, refuser), elle est conservée.
13. La liste, les exports et la fiche athlète affichent la catégorie demandée ; les lignes PCE n'en ont pas.
14. Le profil 1 ajoute, renomme, active ou désactive une catégorie ; les autres n'ont pas accès à l'administration.
15. Une catégorie utilisée ne peut pas être supprimée (409 `CATEGORY_IN_USE`) : elle se désactive. Un libellé déjà pris
    est refusé (400 `ALREADY_EXISTS`).

## 7. Hors périmètre

Formulaire de demande par les clubs, actions groupées (valider plusieurs demandes à la fois), filtrage des catégories selon
l'âge ou le sexe du joueur.
