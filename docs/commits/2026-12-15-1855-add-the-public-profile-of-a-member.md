# Ajouter le profil public d'un membre

> `de80474` · *Add the public profile of a member*
> mardi 15 décembre 2026, 18:55 · 34 fichiers, +1714 −7 · sur `main`

## Le changement

| Route | Qui |
|---|---|
| `GET /members/{userAccountId}` | tout le monde |
| `GET` et `PATCH /members/me` | le membre lui-même |
| `PATCH /members/{userAccountId}` | l'administrateur |

Un champ absent ne change pas, un champ vide efface. Chaque fiche a sa propre étiquette de cache : modifier l'une ne vide pas les
autres.

`make fixtures` ne vide plus la table des membres. Elle recopie Identity, qui n'annoncera pas une seconde fois les mêmes
comptes.

---

[← précédent](2026-12-15-1425-add-the-member-context-provisioned-by-identity-facts-skip-ci.md) · [index](README.md) · [suivant →](2026-12-15-1900-add-the-userbar-of-a-member.md)
