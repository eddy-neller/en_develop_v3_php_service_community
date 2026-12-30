# Retirer l'auteur des images et des morceaux

> `14e7df2` · *Drop the author of gallery images and songs*
> vendredi 25 décembre 2026, 21:46 · 108 fichiers, +263 −1748 · sur `main`

## En bref

Galerie et jukebox ne se gèrent que dans l'administration. L'auteur décidait seulement de ce qu'un modérateur pouvait modifier.
Désormais, seul un administrateur ajoute, modifie ou supprime.

## Fichier par fichier

- `Version20261225100000.php` et `Version20261225100100.php` *(nouveaux)* : retirent la colonne `owner_id`.
- Les deux handlers qui oubliaient l'auteur d'un compte supprimé disparaissent.

## À retenir

Revenir en arrière recrée la colonne **vide** : les auteurs sont perdus.

---

[← précédent](2026-12-25-2052-run-the-validation-translations-test.md) · [index](README.md) · [suivant →](2026-12-26-1745-add-a-route-listing-every-song-of-a-category.md)
