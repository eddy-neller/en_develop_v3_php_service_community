# Modérer plusieurs sujets sans se gêner

> `faf08ca` · *Lock the topics of a moderation batch in a fixed order*
> dimanche 27 décembre 2026, 14:12 · 6 fichiers, +49 −30

## En bref

Un modérateur peut agir sur plusieurs sujets d'un coup. Deux défauts se cachaient dans ce lot :

1. **L'ordre venait du client.** Ana coche 1 puis 2, Bob coche 2 puis 1 : chacun verrouille un sujet et attend l'autre. PostgreSQL
   annule un des lots.
2. **La lecture était sans verrou.** Un sujet déplacé entre la lecture et l'enregistrement était sauvegardé avec son ancienne
   catégorie en mémoire.

## Fichier par fichier

### `TopicRepositoryInterface.php`

`findByIds()` devient `findByIdsForUpdate()`. L'ancienne disparaît : une lecture sans verrou, suivie d'une sauvegarde, était toujours
une erreur ici.

Le résultat change de forme : un tableau **rangé par identifiant**, et non plus dans l'ordre demandé. L'ordre des verrous et l'ordre
de la réponse sont ainsi deux choses séparées.

### `DoctrineTopicRepository.php`

`ORDER BY t.id` et un verrou d'écriture. Les deux vont ensemble : c'est l'ordre de lecture qui devient l'ordre des verrous.

### `ModerateTopicsCommandHandler.php`

Il replace les sujets dans l'ordre demandé, et refuse tout le lot si l'un est inconnu.

### `docs/lock.md`

La méthode rejoint le tableau des verrous.

## Les tests

| Test | Ce qu'il prouve |
|---|---|
| `…LocksInTheOrderOfTheIdsAndSkipsUnknownOnes` | même ordre, que la demande soit à l'endroit ou à l'envers |
| `…NeedsATransactionToHoldItsLocks` | hors transaction, une erreur : le verrou ne durerait pas |

## Une explication à corriger

Le message dit qu'un sujet « revenait dans son ancienne catégorie ». Dix minutes plus tard, `f01eab1` montre que non : seuls les
**compteurs** étaient faussés. Le correctif était bon, la raison donnée ne l'était pas tout à fait.

---

[← précédent](2026-12-27-1411-uncount-the-authors-of-a-deleted-topic-in-a-fixed-order.md) · [index](README.md) · [suivant →](2026-12-27-1420-find-the-request-that-links-a-member-to-another-one.md)
