# Spécification — Affiches à QR codes d'une compétition (sans événement)

> **Statut** : 📝 Proposée (19/12/2026), à valider (questions § 7).
> **Documents** : `qrcodes` et `qrcode-app` du catalogue PDF ([PDF_GOTENBERG.md](PDF_GOTENBERG.md) § 7.5), publics,
> rendus par Gotenberg — on leur ajoute une **portée compétition** à côté de la portée événement.
> **Origine** : [EVENT_OPTIONAL_FEASIBILITY.md](../developer/in-progress/EVENT_OPTIONAL_FEASIBILITY.md) § 2 ; guide
> utilisateur [EVENTS.md](../user/EVENTS.md).
> **Droits** : données publiques, aucun rôle (comme la portée événement).

---

## 1. Besoin

Les affiches à QR codes, à coller au bord du bassin pour que le public suive les matchs sur son téléphone, ne se
tirent aujourd'hui que pour un **événement**. Un tournoi d'une seule compétition, ou une journée de championnat, doit
alors créer un événement pour ce seul usage. Les pages publiques de la compétition existent déjà (site public :
matchs, déroulement ; application résultats en direct : le groupe) : il manque seulement l'affiche.

## 2. Portées

Un document `qrcodes` ou `qrcode-app` prend **exactement une** portée :

| Portée | Paramètres | Existe |
|---|---|---|
| Événement | `event` (+ `season`) | ✅ inchangée |
| Compétition | `season` + `competition` (un code) | 🆕 |
| Journée de championnat | `season` + `competition` + `gameday` | 🆕 `qrcodes` seulement |

Ni l'une ni l'autre, ou les deux (`event` et `competition`) : **400**.

**Compétitions admises** : publiées (`Publication = 'O'`) et suivies en direct, c'est-à-dire de profil d'affichage
« championnat » ou « phases » ([PUBLIC_DISPLAY_RULES.md](public/PUBLIC_DISPLAY_RULES.md) § 4.2,
`PublicDisplayRules::hasLiveView`). Une compétition multi, divers ou privée n'a pas de page Matchs : **404**.

**Journée** : `gameday` doit appartenir à la compétition, être publiée, et la compétition être de type championnat
(`Code_typeclt = 'CHPT'`, seul type dont l'onglet Matchs filtre par journée) ; sinon **404** (journée) ou **400**
(type).

## 3. Contenu des affiches

### 3.1 `qrcodes` (site public)

Deux cartes, comme pour un événement :

| Carte | Libellé (existant) | Adresse |
|---|---|---|
| 1 | Matchs | `{site}/competitions/{saison}/{code}/games` — avec `?gameday={id}` pour une journée |
| 2 | Déroulement | `{site}/competitions/{saison}/{code}/progress` |

### 3.2 `qrcode-app` (application résultats en direct)

Une carte vers le **groupe** de la compétition dans app2 : `{app2}/group/{saison}/{groupe}` (le groupe est le
`Code_ref` de la compétition). L'application n'a pas de vue par compétition : le public filtre par catégorie dans le
groupe. Un groupe hors de l'application (section divers ou privée) : **404**.

Pas de portée journée pour `qrcode-app` : le lien historique `/event/{idJournée}` d'app2 repose sur la convention
« identifiant ≥ 3000 = journée », fausse pour les journées anciennes (`MIN(kp_journee.Id) = 1` en prod) ; il ne doit
plus servir à de nouveaux liens.

### 3.3 En-tête, mesure d'audience, fichier

- **En-tête** : celui d'un document de compétition publiée (`PdfCompetitions::publishedHeader` : titre, sous-titre,
  bandeau ou logo, sponsor) ; pour une journée, le sous-titre est le nom de la journée, sa date et son lieu.
  **Pas** de pictogramme d'événement (EVI-12).
- **QR codes marqués** comme ceux d'un événement (ANA-19) : `mtm_source=affiche`, `mtm_content=cmp-{saison}-{code}`
  ou `day-{id}` ; l'adresse écrite sous le QR code reste sans paramètre.
- **Nom du fichier** : `{document}_cmp-{saison}-{code}_{lang}.pdf`, `{document}_day-{id}_{lang}.pdf`.

## 4. app4 — page Documents

Section **Matchs** (mode compétition, tous profils, comme les autres documents publics) :

- deux liens **« QR codes »** et **« QR code de l'application »** pour la compétition de la page, affichés seulement
  pour les types championnat et coupe / phases (`CHPT`, `CP`) ;
- pour un championnat, une liste **« Journée »** (« Toute la compétition » par défaut, puis les journées publiées)
  règle le lien « QR codes » (question Q1).

La section **Événement** (profils 1–2) est inchangée.

## 5. Mise en œuvre (indicative)

- api2 : `EventQrCodesDocument` devient un document à portée (`QrCodesScope` : événement, compétition, journée) qui
  fournit l'en-tête, les liens, l'étiquette de mesure et le nom du fichier ; `QrCodesDocument` / `QrCodeAppDocument`
  gardent leurs liens par portée. Aucune donnée, aucune migration.
- app4 : `pages/documents/index.vue`, liens construits par `publicPdfUrl` (pas de page legacy équivalente).
- Docs : PDF_GOTENBERG.md § 7.5, PAGE_DOCUMENTS.md (section Matchs), guide EVENTS.md (retirer « À venir »).

## 6. Critères d'acceptation

- **CQR-01** — `GET /pdf/qrcodes?season=S&competition=C` d'une compétition publiée de profil championnat ou phases :
  200, deux cartes vers `/competitions/S/C/games` et `/competitions/S/C/progress`.
- **CQR-02** — Avec `gameday=J` (journée publiée d'un championnat C) : la carte Matchs pointe vers
  `/competitions/S/C/games?gameday=J` et le sous-titre de l'en-tête nomme la journée.
- **CQR-03** — `GET /pdf/qrcode-app?season=S&competition=C` : une carte vers `{app2}/group/S/{groupe de C}`.
- **CQR-04** — Compétition non publiée, privée, divers ou multi : 404 ; groupe hors application pour `qrcode-app` :
  404.
- **CQR-05** — `gameday` d'une autre compétition ou non publiée : 404 ; `gameday` sur une compétition non
  championnat, ou sur `qrcode-app` : 400.
- **CQR-06** — `event` et `competition` ensemble, ou aucun des deux : 400 ; `competition` avec plusieurs codes : 400.
- **CQR-07** — Les QR codes encodent `mtm_source=affiche&mtm_content=cmp-S-C` (ou `day-J`) ; les adresses écrites
  n'ont aucun paramètre de mesure.
- **CQR-08** — L'en-tête porte les visuels de la compétition et pas le pictogramme d'événement.
- **CQR-09** — app4, Documents, section Matchs : les deux liens apparaissent pour une compétition `CHPT` ou `CP`, pas
  pour une `MULTI` ; le lien « QR codes » d'un championnat suit la journée choisie.
- **CQR-10** — Les affiches de portée événement sont inchangées (tests existants verts).

## 7. Questions ouvertes

- **Q1** — Choix de la journée dans app4 dès ce lot (proposé : oui, pour un championnat), ou compétition seule
  d'abord ?
- **Q2** — Deuxième carte d'un championnat : **Déroulement** (proposé, identique à l'événement) ou **Classement** ?
- **Q3** — `qrcode-app` vers le **groupe** (proposé), ou ne pas proposer cette affiche sans événement tant qu'app2
  n'a pas de vue par compétition ou par journée ?
