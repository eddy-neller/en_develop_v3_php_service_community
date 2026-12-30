# Ignorer une étiquette MP3 inutilisable

> `ca82d57` · *Ignore an MP3 tag that cannot be a song title*
> mardi 29 décembre 2026, 17:12 · 8 fichiers, +70 −10 · sur `main`

## En bref

Quand l'admin ne donne pas de titre, le service lit celui inscrit dans le MP3, puis à défaut le nom du fichier.
Une étiquette trop courte, trop longue ou mal encodée faisait échouer tout l'envoi. Or l'admin ne l'a pas
saisie : il ne peut ni la voir ni la corriger.

```text
titre donné            → il ne convient pas ? refusé
étiquette du MP3       → elle ne convient pas ? ignorée, on passe au nom du fichier
nom du fichier         → il ne convient pas ? « veuillez saisir un titre »
```

## Fichier par fichier

### `src/Domain/Jukebox/ValueObject/SongTitle.php`

`tryFrom()` rend `null` au lieu de lancer une exception. Il vérifie aussi l'encodage et les caractères
invisibles, car un texte lu **dans un fichier** ne passe pas par la garde de l'API (`cd209c1`).

`fromFileName()` lance un nouveau message quand le nom ne convient pas non plus : « Le fichier ne donne aucun
titre utilisable : veuillez en saisir un ».

### `UploadSongCommandHandler.php`

L'étiquette passe par `tryFrom()`, le titre donné garde `fromString()` : c'est là que se joue la différence
entre ignorer et refuser.

## Les tests

| Test | Ce qu'il prouve |
|---|---|
| « Tag too short », « too long », « control character », « not UTF-8 » | le nom du fichier prend le relais |
| `testAFileWithoutAnyUsableTitleAsksForOne` | rien d'utilisable : 422, et **rien dans le bucket** |
| `testTryFromIgnoresATitleThatCannotBeUsed` | le Value Object seul |

---

[← précédent](2026-12-29-1710-refuse-a-form-text-that-is-not-encoded-in-utf-8.md) · [index](README.md) · [suivant →](2026-12-29-1713-sort-songs-without-the-case-nor-the-accents-of-their-title.md)
