# Code fédéral des clubs

## Contexte

Le PCE désigne un Club par un code de 6 caractères (département sur 3, numéro sur 3, ex. `044005`). KPI le convertit
en un code plus court (`4405`, voir `PceImportService::convertirCodeClub`), qui reste la clé du Club partout dans
l'application. Pour rapprocher KPI de la base fédérale, le code d'origine est conservé à côté, sans remplacer le code KPI.

## Règles

- Colonne `kp_club.Code_federal` (`VARCHAR(6)`, `NULL` = inconnu).
- Seul l'import PCE d'api2 (`app:import-pce` et l'opération d'administration) la remplit.

## Critères d'acceptation

1. Après un import, chaque Club présent dans le fichier PCE, nouveau ou existant, porte son code PCE tel quel.
2. Le code KPI (`kp_club.Code`) ne change pas.
3. Un Club absent du fichier garde son code fédéral (`NULL` s'il n'en a jamais eu).
4. Si plusieurs codes PCE donnent le même code KPI, le plus petit est retenu.

## Hors périmètre

Affichage dans app4 et l'API, et remplissage par l'ancien import PHP (`MyBdd::ImportPCE2`).
