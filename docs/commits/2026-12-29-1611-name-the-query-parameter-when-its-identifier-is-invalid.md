# Nommer le paramètre quand son identifiant est invalide

> `abd9ca3` · *Name the query parameter when its identifier is invalid*
> mardi 29 décembre 2026, 16:11 · 17 fichiers, +129 −73 · sur `main`

## En bref

La suite de `6aff40f`, pour les identifiants qui sont dans **l'adresse** (`?question=…`) et non dans le corps.
Aucune validation ne s'y appliquait : c'est le Domain qui refusait, en citant sa propre classe.

## Fichier par fichier

### Les ressources (huit opérations de liste)

API Platform a deux façons de déclarer un paramètre, et la différence est tout le sujet :

| Déclaration | Effet |
|---|---|
| `Model\Parameter` (dans `openapi:`) | **documente** le paramètre, rien d'autre |
| `QueryParameter` (dans `parameters:`) | le documente **et le valide** avant le provider |

| Paramètre | Où | Obligatoire |
|---|---|---|
| `question` | réponses d'un sondage | oui |
| `article` | commentaires | oui |
| `topic` | messages du forum | oui |
| `category` | sujets, images, morceaux | non |
| `parent` | catégories de la galerie et du jukebox | non |

### Les providers

Trois commentaires disent maintenant que le paramètre arrive déjà validé.

### `src/Presentation/AGENTS.md`

La règle : un identifiant dans la requête se déclare en `QueryParameter`.

## Les tests

`testColAnswerNamesTheMissingQuestion` : absent, vide, mal formé, avec une espace, de version 7, illisible,
sous forme de liste, et en français. Pour les paramètres facultatifs, un témoin vérifie qu'une valeur vide ne
filtre toujours rien.

---

[← précédent](2026-12-29-1608-ignore-an-empty-boolean-filter-in-the-lists.md) · [index](README.md) · [suivant →](2026-12-29-1640-cover-the-gallery-api-with-exact-and-edge-cases.md)
