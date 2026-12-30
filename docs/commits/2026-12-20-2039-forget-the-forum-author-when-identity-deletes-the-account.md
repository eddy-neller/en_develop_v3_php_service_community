# Un compte supprimé laisse ses messages, sans son nom

> `fb86e8c` · *Forget the forum author when identity deletes the account*
> dimanche 20 décembre 2026, 20:39 · 3 fichiers, +130 −1

## En bref

Le forum rejoint les modules qui réagissent à `identity.user.deleted`. Les sujets et les messages restent, sans auteur. Le **nombre de
messages** du membre, lui, disparaît.

## Fichier par fichier

### `ForgetForumAuthorOnUserDeletedHandler.php` *(nouveau)*

```php
$this->ledger->once($event->eventId, self::class, fn () => $this->commandBus->dispatch(
    new ForgetForumAuthorCommand($event->userAccountId),
));
```

La forme est celle des autres modules, avec une différence : les actualités ont **deux** réactions (articles, commentaires), le forum
**une seule**. Ses sujets, ses messages et le compteur du membre se tiennent. Les séparer laisserait, en cas d'échec, un membre sans
nom mais avec son compteur. Une seule transaction fait tout, ou rien.

### Trois nombres, deux traitements

| Compteur | Après la suppression |
|---|---|
| messages d'un sujet, d'une catégorie | inchangé : les messages sont toujours là |
| messages **du membre** | effacé : il n'y a plus de membre à qui l'attribuer |

### `docs/integration_events.md`

La réaction rejoint la liste, avec la raison du regroupement.

## Les tests

La bonne commande part, une annonce déjà traitée est sautée, et une commande en échec laisse l'erreur remonter pour que le message
soit rejoué.

## Ce que ce commit laissait passer

Les sujets étaient lus **sans verrou**. Un sujet déplacé pendant l'effacement faussait les compteurs de deux catégories. C'est corrigé
une semaine plus tard par `092c019`.

---

[← précédent](2026-12-20-2038-expose-the-forum-api-under-api-community-forum.md) · [index](README.md) · [suivant →](2026-12-20-2041-load-a-demo-forum-and-record-the-forum-module-as-done.md)
