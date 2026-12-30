# Enregistrer la galerie

> `f9e3803` · *Persist gallery categories and images in PostgreSQL*
> vendredi 18 décembre 2026, 14:39 · 20 fichiers, +1650 −15 · sur `main`

## En bref

Chaque catégorie connaît seulement son parent. Déplacer une branche change **une** colonne. L'ancien site recalculait des
numéros dans tout l'arbre.

## À retenir

- Le nombre d'images est tenu par des « + 1 » et « − 1 » en SQL. La base refuse un nombre négatif.
- `lockTree()` : un seul changement d'arbre à la fois. Sans cela, deux déplacements croisés pourraient former une boucle.

---

[← précédent](2026-12-18-1433-add-the-gallery-image-domain.md) · [index](README.md) · [suivant →](2026-12-18-1449-add-the-gallery-use-cases.md)
