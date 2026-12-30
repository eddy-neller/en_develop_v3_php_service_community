# Chercher un morceau par son titre

> `a13bf27` · *Search the jukebox songs by title*
> jeudi 24 décembre 2026, 18:15 · 14 fichiers, +129 −19 · sur `main`

## Le changement

`SearchableFunction.php` *(nouveau)* retire les accents et les majuscules dans la base. PostgreSQL le fait sans extension.

Un `%` tapé par l'utilisateur est cherché tel quel, et non comme un joker.

---

[← précédent](2026-12-24-1801-search-the-gallery-and-jukebox-categories-by-title.md) · [index](README.md) · [suivant →](2026-12-24-1910-search-the-portfolio-sites-by-title.md)
