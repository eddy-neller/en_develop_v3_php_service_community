# Trouver « cœur » en tapant « coeur »

> `584521f` · *Find « œ » and « oe » with either spelling*
> mercredi 30 décembre 2026, 19:37 · 5 fichiers, +31 −5 · sur `main`

## En bref

La recherche ignorait déjà les accents, mais « coeur » ne trouvait pas « cœur ». Un « é » se sépare en deux morceaux, la lettre et
son accent, et il suffit de retirer l'accent. Un « œ » est une lettre entière : il n'y a rien à en retirer.

La recherche l'écrit donc en deux lettres, « oe », et « æ » devient « ae ». Elle le fait sur le texte enregistré **et** sur ce
que l'on tape : les deux écritures se trouvent l'une l'autre.

## Pourquoi deux fichiers

Le service cherche de deux façons, et elles doivent donner le même résultat.

| Fichier | Où se fait la recherche |
|---|---|
| `SearchableFunction.php` | dans PostgreSQL, pour les listes : membres, sondages, morceaux… |
| `TextSearch.php` | en mémoire, en PHP, pour les catégories de la galerie, du jukebox et du forum |

N'en corriger qu'un aurait donné un site où « coeur » trouve un sondage, mais pas une catégorie.

## Un ordre à respecter

On retire les accents, on passe en minuscules, **puis** on remplace. Le « Ǽ » de « Ǽgir » porte un accent : il faut d'abord
l'enlever pour reconnaître un « æ ». Et « Œ » doit être devenu « œ ».

## Un second effet : le tri

Les membres et les morceaux se trient avec la même fonction (`c24530c`, `09d7b3a`). « Œdipe » se range maintenant à « oe », et non
après « zoe ».

## Les tests

| Cas | Ce qu'il prouve |
|---|---|
| « OEUVRE » trouve « Chef-d'œuvre » | deux lettres trouvent la ligature |
| « cœx » trouve « Coexister » | l'autre sens |
| « aegir » trouve « Ǽgir » | l'accent est retiré avant le remplacement |
| « cour » ne trouve pas « Cœur » | témoin : un « œ » vaut « oe », pas « o » |
| `testSearchFindsALigatureAndItsTwoLetters` | la même règle dans PostgreSQL, par l'API, sur la question et ses réponses |
| `testAUsernameIsSortedWithoutItsCaseNorItsAccents` | « Œdipe » entre « Éric » et « venom » |

## À retenir

Le même changement est fait le même jour dans `service_identity` (`3a3fb76`), qui n'a que la version PostgreSQL. Les services ne
partagent aucun code : une correction de cette règle est à reporter dans l'autre.

---

[← précédent](2026-12-29-2127-leave-no-file-behind-when-several-are-sent-at-once.md) · [index](README.md)
