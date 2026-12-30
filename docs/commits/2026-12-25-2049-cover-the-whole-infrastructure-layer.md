# Tester toute l'Infrastructure

> `f732906` · *Cover the whole Infrastructure layer*
> vendredi 25 décembre 2026, 20:49 · 11 fichiers, +291 −16 · sur `main`

## Le changement

Une seule ligne sans test suffit maintenant à refuser un commit.

| Test | Ce qu'il prouve |
|---|---|
| `LastModifiedListenerTest` *(nouveau)* | une réponse est datée d'après ses données, et répond 304 à qui l'a déjà |
| `JwtSubscriberTest` *(nouveau)* | un jeton refusé répond 401 avec la raison |

---

[← précédent](2026-12-25-2026-ignore-the-local-gstack-files.md) · [index](README.md) · [suivant →](2026-12-25-2052-run-the-validation-translations-test.md)
