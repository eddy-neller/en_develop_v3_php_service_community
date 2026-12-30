# Une vue d'image ne vide plus tout le cache

> `13ebec3` · *Stop a view or a listen from purging the category cache*
> samedi 19 décembre 2026, 16:44 · 14 fichiers, +90 −49

## En bref

La galerie avait **une seule étiquette** de cache pour tout. Chaque image vue augmentait un compteur, donc vidait tout, menu des
catégories compris.

```text
Avant   une vue → fiches, listes et menu recalculés
Après   une vue → fiches et listes d'images seulement
```

Plus le site était visité, moins le cache servait. Le menu ne contient pourtant aucun compteur de vues.

## Fichier par fichier

### `DisplayImageQuery.php`, `DisplaySongQuery.php` et les listes

Les images reçoivent leur étiquette, `gallery-images`, et les morceaux la leur, `jukebox-songs`. Les catégories **gardent** `gallery` et
`jukebox`. Ce n'est pas un hasard : les pages déjà en cache au moment du déploiement restent effaçables.

### `DomainEventCacheTags.php` : la règle

```php
$event instanceof ImageViewedEvent          => ['gallery-images'],
$event instanceof GalleryDomainEventInterface => ['gallery', 'gallery-images'],
```

**L'ordre des deux lignes est essentiel** : la première qui correspond gagne, et une vue *est* aussi un événement de la galerie.
Inversées, l'exception ne servirait jamais.

La règle est écrite dans le sens prudent. Tout événement, même un futur, vide tout par défaut ; seule la vue est allégée. Un oubli
coûtera un peu de vitesse, jamais une page fausse.

Pourquoi vider le menu quand on ajoute une image ? Parce que chaque catégorie affiche le total de **toute** sa branche.

### `docs/redis_query_cache.md`

Le document décrivait le défaut comme un « revers » accepté. Il décrit maintenant les deux étiquettes.

## Les tests

| Test | Ce qu'il prouve |
|---|---|
| `testAnImageViewOnlyPurgesTheImages` | le menu survit à une vue |
| `testASongListenOnlyPurgesTheSongs` | pareil pour une écoute |
| tous les autres événements | ils vident les deux |
| requêtes d'images et de morceaux | chacune porte la bonne étiquette |

Le dernier compte : une étiquette vidée que personne ne porte ne viderait rien, sans erreur.

---

[← précédent](2026-12-19-1639-expose-the-subcategory-count-in-the-jukebox-category-list.md) · [index](README.md) · [suivant →](2026-12-20-1528-let-fixtures-upload-partner-and-article-images-by-name.md)
