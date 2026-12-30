# Éviter un blocage entre deux déplacements croisés

> `4dbe213` · *Fix a deadlock between crossed category moves*
> dimanche 27 décembre 2026, 13:37 · 4 fichiers, +85 −4 · sur `main`

## En bref

Déplacer un morceau de A vers B corrigeait le compteur de A, puis de B. En même temps, un autre allait de B vers A : chacun tenait
la ligne dont l'autre avait besoin, et l'un des deux échouait.

Les compteurs sont maintenant toujours corrigés dans le même ordre, celui des identifiants.

---

[← précédent](2026-12-27-1318-fix-the-deadlock-comments-of-the-member-locks.md) · [index](README.md) · [suivant →](2026-12-27-1351-update-the-contact-rules-in-the-module-table.md)
