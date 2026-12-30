# Couvrir davantage de cas du livre d'or

> `0f889fd` · *Cover more Guestbook cases from the API tests*
> lundi 28 décembre 2026, 20:59 · 2 fichiers, +406 −23 · sur `main`

## En bref

Aucun code de production ne change. Les tests vérifient maintenant **quelles** signatures reviennent et dans
quel ordre. Deux anciens cas ne regardaient que les noms des champs du premier élément : une liste fausse
passait.

## Ce que les tests couvrent en plus

| Sujet | Exemple |
|---|---|
| Listes | page du milieu, dernière page incomplète, page zéro, recherche de `%` et de `_` |
| Publication | textes les plus courts et les plus longs, émojis, HTML gardé tel quel, dates du client ignorées |
| Refus | un cas par motif, en français et en anglais, avec contrôle que **rien n'est écrit** |
| Modération | seul ce qui est envoyé change ; sans changement réel, la date de modification reste |
| Suppression | la signature disparaît partout, un refus la laisse en place |

## À retenir

C'est la première des séries « exact and edge cases » de la semaine, reprise ensuite module par module.

---

[← précédent](2026-12-28-1827-describe-the-api-responses-in-the-openapi-schema.md) · [index](README.md) · [suivant →](2026-12-28-2233-refuse-control-characters-in-request-bodies.md)
