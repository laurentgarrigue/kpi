# 01: app2 — rouge simple et carton noir

**Status:** needs-triage

**Blocked by:** None (can start immediately)

**What to build:** `GameEventIcon.vue` rend `R` en rectangle rouge simple et `D` en rectangle noir sans lettre
(liseré clair) ; `GameSheet.vue` et `TeamPlayerStats.vue` réutilisent ce composant dans leurs en-têtes de colonnes
au lieu des `div` en dur. Spec § 3, § 4.1.

- [ ] CN-01 : feuille de match, `R` rouge simple, `D` noir, quelle que soit la saison
- [ ] CN-02 : en-têtes de colonnes de la feuille de match et des stats d'équipe
- [ ] Test de rendu de `GameEventIcon` pour `R` et `D`
- [ ] `make app2_lint` et tests app2 verts

## Comments
