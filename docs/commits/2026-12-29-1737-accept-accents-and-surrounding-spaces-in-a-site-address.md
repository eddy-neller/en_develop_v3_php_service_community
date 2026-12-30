# Accepter les accents et les espaces dans une adresse de site

> `c6a7b5d` · *Accept accents and surrounding spaces in a site address*
> mardi 29 décembre 2026, 17:37 · 13 fichiers, +92 −23 · sur `main`

## En bref

Le membre qui colle l'adresse de son site recevait « l'adresse doit être en http ou https », alors qu'elle
l'est. La fonction de PHP qui vérifie une adresse, `filter_var()`, ne connaît que les lettres sans accent.

## Fichier par fichier

### `src/Domain/SharedKernel/Url/AsciiUrl.php` *(nouveau)*

L'idée : pour **vérifier** seulement, remplacer chaque lettre ou chiffre étranger par un `a`. La forme de
l'adresse reste la même, et `filter_var()` peut la juger. L'adresse d'origine est celle qui est enregistrée.

```text
https://exämple.com/été   → vérifiée comme https://example.com/ata  → valide
                          → enregistrée telle quelle
```

Seulement les lettres et les chiffres : un caractère invisible n'est pas remplacé, et fait donc toujours refuser
l'adresse. C'est ce qui évite d'ouvrir une porte aux adresses trompeuses.

### `MemberProfile.php`, `PartnerUrl.php`, `SiteUrl.php`

Les trois Value Objects vérifient la version ASCII au lieu de l'original.

### `MemberProfileInput.php` et les DTO des partenaires et des sites

`normalizer: 'trim'` : les espaces autour ne comptent plus. Pour le profil, une adresse faite d'espaces
**efface** le champ, comme les autres. `Assert\When` évite de la faire passer par `Assert\Url`, qui la
refuserait.

## Les tests

`AsciiUrlTest` couvre les lettres remplacées et quatre caractères qui doivent rester (espace insécable, inverseur
de sens, espace sans largeur, octet illisible). Par l'API : accents, espaces autour, et `https://example.com/a b`
toujours refusé.

---

[← précédent](2026-12-29-1735-sort-members-without-the-case-nor-the-accents-of-their.md) · [index](README.md) · [suivant →](2026-12-29-1747-cover-the-contact-api-with-exact-and-edge-cases.md)
