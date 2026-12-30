# Un message, et une copie par destinataire

> `677c597` · *Add the Mailbox domain: messages and their received copies*
> lundi 21 décembre 2026, 09:25 · 33 fichiers, +1718 −1

## En bref

Ana écrit à Bob et à Carla. Bob supprime le message. Carla doit toujours l'avoir, et Ana doit le retrouver dans ses envois. Un seul
objet ne peut pas porter ces trois situations.

```text
Message (Ana) ── figé à l'envoi : sujet, texte, destinataires
   ├── copie de Bob     « corbeille »
   └── copie de Carla   « non lu »
```

Ce commit écrit ces règles, sans base ni API.

## Fichier par fichier

### `Message.php` *(nouveau)*

Il ne change **jamais** après l'envoi. De un à huit destinataires, sans doublon, sans soi-même. Si le compte de l'auteur disparaît, il
devient inconnu, « comme une lettre dont on a perdu l'expéditeur ».

### `ReceivedMessage.php` *(nouveau)*

La copie. Son destinataire seul la voit, change son état et la supprime. Quatre états, dans tous les sens : non lu, lu, archivé,
corbeille.

`deliver()` refuse si la boîte est pleine : 80 non lus ou 2 000 messages. Deux choix intéressants :

- Les nombres sont donnés par le cas d'usage, qui les a comptés **sous verrou** ; la règle, elle, est décidée ici.
- L'erreur **nomme** le destinataire. Avec huit destinataires, l'auteur doit savoir lequel bloque.

### `ReceivedMessageBatch.php` *(nouveau)*

Trente copies au plus à la fois, sans doublon. Mettre la limite dans un objet garantit qu'aucun cas d'usage ne l'oubliera.

### « Introuvable » plutôt qu'« interdit »

Lire la copie d'un autre rend *introuvable*. Répondre « interdit » confirmerait que le message existe.

## Les tests

| Test | Ce qu'il prouve |
|---|---|
| huit destinataires passent, neuf non | la limite exacte |
| doublon, soi-même, aucun | chaque refus a son message |
| `testChangeStateToTheSameStateChangesNothing` | marquer lu un message lu n'est pas un fait |
| `testAMessageWhoseSenderIsGoneIsNobodysToRead` | sans auteur, personne ne le retrouve dans ses envois |

## Ce qui n'est pas là

Les limites (8, 30, 80, 2 000) viennent de l'ancienne application. Aucun e-mail n'est prévu : ce sera le rôle du futur service
Notification.

---

[← précédent](2026-12-20-2323-seed-demo-contacts-and-record-the-contact-module-skip-ci.md) · [index](README.md) · [suivant →](2026-12-21-0926-mirror-identitys-dev-accounts-as-fixture-members.md)
