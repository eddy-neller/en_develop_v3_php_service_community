# Écrire les actions sur les actualités

> `7ea04e8` · *Add the News use cases, their author directory and image storage*
> samedi 19 décembre 2026, 15:12 · 73 fichiers, +3838 −9 · sur `main`

## En bref

Un article ne garde que l'identifiant de son auteur. Le pseudo vient de la table des membres, lue en **une requête par page**, et
non une par article.

## À retenir

Un membre qui change de pseudo doit vider aussi le cache des actualités. C'est fait.

---

[← précédent](2026-12-19-1502-persist-news-articles-and-comments-in-postgresql.md) · [index](README.md) · [suivant →](2026-12-19-1521-expose-news-articles-and-comments-under-api-community-news.md)
