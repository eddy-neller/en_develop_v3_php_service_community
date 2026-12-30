# Refuser un nombre là où un texte traduit est attendu

> `10abf91` · *Refuse a number where a translated text is expected*
> mardi 29 décembre 2026, 12:29 · 10 fichiers, +40 −20 · sur `main`

## En bref

Un champ traduit s'envoie ainsi : `{"title": {"en": "News"}}`. PHP vérifie que `title` est un tableau, mais pas
ce qu'il contient. Et `Assert\Length` accepte un nombre, qu'elle lit comme un texte.

```text
{"title": {"en": 12}}  → array ? oui → Length ? « 12 », 2 caractères, oui → Domain : reçoit 12 → 500
```

## Le changement

`new Assert\Type('string')` en tête des contraintes de chaque langue, dans les six DTO qui portent des
traductions :

| Module | Champs |
|---|---|
| Actualités | titre, contenu |
| Partenaires | description |
| Portfolio | rôle, description |

La règle rejoint `src/Presentation/AGENTS.md` : toute `Assert\Collection` de textes commence par ce type.

## Les tests

Un cas « is a number » par champ, à la création et à la modification : 422, et le message nomme la langue
(`title[en]`).

---

[← précédent](2026-12-29-1226-cover-the-portfolio-api-with-exact-and-edge-cases.md) · [index](README.md) · [suivant →](2026-12-29-1230-accept-a-multipart-field-sent-as-an-array.md)
