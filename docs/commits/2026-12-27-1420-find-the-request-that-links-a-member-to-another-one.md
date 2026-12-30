# Savoir d'un coup si deux membres se connaissent

> `199c38f` · *Find the request that links a member to another one*
> dimanche 27 décembre 2026, 14:20 · 9 fichiers, +295 −3

## En bref

Le profil d'un membre propose « demander en contact ». Pour savoir s'il fallait afficher ce bouton, l'écran lisait **tout** le carnet.
La limite est passée à 200 contacts : une seule page ne suffit plus, et l'écran pouvait proposer une demande à quelqu'un de déjà connu.

```text
Avant   GET /contacts?page=1,2…            → chercher soi-même
Après   GET /contacts/with/{identifiant}   → une demande, ou rien
```

## Fichier par fichier

### `DisplayContactWithMemberQueryHandler.php` *(nouveau)*

Il cherche la demande entre les deux membres **quel que soit le sens** et quel que soit son état. Qui a demandé à qui se lit dans le
résultat.

Il réutilise `findBetween()`, déjà écrit pour empêcher deux demandes croisées.

### `ContactWithMemberProvider.php` *(nouveau)*

Le premier membre vient **du jeton**, jamais de l'adresse. On ne peut donc pas demander si deux autres personnes se connaissent.

### `ContactResource.php` : une liste plutôt qu'un 404

La réponse est une liste d'un élément, vide si rien ne les lie. Ne pas se connaître est le cas le plus **ordinaire**, pas une erreur.
Un 404 aurait rempli les journaux et la console du navigateur, et obligé l'écran à traiter une erreur normale.

## Les tests

| Cas | Résultat |
|---|---|
| contact accepté, vu par l'auteur puis par le destinataire | la même demande |
| demande reçue, demande ignorée | présentes |
| inconnu, soi-même | liste vide |
| sans connexion | 401 |

## Un défaut révélé ici

Quand l'autre membre a **ignoré** la demande, cette adresse le disait à son auteur, comme toutes les autres lectures du module. Le site
l'affichait « en attente », mais la réponse de l'API suffisait à le deviner. C'est corrigé treize minutes plus tard par `8d65ff7`.

---

[← précédent](2026-12-27-1412-lock-the-topics-of-a-moderation-batch-in-a-fixed-order.md) · [index](README.md) · [suivant →](2026-12-27-1421-read-a-topic-locked-before-editing-or-moving-it.md)
