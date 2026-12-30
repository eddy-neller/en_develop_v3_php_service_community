# Décrire comment les listes de catégories lisent leurs filtres

> `46f8709` · *Describe how the category lists read their filters*
> mardi 29 décembre 2026, 16:41 · 2 fichiers, +6 −4 · sur `main`

## Le changement : les deux `CategoryCollectionProvider.php` (galerie et jukebox)

Commentaire seulement. Il disait que tout filtre illisible est ignoré. Depuis `abd9ca3`, ce n'est plus vrai pour
`parent` : un identifiant mal formé répond **422** avant d'arriver ici. Le niveau et la recherche, eux, sont
toujours ignorés quand ils sont illisibles.

---

[← précédent](2026-12-29-1640-cover-the-gallery-api-with-exact-and-edge-cases.md) · [index](README.md) · [suivant →](2026-12-29-1646-read-a-parent-category-whatever-the-case-of-its-identifier.md)
