# Ignorer un texte illisible dans les paramètres

> `f01eaf3` · *Ignore an unreadable text in the query parameters*
> lundi 28 décembre 2026, 22:38 · 6 fichiers, +40 −10 · sur `main`

## En bref

`%FF` n'est pas de l'UTF-8. Deux chemins menaient à une erreur **500** :

| Requête | Pourquoi elle échouait |
|---|---|
| `?q=%FF` | PostgreSQL refuse le texte |
| `?state=%FF` | l'état est refusé proprement, mais le message d'erreur **cite** la valeur, et cette citation ne peut pas s'écrire en JSON |

Le second cas est le plus sournois : c'est la réponse d'erreur elle-même qui plantait.

Un texte illisible est maintenant ignoré, comme l'était déjà un numéro de page illisible.

## Fichier par fichier

### `src/Infrastructure/Persistence/Doctrine/SearchFilter.php`

Toutes les recherches en base passent par lui. Il rend la main sans rien chercher si le texte n'est pas de
l'UTF-8.

### `src/Presentation/Shared/State/CollectionParameterNormalizerTrait.php`

Une nouvelle méthode, `normalizeText()`, rend `null` pour un texte illisible. La lecture de `state`, seul ou en
liste, passe par elle. Dans une liste, seule la valeur illisible est écartée : les autres filtrent encore.

### `ReceivedMessageCountProvider.php`

Le compteur de messages lisait `state` à la main. Il utilise maintenant la même méthode.

## Les tests

La réponse avec un filtre illisible est comparée à la réponse **sans** filtre, pour la liste des messages et
pour leur compteur. Un cas des contacts mélange un état valide et un état illisible.

---

[← précédent](2026-12-28-2236-answer-an-empty-list-for-a-page-beyond-any-integer.md) · [index](README.md) · [suivant →](2026-12-29-1215-document-that-a-patch-deletes-omitted-translations.md)
