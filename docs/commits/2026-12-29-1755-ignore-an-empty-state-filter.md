# Ignorer un filtre d'état laissé vide

> `85af632` · *Ignore an empty state filter*
> mardi 29 décembre 2026, 17:55 · 3 fichiers, +18 −9 · sur `main`

## Le changement : `src/Presentation/Shared/State/CollectionParameterNormalizerTrait.php`

`normalizeText()` rend `null` aussi pour un texte vide ou fait d'espaces. Même règle que `normalizeFlag()`
(`4846b48`) : un filtre vide ne filtre pas. Les demandes de contact, les messages reçus et leur compteur en
profitent sans autre changement.

## Les tests

Trois états ignorés pour la messagerie (illisible, vide, une espace), comparés à la réponse sans filtre. Pour
les contacts, un état vide seul, puis un état blanc mêlé à un état valide.

---

[← précédent](2026-12-29-1754-refuse-the-contact-request-of-a-deleted-account.md) · [index](README.md) · [suivant →](2026-12-29-1801-cover-the-mailbox-api-with-exact-and-edge-cases.md)
