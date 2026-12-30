# Écrire les actions sur le jukebox

> `e3f8857` · *Add the Jukebox use cases*
> vendredi 18 décembre 2026, 17:40 · 81 fichiers, +3759 −12 · sur `main`

## Le changement

- Le titre vient du champ envoyé, sinon des informations du MP3 (« artiste - titre »), sinon du nom du fichier.
- La bibliothèque getID3 lit le contenu. Un fichier qui n'est pas un vrai MP3 est refusé.
- Les morceaux ont leur propre stockage, `community-audio`.
- nginx et PHP acceptent 11 Mio : un morceau peut en faire 10.

---

[← précédent](2026-12-18-1729-persist-jukebox-categories-and-songs-in-postgresql.md) · [index](README.md) · [suivant →](2026-12-18-1747-expose-the-jukebox-api.md)
