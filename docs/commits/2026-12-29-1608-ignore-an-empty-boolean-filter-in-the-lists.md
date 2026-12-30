# Ignorer un filtre oui/non laissé vide

> `4846b48` · *Ignore an empty boolean filter in the lists*
> mardi 29 décembre 2026, 16:08 · 11 fichiers, +26 −64 · sur `main`

## En bref

Un formulaire de filtres envoie souvent un champ vide quand rien n'est choisi. Pour PHP, une chaîne vide vaut
« faux » :

```text
?published=   lu comme « false »
  visiteur        → liste vide, puisqu'il n'a pas le droit de voir les non-publiés
  administrateur  → seulement les non-publiés
```

Vide veut maintenant dire « ne pas filtrer », comme toute valeur illisible.

## Fichier par fichier

### `src/Presentation/Shared/State/CollectionParameterNormalizerTrait.php`

Une méthode commune, `normalizeFlag()`, écarte le vide avant d'appeler `filter_var()`.

### Cinq providers de liste

Sites, partenaires, sondages, articles et sujets du forum (`pinned`, `closed`) avaient **chacun leur copie** de
cette méthode, avec le même défaut. Les cinq copies disparaissent.

## Les tests

Un cas par module, pour l'admin et pour un visiteur, et un cas avec une espace au lieu du vide.

---

[← précédent](2026-12-29-1607-refuse-a-null-survey-answer-instead-of-failing.md) · [index](README.md) · [suivant →](2026-12-29-1611-name-the-query-parameter-when-its-identifier-is-invalid.md)
