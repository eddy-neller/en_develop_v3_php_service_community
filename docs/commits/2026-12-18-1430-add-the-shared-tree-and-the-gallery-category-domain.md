# Écrire les règles des catégories de la galerie

> `cf96eec` · *Add the shared tree and the Gallery category domain*
> vendredi 18 décembre 2026, 14:30 · 25 fichiers, +1449 −0 · sur `main`

## Le changement

- `src/Domain/SharedKernel/Tree/` *(nouveau)* : parents, enfants, profondeur. Il s'arrête même si les données forment une
  boucle.
- `Category.php` *(nouveau)* : on ne peut pas ranger une catégorie sous elle-même (422), ni supprimer une catégorie qui
  contient quelque chose (409).

---

[← précédent](2026-12-18-1318-seed-demo-surveys-and-document-the-module.md) · [index](README.md) · [suivant →](2026-12-18-1433-add-the-gallery-image-domain.md)
