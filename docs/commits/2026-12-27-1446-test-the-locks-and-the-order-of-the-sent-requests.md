# Des tests qui voient vraiment un verrou manquer

> `865cbf8` · *Test the locks and the order of the sent requests*
> dimanche 27 décembre 2026, 14:46 · 4 fichiers, +97 −2

## En bref

La méthode : retirer une règle dans le code, lancer les tests, regarder s'ils rougissent. Quatre fois, **rien n'a bougé** :

| Règle retirée | Conséquence réelle, invisible des tests |
|---|---|
| compter après avoir verrouillé | deux acceptations simultanées dépassent la limite |
| verrouiller la ligne | deux réponses à la même demande se marchent dessus |
| verrouiller les deux membres dans un ordre fixe | deux demandes croisées se bloquent |
| trier les envois par date d'envoi | l'auteur devine qui l'a ignoré |

Ce commit n'ajoute que des tests. Aucun code de production ne change : il était juste, mais rien ne l'aurait défendu.

## Fichier par fichier

### `InMemoryContactRepository.php`

Le repository simulé note maintenant la **suite** de ses appels, pas seulement leur présence. « Il a verrouillé » ne suffit pas : il
faut « il a verrouillé **avant** de compter ».

### `AnswerContactTest.php`, `RequestContactTest.php`

```php
['findByIdForUpdate', 'lockMembers', 'countAcceptedOf', 'countAcceptedOf']
```

L'ordre exact est vérifié : la ligne, les membres, puis les comptes.

### `DoctrineContactRepositoryTest.php`

- Pour le verrou de ligne, il interroge `pg_locks`, la table où PostgreSQL liste ses verrous. Zéro avant, un après.
- Pour l'ordre, il compare les verrous pris dans un sens puis dans l'autre.
- Pour le tri, il répond à une demande et vérifie qu'elle ne change **pas de place** dans la liste.

## Pourquoi le dernier cas est intéressant

Personne ne verrait une fuite d'information dans un ordre de tri. Pourtant, si les demandes répondues remontaient, une demande ignorée
bougerait dans la liste de son auteur. Il suffirait de comparer deux visites pour comprendre.

---

[← précédent](2026-12-27-1433-hide-from-its-author-that-a-request-was-ignored.md) · [index](README.md) · [suivant →](2026-12-27-1519-compare-uuids-regardless-of-case.md)
