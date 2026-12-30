# Des boîtes aux lettres qui ne débordent pas

> `0a6c149` · *Persist messages and their received copies in PostgreSQL*
> lundi 21 décembre 2026, 09:30 · 15 fichiers, +1301 −0

## En bref

L'ancienne application comptait les messages d'une boîte, puis écrivait. Deux envois simultanés comptaient tous les deux 79, et la
boîte passait à 81. Ici, les envois vers une même boîte passent **l'un après l'autre**.

## Fichier par fichier

### `DoctrineReceivedMessageRepository.php` *(nouveau)*

`lockMailboxes()` pose un verrou nommé par boîte, relâché tout seul à la fin de la transaction. Pourquoi pas un verrou sur une ligne ?
Parce qu'une boîte vide n'a aucune ligne à verrouiller.

```php
sort($ids);
foreach ($ids as $id) { /* pg_advisory_xact_lock(...) */ }
```

Le `sort()` compte autant que le verrou. Ana écrit à Bob et Carla, Dan à Carla et Bob : sans ordre commun, chacun prendrait une boîte
et attendrait l'autre.

Les lots de copies sont verrouillés de la même façon, par identifiant.

### `DoctrineMessageRepository.php` *(nouveau)*

`forgetSender()` répond à la suppression d'un compte :

| Le message de ce compte | Ce qu'il devient |
|---|---|
| encore dans une boîte | gardé, sans auteur |
| plus dans aucune boîte | supprimé : personne ne peut le lire |

`deleteIfOrphan()` fait le même ménage quand la dernière copie d'un message sans auteur est supprimée.

### `MessageEntity.php` *(nouveau)*

Les destinataires sont dans une colonne JSON. Une vraie table serait plus classique, mais on ne **cherche** jamais par destinataire
ici : on les affiche. Les copies servent à la recherche.

### `DoctrineMailboxMemberDirectory.php` *(nouveau)*

Il lit les pseudos en **une** requête par page. Un membre supprimé n'y est pas ; un membre dont le pseudo n'est pas encore arrivé y est,
sans pseudo.

### `Version20261221100000.php` *(nouveau)*

- Une seule copie par message et par destinataire.
- Un message ne peut pas être supprimé tant qu'une copie s'y rattache.
- Les états possibles sont vérifiés par la base, ce que Doctrine ne sait pas décrire.

## Les tests

Ils tournent sur la vraie base. Chaque test reste dans une transaction, ce qui permet de **compter** les verrous encore tenus. Les
autres vérifient l'ordre des listes, le ménage des messages orphelins et le refus d'une copie sans message. J'ai lu la première moitié
de ces tests ; la suite n'a été que parcourue.

---

[← précédent](2026-12-21-0926-mirror-identitys-dev-accounts-as-fixture-members.md) · [index](README.md) · [suivant →](2026-12-21-0936-add-the-mailbox-use-cases-send-file-delete-and-read.md)
