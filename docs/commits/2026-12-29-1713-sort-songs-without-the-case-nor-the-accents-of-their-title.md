# Trier les morceaux sans la casse ni les accents

> `09d7b3a` · *Sort songs without the case nor the accents of their title*
> mardi 29 décembre 2026, 17:13 · 4 fichiers, +18 −5 · sur `main`

## Le changement

`05d2ad8` triait les titres par leur slug, mais un morceau n'en a pas. Le service possède déjà une fonction SQL,
`SEARCHABLE()`, qui retire casse et accents pour la **recherche**. Elle sert maintenant aussi au **tri**.

| Fichier | Ce qui change |
|---|---|
| `DoctrineSongRepository.php` | `'title' => 'SEARCHABLE(s.title)'` |
| `SearchableFunction.php` | son commentaire dit qu'elle sert aussi à trier |
| `src/Infrastructure/AGENTS.md` | la règle pour un texte sans slug |

## Les tests

`testASongTitleIsSortedWithoutItsCaseNorItsAccents`, dans les deux sens.

## À retenir

Ce tri calcule la fonction sur chaque ligne et n'utilise pas d'index. Je n'ai pas trouvé de mesure dans le
commit ; un jukebox reste une petite table.

---

[← précédent](2026-12-29-1712-ignore-an-mp3-tag-that-cannot-be-a-song-title.md) · [index](README.md) · [suivant →](2026-12-29-1729-cover-the-member-api-with-exact-and-edge-cases.md)
