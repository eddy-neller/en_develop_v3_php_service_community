# Ouvrir les routes de la galerie

> `63c34a9` · *Expose the Gallery API*
> vendredi 18 décembre 2026, 14:57 · 42 fichiers, +2478 −4 · sur `main`

## À retenir

Dans une modification, `parentId: null` veut dire « remonter à la racine », et un champ absent « ne rien changer ». Les deux
donnent `null` en PHP. `CategoryPatchInput` retient donc lesquels ont vraiment été envoyés.

---

[← précédent](2026-12-18-1449-add-the-gallery-use-cases.md) · [index](README.md) · [suivant →](2026-12-18-1500-seed-demo-galleries-and-document-the-module.md)
