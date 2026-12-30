# Refuser les sujets et les messages d'un compte supprimé

> `50cebee` · *Refuse the topics and posts of a deleted account*
> mardi 29 décembre 2026, 18:45 · 10 fichiers, +121 −1 · sur `main`

## En bref

Dernier module touché, après les contacts (`cd57975`), la messagerie (`a330095`) et les actualités (`f852b13`).
Le forum avait une conséquence de plus : il tient un **compteur de messages** par auteur, effacé avec le compte.
Un message écrit ensuite le recréait.

## Fichier par fichier

| Fichier | Ce qui change |
|---|---|
| `ForumAuthorDirectoryInterface.php`, `DoctrineForumAuthorDirectory.php` | `isDeleted()` |
| `OpenTopicCommandHandler.php` | la vérification, avant la recherche de la catégorie |
| `ReplyToTopicCommandHandler.php` | la vérification, avant de verrouiller le sujet |
| `DeletedAuthorException.php` *(nouveau)* | 403, « Ce compte a été supprimé » |

## Les tests

Un test par handler, un test d'intégration du statut, et un test d'API : les deux écritures sont refusées en
français, les compteurs de la catégorie n'ont pas bougé, et un membre pas encore connu ici écrit toujours.

---

[← précédent](2026-12-29-1843-cover-the-forum-api-with-exact-and-edge-cases.md) · [index](README.md) · [suivant →](2026-12-29-1847-ignore-the-spaces-around-the-forum-texts.md)
