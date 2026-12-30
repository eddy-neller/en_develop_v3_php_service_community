# Chaque règle métier porte un nom

> `30f6850` · *Name every domain rule in an assert method*
> dimanche 27 décembre 2026, 15:42 · 17 fichiers, +375 −157

## En bref

Les objets métier refusaient des choses au milieu de leurs méthodes, avec des `if` et des `throw`. Pour connaître la règle, il fallait
lire la condition.

```php
// avant
if (null === $this->imageName) { throw new ArticleImageRequiredException(); }
// après
$this->assertHasImage();
```

Le début d'une méthode devient une **liste de règles**, lisible d'un coup d'œil. Aucun refus, aucun message, aucun code d'erreur ne
change.

## Fichier par fichier

### `src/Domain/AGENTS.md` : la règle, et la nuance qui compte

Un `throw` ne s'écrit que dans une méthode `assertXxx()`. Le nom dit la règle : `assertHasImage()`, jamais `check()`.

Surtout, il y a **deux sortes** de règles, à ne pas confondre :

| Sorte | Exemple | Quand la vérifier |
|---|---|---|
| toujours vraie | un compteur n'est pas négatif | à la création **et** à la relecture en base |
| condition d'une action | 50 demandes au plus | au moment de l'action seulement |

Vérifier un plafond à la relecture serait dangereux. Le jour où il baisse de 50 à 30, les membres qui en ont 40 deviendraient
**illisibles**.

### `Contact.php`

Le plus parlant. Créer une demande commence maintenant par quatre lignes : pas avec soi-même, pas de demande existante, de la place pour
un contact, de la place pour une demande.

### `Question.php`

Un peu plus qu'un déplacement : une boucle de recherche devient `findAnswer()`, qui rend la réponse ou `null`. Le refus s'écrit alors
`?? throw`, la seule exception permise, pour un élément introuvable.

### Les treize autres objets

Le même geste, dans le forum, la galerie, le jukebox, la messagerie, les membres, les actualités, les partenaires, le portfolio et les
sondages.

### `DomainConventionTest.php`

Il lit le code et refuse tout `throw` placé ailleurs. La convention ne repose donc pas sur la mémoire de chacun.

## Ce qui prouve que rien n'a changé

Aucun test de comportement n'est modifié par ce commit. Ils vérifient les mêmes refus, avec les mêmes messages.

---

[← précédent](2026-12-27-1520-cut-slugs-at-128-characters.md) · [index](README.md) · [suivant →](2026-12-27-1619-refuse-a-negative-click-count-when-loading.md)
