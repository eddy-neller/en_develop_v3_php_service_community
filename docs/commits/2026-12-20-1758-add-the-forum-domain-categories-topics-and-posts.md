# Écrire les règles du forum

> `10f9cba` · *Add the Forum domain: categories, topics and posts*
> dimanche 20 décembre 2026, 17:58 · 65 fichiers, +3958 −0 · sur `main`

## Le changement

`src/Domain/Forum/` *(nouveau)*.

- Deux niveaux de catégories au plus, et des sujets dans les deux.
- Un sujet fermé ne reçoit plus de réponse, même d'un modérateur.
- Le premier message part avec son sujet, jamais seul.

---

[← précédent](2026-12-20-1531-expose-the-subcategory-count-in-the-gallery-category-list.md) · [index](README.md) · [suivant →](2026-12-20-1807-persist-forum-categories-topics-and-posts-in-postgresql.md)
