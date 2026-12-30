# Construire le jukebox de démonstration depuis un dossier

> `24116b4` · *Build the jukebox fixtures from the song folders*
> mardi 22 décembre 2026, 17:50 · 2 fichiers, +96 −46 · sur `main`

## Le changement

`JukeboxFixtures.php` suit l'arborescence de `assets/songs/`. Ranger les morceaux ne demande plus de toucher au code. Un nom de
dossier utilisé deux fois est remplacé par son chemin (« Dance - new »).

`.dockerignore` laisse ces fichiers hors des images : ils peuvent peser plusieurs Go.

---

[← précédent](2026-12-22-1653-raise-phpmds-number-of-children-threshold-to-20.md) · [index](README.md) · [suivant →](2026-12-22-1843-ignore-the-local-jukebox-songs.md)
