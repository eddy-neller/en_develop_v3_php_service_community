# Ajouter le livre d'or

> `8515e6a` · *Add the Guestbook context*
> dimanche 13 décembre 2026, 15:07 · 75 fichiers, +4015 −134 · sur `main`

## En bref

Un visiteur laisse un message sans compte. Un modérateur peut le corriger ou le supprimer. L'adresse devient
`/api/community/signatures`, le format des réponses ne change pas.

## Fichier par fichier

- `src/Domain/Guestbook/` *(nouveau)* : la signature et ses règles.
- `src/Application/Guestbook/` *(nouveau)* : lire, lister, modérer, supprimer, signer.
- `src/Presentation/Guestbook/` *(nouveau)* : les routes.
- `Version20261213124408.php` *(nouveau)* : la table.
- Les exceptions prévues pour un squelette vide partent de PHPStan et de Rector.

## À retenir

Aucune donnée de l'ancien site n'est reprise. `make fixtures` crée des messages de démonstration.

---

[← précédent](2026-12-13-1322-add-service-community-skeleton.md) · [index](README.md) · [suivant →](2026-12-13-1513-scope-the-migration-to-the-back-end.md)
