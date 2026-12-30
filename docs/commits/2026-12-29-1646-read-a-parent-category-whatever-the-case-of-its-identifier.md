# Lire une catégorie parente quelle que soit la casse

> `e84bc42` · *Read a parent category whatever the case of its identifier*
> mardi 29 décembre 2026, 16:46 · 4 fichiers, +10 −2 · sur `main`

## Le changement : les deux `DisplayListCategoryQueryHandler.php` (galerie et jukebox)

Le filtre `?parent=` comparait le texte reçu à l'identifiant enregistré, qui est en minuscules. Une catégorie
désignée en majuscules semblait donc n'avoir aucun enfant, sans erreur.

L'identifiant passe maintenant par `CategoryId`, qui le met en minuscules. Il le fait partout ailleurs : c'est
ce filtre qui sautait l'étape.

## Les tests

Un cas par module : « Children of Art, in upper case ».

---

[← précédent](2026-12-29-1641-describe-how-the-category-lists-read-their-filters.md) · [index](README.md) · [suivant →](2026-12-29-1648-sort-titles-without-their-case-nor-their-accents.md)
