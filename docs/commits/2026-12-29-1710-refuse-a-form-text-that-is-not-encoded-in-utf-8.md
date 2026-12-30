# Refuser un texte de formulaire qui n'est pas en UTF-8

> `cd209c1` · *Refuse a form text that is not encoded in UTF-8*
> mardi 29 décembre 2026, 17:10 · 5 fichiers, +22 −4 · sur `main`

## En bref

Un corps JSON mal encodé est refusé dès sa lecture. Un **formulaire**, non : PHP transmet les octets tels quels.
Un titre comme `Caf\xE9` (« Café » dans un ancien encodage) arrivait donc jusqu'à PostgreSQL, qui le refusait.

## Fichier par fichier

### `src/Infrastructure/ApiPlatform/Encoder/ControlCharacterGuard.php`

La garde qui refuse les caractères invisibles (`a6329bd`) lit déjà chaque texte de chaque corps. Elle vérifie
maintenant aussi l'encodage, **avant** l'expression régulière. Tous les formulaires du service sont couverts
d'un coup.

### Les autres

`InvalidTextException.php` et sa traduction (« Un texte doit être encodé en UTF-8 »), et la règle dans
`src/Presentation/AGENTS.md`.

## Les tests

Un cas d'envoi de morceau avec un titre mal encodé : 422 et le bon message.

---

[← précédent](2026-12-29-1704-cover-the-jukebox-api-with-exact-and-edge-cases.md) · [index](README.md) · [suivant →](2026-12-29-1712-ignore-an-mp3-tag-that-cannot-be-a-song-title.md)
