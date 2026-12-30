# Couvrir l'API des actualités, cas exacts et cas limites

> `1b35580` · *Cover the News API with exact and edge cases*
> mardi 29 décembre 2026, 18:28 · 1 fichier, +354 −24 · sur `main`

## En bref

Même travail que pour les modules précédents. Aucun code de production ne change. Chaque refus est comparé à son
message exact, et non plus seulement à son code.

## Ce que les tests couvrent en plus

| Sujet | Exemple |
|---|---|
| Deux langues | bornes de chacune ; l'anglais remplace un français absent |
| Publication | ce que chaque lecteur a le droit de voir ; dépublier un article cache ses commentaires |
| Rédacteur | ce qu'il ne peut pas choisir est ignoré |
| Articles sans auteur | seul l'administrateur peut encore les modifier |
| Commentaires | une correction ne change que le contenu |
| Images | taille limite, formats et dimensions refusés |

---

[← précédent](2026-12-29-1819-ignore-the-spaces-around-the-fields-of-the-contact-form.md) · [index](README.md) · [suivant →](2026-12-29-1832-refuse-the-articles-and-comments-of-a-deleted-account.md)
