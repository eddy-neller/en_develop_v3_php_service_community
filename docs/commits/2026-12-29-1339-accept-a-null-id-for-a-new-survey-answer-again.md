# Accepter de nouveau un identifiant « null » pour une nouvelle réponse

> `36af5c3` · *Accept a null id for a new survey answer again*
> mardi 29 décembre 2026, 13:39 · 2 fichiers, +2 −1 · sur `main`

## Le changement : `src/Presentation/Survey/Dto/Question/QuestionPatchInput.php`

```php
new Assert\NotBlank()                   // refuse "" et null
new Assert\NotBlank(allowNull: true)    // refuse "" seulement
```

En modifiant une question, on renvoie ses réponses. `"id": null` y signifie « celle-ci est nouvelle », et la
documentation l'annonce. `6aff40f` voulait refuser la chaîne vide et avait refusé `null` avec elle.

## Les tests

« A null identifier means a new answer » : une réponse gardée et une nouvelle dans la même requête. Ce cas
n'existait pas, c'est pourquoi la régression était passée.

---

[← précédent](2026-12-29-1338-cover-the-survey-api-with-exact-and-edge-cases.md) · [index](README.md) · [suivant →](2026-12-29-1340-describe-what-the-survey-search-covers.md)
