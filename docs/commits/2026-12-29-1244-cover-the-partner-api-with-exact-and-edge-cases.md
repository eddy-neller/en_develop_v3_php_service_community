# Couvrir l'API des partenaires, cas exacts et cas limites

> `c164a4b` · *Cover the partner API with exact and edge cases*
> mardi 29 décembre 2026, 12:44 · 2 fichiers, +481 −34 · sur `main`

## En bref

Même travail que pour le livre d'or et le portfolio. Aucun code de production ne change. Ce module a une
particularité : un partenaire a un **propriétaire**, et ce que chacun voit en dépend.

## Ce que les tests couvrent en plus

| Sujet | Exemple |
|---|---|
| Cinq lecteurs | visiteur, autre membre, propriétaire, modérateur, admin : chacun reçoit exactement ses champs |
| Changement de propriétaire | l'ancien perd ses droits, le nouveau les gagne, publié ou non |
| Partenaire sans propriétaire | un admin peut lui en donner un |
| Recherche par pseudo | réservée à l'admin |
| Refus | rien n'est écrit, et l'image précédente reste |

## À retenir

Sur qui peut illustrer et chercher un partenaire, le commentaire de la ressource en disait moins que ces tests.
Il est corrigé dans `e21d224`.

---

[← précédent](2026-12-29-1231-explain-why-a-title-without-letter-or-digit-is-refused.md) · [index](README.md) · [suivant →](2026-12-29-1250-sort-on-several-fields-in-the-order-of-the-request.md)
