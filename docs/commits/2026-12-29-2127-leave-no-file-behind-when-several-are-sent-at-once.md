# Ne laisser aucun fichier orphelin quand plusieurs sont envoyés à la fois

> `d606e9f` · *Leave no file behind when several are sent at once*
> mardi 29 décembre 2026, 21:27 · 44 fichiers, +241 −33 · sur `main`

## En bref

Le commit part d'une mesure : huit images envoyées en même temps sur un même site laissaient **quatre fichiers**
que rien n'effacerait jamais.

Remplacer une image se fait en trois temps : déposer le nouveau fichier, noter son nom en base, effacer l'ancien.
Deux envois simultanés lisaient tous les deux le **même** ancien nom :

```text
avant                                        après (la ligne est verrouillée)
A lit « vieux.png »                          A lit « vieux.png »
B lit « vieux.png »                          B attend…
A enregistre a.png, efface vieux.png         A enregistre a.png, efface vieux.png
B enregistre b.png, efface vieux.png         B lit « a.png »
→ a.png reste, plus personne ne le connaît   B enregistre b.png, efface a.png
```

Une **suppression** en même temps qu'un envoi avait le même effet.

## Fichier par fichier

### Six Ports et six repositories Doctrine

`findByIdForUpdate()` relit la ligne en la **verrouillant** jusqu'à la fin de la transaction
(`LockMode::PESSIMISTIC_WRITE`). Une seconde transaction qui veut la même ligne attend.

Le commentaire de chaque Port dit quand l'employer : dès que le fichier change ou disparaît. `findById()` reste
sans verrou pour tout le reste, qui n'a pas à attendre.

### Douze handlers

Le remplacement **et** la suppression, pour chacun des six types qui portent un fichier : sites, partenaires,
articles, images, morceaux et membres. Un seul mot change à chaque fois.

### `docs/image_storage.md`

La règle et sa raison.

## Les tests

Deux requêtes ne peuvent pas se croiser dans un test. La preuve est donc indirecte, à deux niveaux :

| Test | Ce qu'il prouve |
|---|---|
| Tests unitaires des douze handlers | c'est bien la lecture verrouillée qui est appelée |
| `testASiteIsLockedWhileItsFileChanges`, et les mêmes pour partenaire et membre | PostgreSQL a vraiment posé un verrou |

`hasLockedARowOf()`, dans `BaseTest.php`, interroge directement `pg_locks`. Chaque test commence par un témoin :
**aucun** verrou avant la requête.

Pour les articles, les images et les morceaux, il n'y a que le test unitaire. Le verrou réel n'y est pas vérifié,
même si le code est le même.

## À retenir

Le shop avait le même défaut, corrigé le même soir par un autre moyen (commit `150725c` de `service_shop`) : là-bas,
le produit porte un numéro de version. Le second envoi n'attend pas, il est refusé (409) et son fichier est effacé.

---

[← précédent](2026-12-29-1854-ignore-the-spaces-around-the-texts-of-six-modules.md) · [index](README.md) · [suivant →](2026-12-30-1937-find-and-oe-with-either-spelling.md)
