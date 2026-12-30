# Refuser une réponse de sondage « null »

> `a87b617` · *Refuse a null survey answer instead of failing*
> mardi 29 décembre 2026, 16:07 · 4 fichiers, +9 −1 · sur `main`

## Le changement : `QuestionPostInput.php` et `QuestionPatchInput.php`

```php
#[Assert\All([
    new Assert\NotNull(),      // ajouté
    new Assert\Collection(…),
])]
```

`Assert\Collection` vérifie la forme de chaque réponse, mais elle **ignore** un élément `null`, comme la
plupart des contraintes de Symfony. `{"answers": [null, null]}` arrivait donc jusqu'au processor, qui lisait
`null` comme une réponse : **500**. C'est maintenant un 422 qui dit laquelle : `answers[0]`.

La règle de `src/Presentation/AGENTS.md`, écrite au commit `10abf91`, est complétée.

## Les tests

Toutes les réponses à `null`, puis une seule parmi d'autres, à la création et à la modification.

---

[← précédent](2026-12-29-1340-describe-what-the-survey-search-covers.md) · [index](README.md) · [suivant →](2026-12-29-1608-ignore-an-empty-boolean-filter-in-the-lists.md)
