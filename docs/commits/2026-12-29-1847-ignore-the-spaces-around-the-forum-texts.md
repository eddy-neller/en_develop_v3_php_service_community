# Ignorer les espaces autour des textes du forum

> `a2ced36` · *Ignore the spaces around the forum texts*
> mardi 29 décembre 2026, 18:47 · 7 fichiers, +69 −10 · sur `main`

## Le changement : les six DTO d'écriture du forum

`normalizer: 'trim'`, comme `fbbad82` et `bf4d811` : un titre, un message ou un nom de catégorie à sa longueur
maximale, suivi d'une espace, n'est plus refusé.

`NotBlank` ne le reçoit que là où il existait. Dans les modifications où le champ est facultatif, c'est la
longueur minimale qui refuse un texte fait d'espaces.

## Les tests

Un test par type de texte (catégorie, sujet, message), à la création et à la modification.

---

[← précédent](2026-12-29-1845-refuse-the-topics-and-posts-of-a-deleted-account.md) · [index](README.md) · [suivant →](2026-12-29-1848-count-a-topic-moderated-twice-only-once.md)
