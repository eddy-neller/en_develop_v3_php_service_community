# Un compte supprimé laisse ses articles, sans son nom

> `9c51c95` · *Forget the News authorship of a deleted account*
> samedi 19 décembre 2026, 15:22 · 7 fichiers, +291 −7

## En bref

Quand un compte disparaît, que deviennent ses articles et ses commentaires d'actualité ? Ils restent, **sans auteur**. Les supprimer
trouerait des discussions ; garder le nom ne respecterait pas la suppression.

## Fichier par fichier

### `ForgetNewsArticleAuthorOnUserDeletedHandler.php`, `ForgetNewsCommentAuthorOnUserDeletedHandler.php` *(nouveaux)*

Deux réactions à la même annonce, `identity.user.deleted`. Pourquoi deux, et pas une qui fait tout ?

L'inbox retient le couple **annonce + réaction**. Si l'effacement des commentaires échoue, le message est rejoué, et les articles, déjà
faits, sont sautés. Avec une seule réaction, un échec à la fin aurait refait tout le début.

Chacune se contente de traduire, à l'intérieur de `once()` :

```php
new ForgetArticleAuthorCommand($event->userAccountId)
```

### Pourquoi les compteurs ne bougent pas

Le commentaire reste visible, donc le nombre de commentaires de l'article reste juste. C'est écrit dans la réaction, car l'instinct
serait de le diminuer.

### `docs/integration_events.md`

La liste des réactions à une suppression s'était arrêtée au module Partenaires, alors que la galerie et le jukebox avaient ajouté la
leur. Elle est complète, et donne la règle : **tout module qui garde un identifiant de compte ajoute sa réaction**.

## Les tests

| Cas | Ce qu'il prouve |
|---|---|
| traduction | la bonne commande, avec le bon compte |
| déjà traitée | aucune commande |
| commande en échec | l'erreur remonte, donc le message sera rejoué |

## Ce qu'il faut surveiller

Rien n'oblige techniquement un nouveau module à écrire sa réaction. Un oubli laisserait un identifiant orphelin, sans erreur. La
documentation est le seul rappel.

---

[← précédent](2026-12-19-1521-expose-news-articles-and-comments-under-api-community-news.md) · [index](README.md) · [suivant →](2026-12-19-1524-load-news-fixtures-and-record-the-module-as-done.md)
