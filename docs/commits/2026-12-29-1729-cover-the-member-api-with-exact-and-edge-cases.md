# Couvrir l'API des membres, cas exacts et cas limites

> `39b8c7b` · *Cover the member API with exact and edge cases*
> mardi 29 décembre 2026, 17:29 · 2 fichiers, +352 −240 · sur `main`

## En bref

Même travail que pour les modules précédents. Aucun code de production ne change. L'essentiel des anciens tests
est remplacé.

## Ce que les tests couvrent en plus

| Sujet | Exemple |
|---|---|
| Liste et annuaire | contenu, ordre, total ; l'annuaire ne montre jamais son lecteur |
| Recherche | par pseudo seulement : ni la ville ni le métier ne sont cherchés |
| Profil | chaque borne ; un champ vide efface ; ce que le service décide n'est pas modifiable |
| Bannière | formats, dimensions exactes, poids limite ; un refus laisse l'ancienne |
| Refus | le membre est relu après coup |

`InMemoryMemberUserbarStorage.php` gagne `count()`, pour vérifier qu'aucune image ne reste.

---

[← précédent](2026-12-29-1713-sort-songs-without-the-case-nor-the-accents-of-their-title.md) · [index](README.md) · [suivant →](2026-12-29-1730-stop-claiming-that-the-api-tests-prove-the-cache-purge.md)
