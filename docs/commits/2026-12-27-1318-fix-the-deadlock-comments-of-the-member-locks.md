# Corriger deux commentaires sur les blocages

> `c6ae49e` · *Fix the deadlock comments of the member locks*
> dimanche 27 décembre 2026, 13:18 · 2 fichiers, +3 −3 · sur `main`

## Le changement

Quand deux écritures s'attendent l'une l'autre, PostgreSQL s'en aperçoit et en fait échouer une. Elles n'attendent pas pour
toujours.

---

[← précédent](2026-12-27-1305-let-a-member-accept-a-request-they-ignored.md) · [index](README.md) · [suivant →](2026-12-27-1337-fix-a-deadlock-between-crossed-category-moves.md)
