# Expliquer pourquoi un titre sans lettre ni chiffre est refusé

> `4af3135` · *Explain why a title without letter or digit is refused*
> mardi 29 décembre 2026, 12:31 · 6 fichiers, +38 −0 · sur `main`

## En bref

Le slug est la version du titre qui va dans une adresse. Un titre comme « !!! » ou « 🎉🎉🎉 » donne un slug
vide. Il était déjà refusé, mais avec un message sur le slug, incompréhensible pour qui vient de taper un
titre. La réponse dit maintenant « Le titre ou le nom doit contenir au moins une lettre ou un chiffre ».

« Ou le nom », parce que les catégories du forum ont un nom et non un titre. C'est la seule différence avec le
même correctif dans le shop.

## Fichier par fichier

| Fichier | Ce qui change |
|---|---|
| `InvalidSlugException.php` | une fabrique `nothingToSlug()` |
| `SymfonySlugGenerator.php` | il la lance quand le slug obtenu est vide |
| `translations/exceptions.fr.yaml` | la traduction |

Le générateur est le seul endroit qui connaît à la fois le titre et le slug obtenu.

## Les tests

Ponctuation, émojis et espaces insécables dans le test unitaire, puis un cas par l'API pour le forum et pour le
portfolio, en français et en anglais.

---

[← précédent](2026-12-29-1230-accept-a-multipart-field-sent-as-an-array.md) · [index](README.md) · [suivant →](2026-12-29-1244-cover-the-partner-api-with-exact-and-edge-cases.md)
