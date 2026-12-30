# Trier les titres sans la casse ni les accents

> `05d2ad8` · *Sort titles without their case nor their accents*
> mardi 29 décembre 2026, 16:48 · 15 fichiers, +107 −14 · sur `main`

## En bref

L'image `postgres:*-alpine` compare les textes octet par octet, **même si** sa configuration annonce
`en_US.utf8`. Dans cet ordre, les majuscules passent avant les minuscules et les accents après tout le reste.

```text
avant   Zoo, zebra, Éclair
après   Éclair, zebra, Zoo
```

## Fichier par fichier

### Les repositories Doctrine

Trier par `title` trie en fait par `slug`, c'est-à-dire le titre en minuscules et sans accents. Les actualités
le faisaient déjà. La correspondance change pour les partenaires, les sites, les sondages, et pour les images
et les morceaux triés par catégorie. L'arbre des catégories est lu dans le même ordre.

### Les deux `DisplayListCategoryQueryHandler.php`

Galerie et jukebox trient leurs catégories en mémoire. Ils utilisaient `mb_strtolower()`, qui règle la casse
mais pas les accents : ils comparent aussi le slug.

### `src/Infrastructure/AGENTS.md`

La règle, avec sa cause, et sa limite du moment : un morceau et un pseudo n'ont pas de slug. Ils sont traités
dans `09d7b3a` et `c24530c`.

## Les tests

`testATitleIsSortedWithoutItsCaseNorItsAccents` vérifie trois endroits à la fois : la liste, les
sous-catégories d'une catégorie, et le tri des images ou des morceaux par catégorie.

---

[← précédent](2026-12-29-1646-read-a-parent-category-whatever-the-case-of-its-identifier.md) · [index](README.md) · [suivant →](2026-12-29-1704-cover-the-jukebox-api-with-exact-and-edge-cases.md)
