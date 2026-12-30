# Écrire les règles des sondages

> `645774f` · *Add the Survey domain*
> vendredi 18 décembre 2026, 13:03 · 28 fichiers, +1766 −0 · sur `main`

## Le changement

`src/Domain/Survey/` *(nouveau)*.

- De 2 à 8 réponses, toutes différentes.
- **Au premier vote, les réponses se figent.** Les changer fausserait les votes déjà donnés. Le titre reste modifiable.
- Le total est la somme des réponses, jamais une valeur à part. L'ancien compteur, lui, se décalait.

---

[← précédent](2026-12-17-1816-move-the-messenger-routing-above-the-transports.md) · [index](README.md) · [suivant →](2026-12-18-1307-persist-survey-questions-in-postgresql.md)
