# Trier dans l'ordre des champs demandés

> `b547fb3` · *Sort on several fields in the order of the request*
> mardi 29 décembre 2026, 12:50 · 24 fichiers, +63 −65 · sur `main`

## En bref

On demandait « trier par date, puis par nom », et la liste revenait triée par nom d'abord. Le serveur
parcourait **sa propre liste** de champs autorisés pour construire le tri, et ignorait donc l'ordre de la
requête. Or dans un tri à plusieurs champs, l'ordre est tout : le premier trie, les suivants départagent
les ex æquo.

Comme dans le shop, le **cache** cachait la seconde moitié du défaut : la clé d'une liste rangeait les champs
de tri par ordre alphabétique. Le tri une fois corrigé, deux listes différentes auraient partagé la même entrée.

```text
order[published], order[title]   → publication, puis titre ┐ avant : même clé de cache
order[title], order[published]   → titre, puis publication ┘ après : deux clés
```

## Fichier par fichier

### `src/Presentation/Shared/State/CollectionParameterNormalizerTrait.php`

La boucle est retournée : elle parcourt les champs **demandés** et garde ceux qui sont autorisés, au lieu
de parcourir les champs autorisés et de chercher ceux qui sont demandés. La liste blanche protège
toujours autant ; seul l'ordre suivi change.

### Les neuf lectures de liste

`DisplayListCategoryQuery`, `DisplayListImageQuery`, `DisplayListSignatureQuery`, `DisplayListSongQuery`,
`DisplayListMemberQuery`, `DisplayListArticleQuery`, `DisplayListPartnerQuery`, `DisplayListSiteQuery` (deux
modules ont une liste de catégories) : le `ksort()` sur le tri disparaît, partout de la même façon.

### Documentation

`docs/redis_query_cache.md` et `src/Application/AGENTS.md` disaient de ranger aussi le tri. Ils disent
maintenant l'inverse : l'ordre des **filtres** ne change pas la réponse, celui des champs de **tri** si.

## Les tests

Les tests de clé sont **retournés** : `testCacheKeyIsStableWhateverTheOrderOfSortFields` devient
`testCacheKeyDependsOnTheOrderOfSortFields`, avec `assertNotSame` au lieu d'`assertSame`. Ils figeaient le
défaut. Pour les partenaires, deux cas demandent les mêmes champs dans les deux ordres et reçoivent deux listes
différentes.

---

[← précédent](2026-12-29-1244-cover-the-partner-api-with-exact-and-edge-cases.md) · [index](README.md) · [suivant →](2026-12-29-1252-refuse-every-invalid-identifier-with-the-same-message.md)
