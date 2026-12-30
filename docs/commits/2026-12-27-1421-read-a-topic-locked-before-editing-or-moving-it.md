# Modifier un sujet pendant qu'on le déplace

> `f01eab1` · *Read a topic locked before editing or moving it*
> dimanche 27 décembre 2026, 14:21 · 6 fichiers, +13 −5

## En bref

Le lot de modération venait d'être corrigé (`faf08ca`). La même faiblesse existait pour modifier ou déplacer **un** sujet :

```text
Ana ouvre le sujet, en mémoire : catégorie A
Bob le déplace vers B          → A − 1, B + 1
Ana enregistre son titre       → l'application croit voir un retour vers A → A + 1, B − 1
→ le sujet est bien dans B, mais les compteurs disent A
```

Les chiffres restaient faux **pour toujours**, sans aucune erreur.

## Fichier par fichier

### `UpdateTopicCommandHandler.php`, `MoveTopicCommandHandler.php`

```php
$topic = $this->topics->findByIdForUpdate($topicId) ?? throw new TopicNotFoundException();
```

Un mot de plus dans le nom, et la seconde personne attend que la première ait fini. Elle lit alors la vraie catégorie. Répondre à un
sujet le faisait déjà ; les deux autres écritures avaient été oubliées.

### `ModerateTopicsCommandHandler.php`

Seul son commentaire change. Il disait que le sujet « revenait » dans l'ancienne catégorie. En cherchant à le reproduire, on a vu que
non : la sauvegarde n'écrit pas la catégorie si elle n'a pas changé dans l'objet. Seuls les compteurs dérivent.

### `docs/lock.md`

La liste de ce que ce verrou protège est complétée.

## Les tests

Les deux tests vérifient que le sujet est **lu verrouillé**, par le repository simulé qui note ses appels. Ils ne reproduisent pas les
deux personnes simultanées ; le verrou lui-même est testé sur la vraie base ailleurs.

## Ce qu'il en coûte

Deux modérateurs sur le **même** sujet se suivent au lieu de se croiser. C'est une question de millisecondes, et seulement pour ce
sujet.

---

[← précédent](2026-12-27-1420-find-the-request-that-links-a-member-to-another-one.md) · [index](README.md) · [suivant →](2026-12-27-1428-read-the-topics-of-a-forgotten-author-locked.md)
