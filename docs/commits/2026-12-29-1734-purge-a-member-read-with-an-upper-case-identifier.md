# Purger une fiche lue avec un identifiant en majuscules

> `4bd7290` · *Purge a member read with an upper case identifier*
> mardi 29 décembre 2026, 17:34 · 2 fichiers, +22 −3 · sur `main`

## En bref

La fiche d'un membre est gardée en cache avec une étiquette à son nom, et une modification efface tout ce qui
porte cette étiquette. Mais l'étiquette reprenait l'identifiant **comme il était écrit dans l'adresse** :

```text
GET /members/1A2B…   → en cache sous l'étiquette « member-1A2B… »
modification         → efface « member-1a2b… »   → l'autre reste, jusqu'à une heure
```

Le plus gênant est la **suppression** : la fiche d'un compte supprimé restait lisible à cette adresse.

## Le changement : `DisplayMemberQuery.php`

Le constructeur met l'identifiant en minuscules. La clé, l'étiquette et la lecture utilisent donc la même forme.

## Les tests

`testTheCacheIgnoresTheCaseOfTheIdentifier` compare directement la clé et l'étiquette des deux écritures : un
test d'API ne verrait rien (voir `5af195c`).

---

[← précédent](2026-12-29-1730-stop-claiming-that-the-api-tests-prove-the-cache-purge.md) · [index](README.md) · [suivant →](2026-12-29-1735-sort-members-without-the-case-nor-the-accents-of-their.md)
