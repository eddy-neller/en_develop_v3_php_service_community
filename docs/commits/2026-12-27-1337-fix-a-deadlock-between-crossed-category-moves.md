# Deux déplacements croisés ne se bloquent plus

> `4dbe213` · *Fix a deadlock between crossed category moves*
> dimanche 27 décembre 2026, 13:37 · 4 fichiers, +85 −4

## En bref

Déplacer une image change deux compteurs : − 1 à la catégorie quittée, + 1 à l'autre. Chaque correction **verrouille** sa ligne
jusqu'à la fin de la transaction. Deux personnes déplacent en sens inverse :

```text
Ana   (Art → Nature)   verrouille Art      … attend Nature
Bob   (Nature → Art)   verrouille Nature   … attend Art
→ chacun attend l'autre : PostgreSQL en annule un
```

Le remède est classique : **toujours prendre les verrous dans le même ordre**. Bob commence maintenant par Art, comme Ana. Il attend
son tour, puis passe.

## Fichier par fichier

### `DoctrineImageRepository.php`, `DoctrineSongRepository.php`

```php
$deltas = [$previousCategoryId => -1, $categoryId => 1];
ksort($deltas, SORT_STRING);
```

Les deux corrections sont triées par identifiant de catégorie, quel que soit le sens du déplacement. `SORT_STRING` n'est pas
décoratif : par défaut, PHP pourrait comparer comme des nombres deux identifiants qui y ressemblent.

Le jukebox avait la même écriture, donc le même défaut.

## Les tests

`testTheCountersAreCorrectedInTheSameOrderBothWays` est ingénieux. Provoquer un vrai blocage demande deux connexions et un peu de
chance. Le test lit plutôt `cmin`, une colonne cachée de PostgreSQL : le **rang de la commande** qui a écrit chaque ligne. Il vérifie
que ce rang est le même pour un aller et pour un retour.

| Cas | Ce qu'il prouve |
|---|---|
| dans un sens | ordre par identifiant |
| **dans l'autre** | même ordre : l'ancien code échoue ici |

## Ce qui n'a pas changé

Le résultat des compteurs était juste. Seul un des deux déplacements pouvait échouer, avec une erreur 500, sous forte activité.

## La règle gagnée

Toute écriture qui touche plusieurs lignes doit les prendre dans un ordre fixe. Le forum est revu dans la même journée (`f08b137`,
`faf08ca`).

---

[← précédent](2026-12-27-1318-fix-the-deadlock-comments-of-the-member-locks.md) · [index](README.md) · [suivant →](2026-12-27-1351-update-the-contact-rules-in-the-module-table.md)
