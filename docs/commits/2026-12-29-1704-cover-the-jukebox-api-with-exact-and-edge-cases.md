# Couvrir l'API du jukebox, cas exacts et cas limites

> `57f7c14` · *Cover the jukebox API with exact and edge cases*
> mardi 29 décembre 2026, 17:04 · 1 fichier, +701 −91 · sur `main`

## En bref

Même travail que pour la galerie (`2ffc645`), dont le jukebox partage la structure. Aucun code de production ne
change.

## Ce qui est propre au jukebox

| Sujet | Exemple |
|---|---|
| Origine du titre | celui qu'on donne, sinon celui inscrit dans le MP3, sinon le nom du fichier |
| Fichiers | le plus lourd est accepté, et mesuré par le service ; un fichier refusé n'est jamais stocké |
| Écoutes | une écoute refusée ne compte pas |

## À retenir

Les trois commits suivants portent sur le titre d'un morceau : son encodage, son origine et son tri.

---

[← précédent](2026-12-29-1648-sort-titles-without-their-case-nor-their-accents.md) · [index](README.md) · [suivant →](2026-12-29-1710-refuse-a-form-text-that-is-not-encoded-in-utf-8.md)
