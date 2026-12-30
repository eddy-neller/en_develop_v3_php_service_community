# Couvrir l'API du forum, cas exacts et cas limites

> `8b2c0b3` · *Cover the forum API with exact and edge cases*
> mardi 29 décembre 2026, 18:43 · 1 fichier, +487 −7 · sur `main`

## En bref

Même travail que pour les modules précédents. Aucun code de production ne change.

## Ce que les tests couvrent en plus

| Sujet | Exemple |
|---|---|
| Catégories | bornes ; rang de chacune après un déplacement ; un nom est unique parmi ses voisines |
| Sujets | filtres, pages, épinglés d'abord puis le dernier répondu |
| Corrections | ce qu'elles ne peuvent pas changer, vérifié en base |
| Modération | elle ne change rien d'autre ; un refus ne change rien du tout |
| Messages | du plus ancien au plus récent ; supprimer le dernier rend sa place au précédent |

---

[← précédent](2026-12-29-1835-correct-what-the-search-of-the-articles-covers.md) · [index](README.md) · [suivant →](2026-12-29-1845-refuse-the-topics-and-posts-of-a-deleted-account.md)
