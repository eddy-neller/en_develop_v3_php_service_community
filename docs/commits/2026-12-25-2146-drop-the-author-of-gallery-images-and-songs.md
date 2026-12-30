# Une image et un morceau n'ont plus d'auteur

> `14e7df2` · *Drop the author of gallery images and songs*
> vendredi 25 décembre 2026, 21:46 · 108 fichiers, +263 −1748

## En bref

Chaque image de la galerie et chaque morceau du jukebox gardait l'identifiant de la personne qui l'avait déposé. Or ces deux modules se
gèrent uniquement dans l'admin. Cet auteur n'était montré qu'à l'administrateur, à qui il n'apprenait rien.

Mais il décidait encore de quelque chose : un modérateur pouvait modifier **ses** images, pas celles des autres.

```text
Avant   déposer : modérateur            modifier : administrateur, ou modérateur auteur
Après   toute écriture : administrateur, comme les catégories
```

C'est donc à la fois un nettoyage et **un changement de droits**.

## Fichier par fichier

### `Image.php`, `Song.php`

L'auteur, la règle `assertEditableBy()` et `forgetOwner()` disparaissent. Une image n'a plus à savoir qui la modifie : la réponse est
la même pour toutes.

### `GalleryImageResource.php`, `JukeboxSongResource.php`

`ROLE_MODERATEUR` devient `ROLE_ADMIN` sur les quatre écritures. **C'est ici que se joue le droit**, maintenant que le domaine ne
vérifie plus rien. Le champ `userAccountId` quitte les réponses.

### Les cas d'usage

Ils n'ont plus besoin de savoir qui appelle. `GalleryReader` et `JukeboxReader`, qui leur donnaient cette information, sont supprimés.

### `ForgetGalleryImageOwner…`, `ForgetJukeboxSongOwner…` *(supprimés)*

Les réactions à la suppression d'un compte n'ont plus rien à effacer. C'est un gain discret : **moins de données personnelles gardées,
moins de code pour les oublier**.

### `Version20261225100000.php`, `Version20261225100100.php` *(nouveaux)*

Les colonnes `owner_id` et leurs index sont supprimés. Le retour en arrière recrée la colonne, mais **vide** : les auteurs effacés ne
se retrouvent pas. C'est écrit dans la migration.

### Les données de démonstration

Elles ne dépendent plus des membres.

## Les tests

| Test | Ce qu'il prouve |
|---|---|
| `As moderator` → 403, au dépôt | l'ancien droit est bien retiré |
| `testAModeratorCannotEdit…` | pareil pour modifier, déplacer, supprimer |
| `testAVisitorReads…` | lire reste public |

Les tests des anciennes règles sont supprimés avec elles.

## Ce qui n'a pas changé

Compter une vue ou une écoute reste ouvert à tous. Les partenaires et les articles gardent leur auteur.

---

[← précédent](2026-12-25-2052-run-the-validation-translations-test.md) · [index](README.md) · [suivant →](2026-12-26-1745-add-a-route-listing-every-song-of-a-category.md)
