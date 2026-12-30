# Compter les messages reçus dans plusieurs états

> `3426966` · *Count the received messages in several states*
> mardi 29 décembre 2026, 18:05 · 12 fichiers, +57 −36 · sur `main`

## En bref

La liste des messages reçus accepte plusieurs états à la fois. Le compteur, lui, n'en lisait qu'un, et ignorait
sans rien dire la forme à plusieurs :

```text
GET …?state[]=unread            la liste → les non lus
GET …/count?state[]=unread      le compteur → le total de la boîte     ← faux, sans erreur
```

Le compteur lit maintenant la même chose que la liste.

## Fichier par fichier

Le même changement traverse les couches, du bord vers la base :

| Fichier | Avant | Après |
|---|---|---|
| `ReceivedMessageCountProvider.php` | un texte | une liste de textes |
| `DisplayReceivedMessageCountQuery.php` | `?string $state` | `array $states` |
| `DisplayReceivedMessageCountQueryHandler.php` | un état vérifié | chaque état vérifié |
| `ReceivedMessageRepositoryInterface.php` | `?ReceivedMessageState` | `list<ReceivedMessageState>` |
| `DoctrineReceivedMessageRepository.php` | `state = :state` | `state IN (:states)` |

Une liste vide veut dire « tous les états », comme `null` avant. `SendMessageCommandHandler.php`, qui compte les
non lus avant un envoi, s'adapte à la nouvelle signature. `MailboxCountResource.php` documente `state[]`.

## Les tests

Un même test vérifie désormais la liste **et** le compteur pour chaque filtre : ils ne peuvent plus diverger sans
qu'il échoue. Un état inconnu parmi d'autres est refusé des deux côtés.

---

[← précédent](2026-12-29-1804-refuse-the-message-of-a-deleted-account.md) · [index](README.md) · [suivant →](2026-12-29-1812-cover-the-contact-form-api-with-exact-and-edge-cases.md)
