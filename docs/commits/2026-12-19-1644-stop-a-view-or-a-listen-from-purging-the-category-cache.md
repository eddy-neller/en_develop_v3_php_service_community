# Ne plus vider le cache des catégories à chaque vue

> `13ebec3` · *Stop a view or a listen from purging the category cache*
> samedi 19 décembre 2026, 16:44 · 14 fichiers, +90 −49 · sur `main`

## En bref

Galerie et jukebox n'avaient qu'une étiquette de cache chacun. Regarder une image vidait donc aussi le menu des catégories,
qu'une vue ne change pas.

| Événement | Ce qui est vidé |
|---|---|
| une vue, une écoute | les images, ou les morceaux |
| tout le reste (ajout, déplacement…) | les deux, car les totaux changent |

---

[← précédent](2026-12-19-1639-expose-the-subcategory-count-in-the-jukebox-category-list.md) · [index](README.md) · [suivant →](2026-12-20-1528-let-fixtures-upload-partner-and-article-images-by-name.md)
