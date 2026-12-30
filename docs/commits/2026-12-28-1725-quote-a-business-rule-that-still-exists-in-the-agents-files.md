# Citer une règle métier qui existe encore

> `1059c02` · *Quote a business rule that still exists in the AGENTS files*
> lundi 28 décembre 2026, 17:25 · 2 fichiers, +3 −3 · sur `main`

## Le changement : `src/Application/AGENTS.md` et `src/Domain/AGENTS.md`

Les deux guides illustraient « la décision métier vit dans le Domain » par une règle de panier : « quantité
0 ⇒ retirer la ligne ». Ce service n'a pas de panier, et le shop venait d'abandonner cette règle. L'exemple
devient `Article::publish()` : un article sans image ne se publie pas.

La règle elle-même ne change pas.

---

[← précédent](2026-12-27-1702-document-how-to-tighten-a-value-object-limit.md) · [index](README.md) · [suivant →](2026-12-28-1747-replace-the-shop-examples-of-the-docs-with-this-services-own.md)
