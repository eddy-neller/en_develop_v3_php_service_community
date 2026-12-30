# Trier les membres sans la casse ni les accents

> `c24530c` · *Sort members without the case nor the accents of their username*
> mardi 29 décembre 2026, 17:35 · 3 fichiers, +18 −2 · sur `main`

## Le changement : `DoctrineMemberRepository.php`

`'username' => 'SEARCHABLE(m.username)'`, la même solution que pour les morceaux (`09d7b3a`). La liste de
l'administration et l'annuaire en profitent tous les deux.

`src/Infrastructure/AGENTS.md` perd son exception : plus aucun texte du service n'est trié octet par octet.

## Les tests

`testAUsernameIsSortedWithoutItsCaseNorItsAccents`, sur l'annuaire et sur la liste d'administration, dans les
deux sens.

---

[← précédent](2026-12-29-1734-purge-a-member-read-with-an-upper-case-identifier.md) · [index](README.md) · [suivant →](2026-12-29-1737-accept-accents-and-surrounding-spaces-in-a-site-address.md)
