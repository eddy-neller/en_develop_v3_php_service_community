# Ne plus prétendre que les tests d'API prouvent la purge du cache

> `5af195c` · *Stop claiming that the API tests prove the cache purge*
> mardi 29 décembre 2026, 17:30 · 2 fichiers, +7 −8 · sur `main`

## En bref

Commentaires et messages de tests seulement. En environnement de test, le cache vit en mémoire et **chaque
requête repart d'un cache vide**. Un test qui lit, modifie puis relit passerait donc même si la purge ne
fonctionnait pas du tout.

`GalleryTest` et `JukeboxTest` annonçaient pourtant « the cached category is purged ». Ces promesses
disparaissent, et un commentaire explique pourquoi.

## À retenir

La purge se vérifie ailleurs : par les tests d'étiquettes, comme `testTheCacheIgnoresTheCaseOfTheIdentifier` du
commit suivant.

---

[← précédent](2026-12-29-1729-cover-the-member-api-with-exact-and-edge-cases.md) · [index](README.md) · [suivant →](2026-12-29-1734-purge-a-member-read-with-an-upper-case-identifier.md)
