# Ignorer les espaces autour des textes de six modules

> `8cc5f83` · *Ignore the spaces around the texts of six modules*
> mardi 29 décembre 2026, 18:54 · 18 fichiers, +178 −57 · sur `main`

## En bref

`fbbad82`, `bf4d811` et `a2ced36` avaient corrigé le formulaire de contact, les actualités et le forum. Ce commit
applique la même règle à six autres modules : un texte se mesure **sans** les espaces autour, comme le fait le
Domain.

## Fichier par fichier

Douze DTO, deux par module (création et modification), avec le même `normalizer: 'trim'` :

| Module | Textes concernés |
|---|---|
| Livre d'or | auteur, message |
| Sondages | titre, et chaque réponse |
| Galerie, jukebox | titre et description d'une catégorie |
| Partenaires | titre, adresse, description dans les deux langues |
| Sites | titre, adresse, technologie, rôle et description dans les deux langues |

## Les tests

Un cas « Longest texts, with spaces around » par module. Les cas « fait d'espaces » attendaient un message du
Domain, sans nom de champ (« The title cannot be empty ») ; ils attendent maintenant celui du DTO
(« title: This value should not be blank »).

---

[← précédent](2026-12-29-1849-correct-what-the-search-of-the-topics-covers.md) · [index](README.md) · [suivant →](2026-12-29-2127-leave-no-file-behind-when-several-are-sent-at-once.md)
