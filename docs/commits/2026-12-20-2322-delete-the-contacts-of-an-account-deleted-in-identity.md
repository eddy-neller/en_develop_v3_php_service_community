# Un compte supprimé quitte les carnets de contacts

> `275b85f` · *Delete the contacts of an account deleted in identity*
> dimanche 20 décembre 2026, 23:22 · 4 fichiers, +151 −3

## En bref

Encore une réaction à `identity.user.deleted`, mais avec la décision **inverse** des autres modules :

| Module | À la suppression du compte |
|---|---|
| actualités, forum, galerie | le contenu reste, sans auteur |
| **contacts** | la demande **disparaît** |

La raison tient en une phrase : un message reste lisible sans son auteur ; un contact sans l'un de ses deux membres n'est plus rien.

## Fichier par fichier

### `DeleteContactsOnUserDeletedHandler.php` *(nouveau)*

Il traduit l'annonce en `DeleteMemberContactsCommand`, dans `once()`. La commande supprime les demandes **envoyées et reçues**, quel
que soit leur état. Oublier un sens laisserait, dans le carnet des autres, une ligne qui ne mène nulle part.

### `docs/integration_events.md`

Le tableau du contrat change : la suppression y est maintenant décrite par ses trois effets (pierre tombale, auteur effacé, contacts
supprimés). La différence entre « oublier l'auteur » et « supprimer » y est expliquée, pour que le prochain module choisisse en
connaissance de cause.

## Les tests

| Test | Ce qu'il prouve |
|---|---|
| traduction, déjà traitée, échec | le contrat commun des réactions |
| `testADeletedAccountTakesAllItsRequestsAlong` | par l'API : le carnet de l'autre membre a perdu la ligne, **et ses autres contacts sont là** |

La seconde moitié du dernier test est le témoin. Une commande qui viderait tout le monde passerait la première moitié.

## Ce qui n'a pas changé

Le message, l'inbox et les autres réactions. C'est l'avantage d'une réaction par module : en ajouter une ne touche à rien d'autre.

---

[← précédent](2026-12-20-2320-expose-the-contact-book-under-api-community-contacts.md) · [index](README.md) · [suivant →](2026-12-20-2323-seed-demo-contacts-and-record-the-contact-module-skip-ci.md)
