# Écrire les actions sur la galerie

> `87c419d` · *Add the Gallery use cases*
> vendredi 18 décembre 2026, 14:49 · 75 fichiers, +3543 −11 · sur `main`

## Le changement

- L'image arrive avec son fichier en une seule étape. L'ancienne API créait une image vide, puis attendait.
- Le niveau et le total d'une branche sont calculés en mémoire, à partir d'une seule requête.
- nginx et PHP acceptent 6 Mio, car une image peut en faire 5.

---

[← précédent](2026-12-18-1439-persist-gallery-categories-and-images-in-postgresql.md) · [index](README.md) · [suivant →](2026-12-18-1457-expose-the-gallery-api.md)
