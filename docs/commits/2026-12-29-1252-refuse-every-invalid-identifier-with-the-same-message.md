# Refuser tout identifiant invalide avec le même message

> `6aff40f` · *Refuse every invalid identifier with the same message*
> mardi 29 décembre 2026, 12:52 · 30 fichiers, +109 −22 · sur `main`

## En bref

Un UUID porte un numéro de version. Le Domain accepte les versions 1 à 5, la validation de Symfony acceptait
aussi 6 à 8. De plus, `Assert\Uuid` ne dit rien d'une chaîne vide. Dans ces deux cas, l'identifiant passait la
validation, échouait plus loin, et le client lisait un nom de classe PHP.

| Envoyé | Avant | Après |
|---|---|---|
| `""` | « Invalid PartnerOwnerId » | « This value should not be blank » |
| UUID de version 7 | « Invalid PartnerOwnerId » | « This value is not a valid UUID » |
| `null`, champ facultatif | accepté | accepté |

## Fichier par fichier

### `src/Presentation/Shared/RouteRequirements.php`

La constante `UUID_VERSIONS`, à côté du motif des adresses. Les deux disent la même chose, au même endroit.

### 21 DTO, dans huit modules

- partout : `Assert\Uuid(versions: RouteRequirements::UUID_VERSIONS)` ;
- champ facultatif : `Assert\NotBlank(allowNull: true)` en plus, pour refuser le vide sans refuser `null`.

### `src/Presentation/AGENTS.md`

La règle, avec ses deux raisons.

## Les tests

Dans les modules touchés, un UUID de version 7 et un identifiant vide sont refusés avec le message attendu.

## À retenir

Une ligne de ce commit va trop loin : dans les réponses d'un sondage, elle refuse aussi `null`, qui voulait dire
« nouvelle réponse ». C'est corrigé moins d'une heure après par `36af5c3`.

---

[← précédent](2026-12-29-1250-sort-on-several-fields-in-the-order-of-the-request.md) · [index](README.md) · [suivant →](2026-12-29-1253-describe-who-may-illustrate-and-search-a-partner.md)
