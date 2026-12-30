# Refuser le message d'un compte supprimé

> `a330095` · *Refuse the message of a deleted account*
> mardi 29 décembre 2026, 18:04 · 8 fichiers, +95 −3 · sur `main`

## En bref

Même situation que `cd57975` : le jeton d'un compte supprimé vaut encore jusqu'à 15 minutes. Quand un compte
disparaît, ses messages perdent leur expéditeur, pour ne pas garder l'identifiant du compte supprimé. Un message écrit **après** cet effacement le gardait pour toujours.

## Fichier par fichier

| Fichier | Ce qui change |
|---|---|
| `MailboxMemberDirectoryInterface.php` | `isDeleted()` : supprimé, pas seulement inconnu |
| `DoctrineMailboxMemberDirectory.php` | la requête sur le statut du membre |
| `SendMessageCommandHandler.php` | la vérification, avant de chercher les destinataires |
| `DeletedSenderException.php` *(nouveau)* | 403, « Ce compte a été supprimé » |

La méthode est écrite une deuxième fois, dans un second annuaire, au lieu d'être partagée avec les contacts :
chaque module a son propre Port vers les membres, et n'en demande que ce dont il a besoin.

## Les tests

| Test | Ce qu'il prouve |
|---|---|
| `testADeletedSenderMayNotWrite` | ni message ni copie ne sont enregistrés |
| `testOnlyADeletedMemberIsDeleted` | un membre actif et un membre inconnu ne sont pas supprimés |
| `testPostByADeletedAccountIsRefused` | par l'API, les tables sont identiques avant et après |

---

[← précédent](2026-12-29-1801-cover-the-mailbox-api-with-exact-and-edge-cases.md) · [index](README.md) · [suivant →](2026-12-29-1805-count-the-received-messages-in-several-states.md)
