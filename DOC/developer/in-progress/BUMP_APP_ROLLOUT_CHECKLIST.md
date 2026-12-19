# Bump de version autonome : GitHub App (checklist)

**But** : le commit de bump de `ci.yml` (job `bump-version`) déclenche la CI complète sans clic « Approve and run »,
y compris depuis une session Claude Code web.

**Principe** : le bump est poussé avec le jeton d'une GitHub App dédiée (et non plus `GITHUB_TOKEN`). Le workflow
est déjà prêt : tant que la variable `BUMP_APP_ID` n'existe pas, il retombe sur `GITHUB_TOKEN` (comportement actuel).

**Risque résiduel** : la clé privée de l'App peut pousser sur les branches de ce dépôt et donc déclencher la CI.
Elle n'a pas le droit de contourner la protection de `main` : jamais d'exception pour l'App dans les rulesets.

## Étapes (à faire par le propriétaire)

- [ ] **1. Créer l'App** — GitHub › Settings › Developer settings › GitHub Apps › New GitHub App
  - Nom : `kpi-bump` ; Homepage : l'URL du dépôt ; **décocher** Webhook › Active
  - Permissions *Repository* : **Contents : Read and write**, **Pull requests : Read and write**, **Metadata : Read-only** ; rien d'autre
  - « Where can this app be installed » : **Only on this account**
  - Résultat attendu : page de l'App avec son **App ID** (nombre).
- [ ] **2. Générer la clé privée** — page de l'App › Private keys › Generate a private key → un fichier `.pem` est téléchargé.
- [ ] **3. Installer l'App sur le dépôt** — page de l'App › Install App › ton compte › **Only select repositories** › le dépôt KPI seul.
- [ ] **4. Enregistrer la clé** — dépôt › Settings › Secrets and variables › Actions › **Secrets** › New repository secret :
  `BUMP_APP_PRIVATE_KEY` = contenu complet du `.pem` (lignes BEGIN/END comprises). Puis supprimer le `.pem` du poste.
- [ ] **5. Enregistrer l'App ID** — même écran › onglet **Variables** › New repository variable : `BUMP_APP_ID` = l'App ID.
  (Variable, pas secret : le workflow teste sa présence.)
- [ ] **6. Vérifier les rulesets** — Settings › Rules : l'App ne figure dans **aucune** liste de contournement (bypass) de `main`.
- [ ] **7. Épreuve** — créer une PR jetable qui touche `sources/app4/` ; vérifier que le run du commit de bump
  (auteur `kpi-bump[bot]`) démarre **seul** (pas de « Action required ») et que `ci-summary` passe.
  Puis `make pr_close` (PR jetable, jamais mergée). Cf. épreuve touche-à-tout.
- [ ] **8. Depuis une session web** — redemander « crée la PR, suis la CI et merge » : plus d'attente.

## Retour arrière

Supprimer la variable `BUMP_APP_ID` : le workflow revient à `GITHUB_TOKEN` (clic d'approbation / `make pr_checks`).
En cas de fuite de la clé : page de l'App › Private keys › Delete, puis en générer une autre (étapes 2 et 4).
