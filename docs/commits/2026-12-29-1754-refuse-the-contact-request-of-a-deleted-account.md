# Refuser la demande de contact d'un compte supprimé

> `cd57975` · *Refuse the contact request of a deleted account*
> mardi 29 décembre 2026, 17:54 · 9 fichiers, +94 −2 · sur `main`

## En bref

Un jeton de connexion n'est pas révoqué à la suppression d'un compte : il reste valable jusqu'à 15 minutes.
Pendant ce temps, son porteur pouvait encore écrire ici.

```text
compte supprimé → ses demandes de contact sont effacées
…puis, avec le vieux jeton : nouvelle demande → enregistrée
                                              → plus personne ne peut la retirer
```

L'effacement est déjà passé, et ne repassera pas.

## Fichier par fichier

### `ContactMemberDirectoryInterface.php` et `DoctrineContactMemberDirectory.php`

`isDeleted()` : une requête qui compte les membres de cet identifiant au statut « supprimé ».

La nuance qui compte : **supprimé n'est pas inconnu**. Un nouveau membre peut demander un contact avant que son
inscription soit arrivée par le bus. Lui doit pouvoir continuer.

### `RequestContactCommandHandler.php`

La vérification, dans la transaction, avant de créer la demande.

### `DeletedRequesterException.php` *(nouveau)*

Une 403, « Ce compte a été supprimé », avec sa traduction.

## Les tests

| Test | Ce qu'il prouve |
|---|---|
| `testADeletedRequesterMayNotAsk` | refus, rien d'enregistré, aucun événement |
| `testOnlyADeletedMemberIsDeleted` | actif et inconnu ne sont **pas** supprimés |
| `testPostByADeletedAccountIsRefused` | par l'API, la table est identique avant et après |

## À retenir

La messagerie (`a330095`), les actualités (`f852b13`) et le forum (`50cebee`) avaient le même défaut, corrigé de
la même façon dans l'heure qui suit.

---

[← précédent](2026-12-29-1747-cover-the-contact-api-with-exact-and-edge-cases.md) · [index](README.md) · [suivant →](2026-12-29-1755-ignore-an-empty-state-filter.md)
