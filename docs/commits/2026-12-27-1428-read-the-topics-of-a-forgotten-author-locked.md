# Oublier un auteur sans fausser les compteurs

> `092c019` · *Read the topics of a forgotten author locked*
> dimanche 27 décembre 2026, 14:28 · 7 fichiers, +34 −12

## En bref

Quand un compte est supprimé, le forum efface son nom sur tous ses sujets. Il les lisait sans verrou, puis les enregistrait. Un sujet
déplacé entre les deux faussait les compteurs de deux catégories, comme expliqué dans `f01eab1`, sept minutes plus tôt.

C'est le troisième et dernier endroit : lot de modération, modification ou déplacement, et maintenant suppression de compte.

## Fichier par fichier

### `TopicRepositoryInterface.php`

`findByAuthor()` devient `findByAuthorForUpdate()`. L'ancienne disparaît, pour que personne ne la choisisse par habitude.

### `DoctrineTopicRepository.php`

La lecture était déjà triée par identifiant ; il manquait le verrou. L'ordre compte ici autant qu'ailleurs : un auteur peut avoir des
centaines de sujets, et un modérateur traiter un lot au même moment.

### `ForgetForumAuthorCommandHandler.php`

L'appel et le commentaire. Tout se passe déjà dans une seule transaction, donc les verrous tiennent jusqu'au bout.

### `docs/lock.md`

Le tableau est complet : toute écriture qui **sauvegarde** un sujet le lit maintenant verrouillé.

## Les tests

| Test | Ce qu'il prouve |
|---|---|
| `…LocksOnlyTheirTopicsInTheOrderOfTheIds` | seulement ses sujets, dans l'ordre fixe |
| `…NeedsATransactionToHoldItsLocks` | hors transaction, une erreur plutôt qu'un verrou inutile |
| `ForgetForumAuthorTest` | le cas d'usage demande bien la lecture verrouillée |

## Ce qu'il en coûte

Supprimer un compte très bavard bloque ses sujets le temps de l'opération. Elle a lieu dans le worker, pas pendant une page.

---

[← précédent](2026-12-27-1421-read-a-topic-locked-before-editing-or-moving-it.md) · [index](README.md) · [suivant →](2026-12-27-1433-hide-from-its-author-that-a-request-was-ignored.md)
