# 05: Catalogue des pondérations fair-play

**Status:** needs-info

**Blocked by:** None

**What to build:** sortir le barème fair-play (V = 1, J = 2, R = D = 4), aujourd'hui en dur dans deux requêtes de
`AdminStatsController` (`getFairplay`, variante équipe), vers un catalogue `FairPlayRules` versionné par saison
(ADR-0004), testé, avec son descripteur pour le PDF du catalogue des règles. Spec § 6.2.

À préciser avant `ready-for-agent` : les pondérations 2027 (le noir doit-il peser plus que le rouge ?) et la saison
d'entrée en vigueur.

- [ ] Barème lu depuis le catalogue ; résultats 2026 inchangés
- [ ] Barème décrit dans le PDF du catalogue des règles
- [ ] Spec `PAGE_STATISTIQUES.md` et guide `ADMIN_STATISTICS.md` à jour

## Comments
