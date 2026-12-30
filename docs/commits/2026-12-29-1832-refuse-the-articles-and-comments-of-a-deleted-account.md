# Refuser les articles et les commentaires d'un compte supprimé

> `f852b13` · *Refuse the articles and comments of a deleted account*
> mardi 29 décembre 2026, 18:32 · 10 fichiers, +125 −2 · sur `main`

## En bref

Troisième module touché, après les contacts (`cd57975`) et la messagerie (`a330095`). Les textes du compte
avaient déjà perdu leur auteur ; un article ou un commentaire écrit ensuite, avec le vieux jeton, gardait son
identifiant pour toujours.

## Fichier par fichier

| Fichier | Ce qui change |
|---|---|
| `NewsAuthorDirectoryInterface.php`, `DoctrineNewsAuthorDirectory.php` | `isDeleted()` |
| `CreateArticleCommandHandler.php` | la vérification, avant celle du titre déjà pris |
| `PostCommentCommandHandler.php` | la vérification, avant la recherche de l'article |
| `DeletedAuthorException.php` *(nouveau)* | 403, « Ce compte a été supprimé » |

Dans les deux cas, elle a lieu **dans** la transaction qui écrit.

Ce commit ne touche que l'écriture d'un texte nouveau, pas les modifications.

## Les tests

Un test par handler, un test d'intégration du statut, et un test d'API qui sert de témoin : le compte supprimé
reçoit 403 en français, mais un membre **pas encore connu ici** écrit toujours.

---

[← précédent](2026-12-29-1828-cover-the-news-api-with-exact-and-edge-cases.md) · [index](README.md) · [suivant →](2026-12-29-1834-ignore-the-spaces-around-the-articles-and-comments.md)
