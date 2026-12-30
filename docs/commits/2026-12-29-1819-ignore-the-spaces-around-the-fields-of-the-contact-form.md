# Ignorer les espaces autour des champs du formulaire de contact

> `fbbad82` · *Ignore the spaces around the fields of the contact form*
> mardi 29 décembre 2026, 18:19 · 3 fichiers, +24 −20 · sur `main`

## En bref

Le Domain retire les espaces autour de chaque texte. Mais le DTO passe avant lui, et il les comptait : il refusait
donc des textes que le Domain aurait acceptés.

| Saisi | Avant | Après |
|---|---|---|
| `" ada@example.com "` | refusé, e-mail invalide | accepté |
| un nom de 50 caractères, suivi d'une espace | refusé, trop long | accepté |
| un nom fait d'espaces | refusé par le Domain, sans nommer le champ | refusé, « name: … » |

## Fichier par fichier

### `src/Presentation/ContactForm/Dto/ContactFormInput.php`

`normalizer: 'trim'` sur chaque contrainte : la valeur est vérifiée **sans** ses espaces, comme le fera le
Domain. Le DTO ne modifie pas le texte, il ne fait que le juger autrement.

### `docs/contact_form.md`

La règle, à côté des bornes.

## À retenir

Les actualités (`bf4d811`), le forum (`a2ced36`) et six autres modules (`8cc5f83`) reçoivent le même
correctif dans l'heure qui suit.

---

[← précédent](2026-12-29-1817-keep-the-name-and-subject-of-the-contact-form-on-one-line.md) · [index](README.md) · [suivant →](2026-12-29-1828-cover-the-news-api-with-exact-and-edge-cases.md)
