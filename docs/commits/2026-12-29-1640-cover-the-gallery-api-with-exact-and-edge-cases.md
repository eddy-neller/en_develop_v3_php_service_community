# Couvrir l'API de la galerie, cas exacts et cas limites

> `2ffc645` · *Cover the gallery API with exact and edge cases*
> mardi 29 décembre 2026, 16:40 · 2 fichiers, +650 −54 · sur `main`

## En bref

Même travail que pour les modules précédents. Aucun code de production ne change. Les listes étaient vérifiées
par leur **nombre** d'éléments ; elles le sont maintenant par contenu, ordre, total et pages.

## Ce que les tests couvrent en plus

| Sujet | Exemple |
|---|---|
| Arbre des catégories | niveau, parent, les deux ensemble, tri par total de la branche |
| Corrections | seul ce qui est nommé change ; sans effet réel, la date de modification reste |
| Refus | tout est relu après coup : rien n'a changé |
| Fichiers | envois à la taille limite, fichiers refusés |
| Le reste | déplacements, vues, langues, corps illisibles |

`GalleryTestDataSeeder.php` nomme la dernière image, que les tests citent.

## À retenir

Les trois commits suivants portent sur les listes de ce module, et du jukebox qui a la même structure.

---

[← précédent](2026-12-29-1611-name-the-query-parameter-when-its-identifier-is-invalid.md) · [index](README.md) · [suivant →](2026-12-29-1641-describe-how-the-category-lists-read-their-filters.md)
