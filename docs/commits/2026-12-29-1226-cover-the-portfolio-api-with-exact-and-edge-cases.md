# Couvrir l'API du portfolio, cas exacts et cas limites

> `2f3d962` · *Cover the portfolio API with exact and edge cases*
> mardi 29 décembre 2026, 12:26 · 2 fichiers, +463 −23 · sur `main`

## En bref

Même travail que pour le livre d'or (`0f889fd`), pour les sites du portfolio. Aucun code de production ne
change.

## Ce que les tests couvrent en plus

| Sujet | Exemple |
|---|---|
| Listes | sites, total et pages exacts pour un visiteur, un modérateur et un admin ; recherche dans chaque champ |
| Écriture | bornes de chaque champ, adresses refusées (script, machine locale, adresse IP), 29 février |
| Modification | seul ce qui est envoyé change ; la casse d'un titre peut changer sans changer le slug |
| Refus | après chaque refus, **rien n'a été écrit** |
| Images | taille, dimensions, et **contenu réel** du fichier, pas ce que le client annonce |

`SiteTestDataSeeder.php` gagne une date fixe, que les tests comparent.

---

[← précédent](2026-12-29-1215-document-that-a-patch-deletes-omitted-translations.md) · [index](README.md) · [suivant →](2026-12-29-1229-refuse-a-number-where-a-translated-text-is-expected.md)
