# Les compteurs du forum, justes même à plusieurs

> `dbe8aef` · *Persist forum categories, topics and posts in PostgreSQL*
> dimanche 20 décembre 2026, 18:07 · 21 fichiers, +2618 −1

## En bref

Une page de forum affiche « 17 sujets, 240 messages, dernier message par Paul ». Tout recompter à chaque affichage serait lent. Ces
nombres sont donc **enregistrés**. Le danger est connu : un nombre enregistré peut devenir faux, et le rester.

Ce commit écrit la persistance du forum autour de cette seule question.

```text
une réponse arrive
  1. verrouiller le sujet, puis sa catégorie
  2. enregistrer le message
  3. + 1 au sujet, + 1 à la catégorie, + 1 à l'auteur
  4. rechercher le dernier message
tout dans la même transaction : tout, ou rien
```

## Fichier par fichier

### `ForumCounters.php` *(nouveau)* : le cœur du commit

Trois règles, écrites dans son en-tête :

1. **Ajouter en SQL** (`post_count = post_count + 1`), jamais réécrire une valeur lue. Deux réponses simultanées comptent bien pour
   deux.
2. **Rechercher** le dernier message au lieu de le deviner. L'ancienne application avait une requête par cas (ajout, suppression,
   déplacement) ; ici, une seule question : « lequel est le plus récent ? »
3. **Verrouiller toujours dans le même ordre** : le sujet, puis les catégories par identifiant. Sinon deux écritures s'attendraient
   l'une l'autre.

### `DoctrineTopicRepository.php` *(nouveau)*

Déplacer un sujet transfère ses compteurs. La catégorie de départ est **relue en base** sous verrou : celle gardée en mémoire peut
dater d'avant un autre déplacement.

### `DoctrinePostRepository.php` *(nouveau)*

Supprimer deux fois le même message ne décompte qu'une fois : le message est recherché de nouveau, une fois le sujet verrouillé.

### `DoctrineCategoryRepository.php` *(nouveau)*

Les catégories ont un rang, de 1 à *n*, sans trou. Toute la fratrie est renumérotée à chaque changement, ce qui répare aussi un ancien
trou. Un verrou nommé fait passer ces changements un par un, sans gêner les messages.

### `CategoryEntity.php`, `TopicEntity.php`

Les compteurs sont marqués « jamais écrits par Doctrine ». Sans cela, renommer une catégorie réécrirait son ancien nombre de messages.

### `Version20261220100000.php` *(nouveau)*

La base sert de dernier filet :

| Règle | Ce qu'elle empêche |
|---|---|
| `CHECK (post_count >= 0)` | un compteur négatif passe pour normal |
| `NULLS NOT DISTINCT` | deux catégories principales du même nom |
| `RESTRICT` | supprimer une catégorie encore remplie |
| `CASCADE` | des messages sans sujet |

## Les tests

Après chaque écriture, `assertCountersMatchTheContent()` **recompte tout** et compare. Aucune erreur de calcul ne passe inaperçue. Les
autres vérifient la double suppression, la réponse à un sujet supprimé et la suppression du dernier message.

## Ce qui restait à découvrir

La règle d'ordre était écrite, mais trois endroits ne la suivaient pas encore : l'ordre des **auteurs** (`f08b137`), celui des lots de
modération (`faf08ca`), et des lectures sans verrou (`f01eab1`, `092c019`). Ils sont corrigés une semaine plus tard.

---

[← précédent](2026-12-20-1758-add-the-forum-domain-categories-topics-and-posts.md) · [index](README.md) · [suivant →](2026-12-20-2028-add-the-forum-use-cases-categories-topics-posts-and-reads.md)
