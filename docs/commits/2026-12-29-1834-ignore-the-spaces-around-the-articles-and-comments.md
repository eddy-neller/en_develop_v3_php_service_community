# Ignorer les espaces autour des articles et des commentaires

> `bf4d811` · *Ignore the spaces around the articles and comments*
> mardi 29 décembre 2026, 18:34 · 5 fichiers, +47 −12 · sur `main`

## Le changement : les quatre DTO d'écriture des actualités

`normalizer: 'trim'` sur `NotBlank` et `Length`, pour la même raison que `fbbad82` : un texte à sa longueur
maximale, suivi d'une espace ou d'un retour à la ligne, était refusé alors que ces espaces sont retirées.

Pour les articles, la règle s'applique **dans** chaque traduction, anglaise et française.

## Les tests

Un article et un commentaire à leur longueur maximale, entourés d'espaces, à la création et à la modification.
Un texte fait d'espaces, ou trop court sans elles, est refusé avec le nom de son champ (`title[en]`).

---

[← précédent](2026-12-29-1832-refuse-the-articles-and-comments-of-a-deleted-account.md) · [index](README.md) · [suivant →](2026-12-29-1835-correct-what-the-search-of-the-articles-covers.md)
