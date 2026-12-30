# Le formulaire de contact change de service

> `2dc0988` · *Move the contact form from identity to community*
> mardi 22 décembre 2026, 16:06 · 45 fichiers, +1850 −5

## En bref

Le formulaire « écrire à l'administrateur » vivait dans `service_identity`, sans rapport avec les comptes. Il arrive ici, avec les
mêmes champs, les mêmes limites et la même réponse.

**À savoir : plus aucun e-mail ne part.** L'ancien service l'envoyait lui-même. L'envoi reviendra avec le futur service Notification.
D'ici là, le worker note seulement qu'un message a été reçu.

```text
visiteur → message vérifié → mis en attente (outbox) → 204
                                     └→ worker → une ligne de journal, sans contenu
                                                 (plus tard : service Notification → e-mail)
```

## Fichier par fichier

### `ContactFormMessage.php` *(nouveau)*

Un objet métier **sans table**. Il vérifie les valeurs, produit un événement, puis disparaît. On ne conserve pas ce que l'on n'a pas
besoin de relire.

Les quatre champs sont vérifiés deux fois : à l'entrée de l'API, qui rend toutes les erreurs d'un coup, puis ici, après avoir retiré
les espaces. Un nom fait seulement d'espaces passe la première vérification, pas la seconde.

### `SubmitContactFormCommandHandler.php` *(nouveau)*

La transaction ne contient que l'événement. Elle garantit une chose : si le visiteur a reçu 204, son message est bien en attente, même
si le worker est arrêté.

### `ForwardContactFormToNotificationHandler.php`, `ContactFormNotificationPublisherInterface.php` *(nouveaux)*

La réaction du worker appelle une interface. Le jour où le service Notification existera, une seule classe sera à remplacer.

### `LogOnlyContactFormNotificationPublisher.php` *(nouveau)*

L'implémentation actuelle. Elle note trois identifiants, **jamais** le nom, l'adresse ni le texte. Un journal est lu par bien plus de
monde qu'une boîte mail.

### `docs/contact_form.md` *(nouveau)*

D'où vient le formulaire, son trajet, et ce qui manque.

## Les tests

| Test | Ce qu'il prouve |
|---|---|
| `testSendMailWithoutAccount` | aucun compte nécessaire, 204 sans contenu |
| les refus, un par champ | mêmes limites qu'avant |
| `Blank name` | la seconde vérification sert vraiment |
| `testItLogsOnlyIdentifiersNeverThePersonalData` | rien de personnel dans le journal |

## Ce qu'il faut surveiller

Le contenu du message est dans la table d'attente jusqu'à son traitement. S'il échoue plusieurs fois, il y reste dans la file d'échec,
avec l'adresse du visiteur.

---

[← précédent](2026-12-22-1557-add-an-async-transport-on-the-services-own-rabbitmq.md) · [index](README.md) · [suivant →](2026-12-22-1636-log-the-contact-form-event-in-its-handler.md)
