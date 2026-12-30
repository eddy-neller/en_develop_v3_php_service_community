# Comparer deux identifiants sans tenir compte de la casse

> `16fffe3` · *Compare UUIDs regardless of case*
> dimanche 27 décembre 2026, 15:19 · 2 fichiers, +21 −2 · sur `main`

## Le changement : `Uuid.php`

Le même identifiant en majuscules semblait différent. « Pas soi-même » pouvait donc être contourné. Tout passe en minuscules, et
un retour à la ligne final est refusé.

---

[← précédent](2026-12-27-1446-test-the-locks-and-the-order-of-the-sent-requests.md) · [index](README.md) · [suivant →](2026-12-27-1520-cut-slugs-at-128-characters.md)
