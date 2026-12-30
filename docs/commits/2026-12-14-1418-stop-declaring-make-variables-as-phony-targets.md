# Réparer les arguments de `make`

> `890d723` · *Stop declaring make variables as phony targets*
> lundi 14 décembre 2026, 14:18 · 1 fichier, +8 −8 · sur `main`

## Le changement : `Makefile`

La valeur donnée devenait un nom de cible. `make console c="debug:router"` échouait. Les variables sont retirées des lignes
`.PHONY`.

---

[← précédent](2026-12-14-0910-version-the-assets-directory-skip-ci.md) · [index](README.md) · [suivant →](2026-12-14-1418-add-the-portfolio-module-skip-ci.md)
