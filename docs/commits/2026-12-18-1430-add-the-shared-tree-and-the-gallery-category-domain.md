# Un arbre de catégories qui ne peut pas boucler

> `cf96eec` · *Add the shared tree and the Gallery category domain*
> vendredi 18 décembre 2026, 14:30 · 25 fichiers, +1449 −0

## En bref

La galerie range ses images dans des catégories, elles-mêmes dans d'autres, sans limite de profondeur. Une telle structure a un piège :

```text
Peinture → Huile → Portrait
Déplacer « Peinture » sous « Portrait » → une boucle, détachée de tout, que personne ne peut plus atteindre
```

Ce commit écrit les règles, sans base ni API : d'abord l'outil qui sait lire un arbre, puis la catégorie qui s'en sert.

## Fichier par fichier

### `src/Domain/SharedKernel/Tree/Tree.php` *(nouveau)*

Il se construit à partir d'une liste plate (« Huile est sous Peinture ») et répond : ancêtres, descendants, profondeur, boucle ou non.

Deux précautions :

- **Pas de récursion** : une hiérarchie très profonde ne fait pas tomber PHP.
- **Les éléments déjà vus sont retenus.** Même si la base contenait une boucle, la lecture se termine. L'application l'empêche, mais un
  affichage ne doit pas dépendre de ce que l'écriture a réussi.

Il est dans la partie commune parce que le jukebox le reprendra.

### `src/Domain/Gallery/Model/Category.php` *(nouveau)*

La catégorie ne connaît **que son parent**. L'ancienne application gardait des bornes calculées pour chaque ligne : les tenir à jour
était la source de ses erreurs.

- `moveUnder()` refuse la boucle (422). Un commentaire prévient : l'arbre doit être lu **sous verrou**. Deux déplacements croisés
  pourraient sinon passer chacun le contrôle, et former la boucle à eux deux.
- `delete()` refuse une catégorie qui contient quelque chose (409). L'ancienne API emportait toute la branche sans prévenir.
- Changer un titre pour le même n'enregistre aucun fait.

Le nombre d'images n'est **pas** dans cet objet. S'il y était, corriger un titre réécrirait un ancien compte par-dessus le nouveau.

### Les exceptions et les événements *(nouveaux)*

Un événement par décision : création, correction, déplacement, suppression. Le déplacement porte l'ancien et le nouveau parent.

## Les tests

| Test | Ce qu'il prouve |
|---|---|
| `TreeTest`, déplacements | vers la racine, un voisin, un autre arbre : permis ; sous soi ou son enfant : refusé |
| arbre déjà en boucle | la lecture se termine |
| `CategoryTest` | chaque refus, et le silence quand rien ne change |

## Ce qui n'est pas encore là

Le verrou n'est qu'une phrase dans un commentaire. Il devient réel avec la persistance.

---

[← précédent](2026-12-18-1318-seed-demo-surveys-and-document-the-module.md) · [index](README.md) · [suivant →](2026-12-18-1433-add-the-gallery-image-domain.md)
