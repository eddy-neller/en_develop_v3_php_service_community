# Formulaire de contact

> **En bref.** Un visiteur, sans compte, écrit à l'administrateur du site par
> `POST /api/community/send-mail`. Le service vérifie le message, le pose dans l'outbox et répond
> 204. **Aucun e-mail ne part aujourd'hui** : le worker se contente de journaliser qu'un message
> attend, sans son contenu. L'envoi viendra avec le futur service Notification, par le bus.

## D'où il vient

Le formulaire vivait dans service_identity (`POST /api/util/send-mail`), qui envoyait l'e-mail
lui-même par son Mailer. Il n'a rien à voir avec les comptes : il appartient aux fonctionnalités
communautaires, et a été déplacé ici le 2026-12-22. Mêmes champs, mêmes bornes, même réponse 204 ;
seule l'URL change.

| Champ | Règle |
|---|---|
| `name` | 2 à 50 caractères, sur une ligne |
| `email` | adresse valide, 100 caractères au plus |
| `subject` | 5 à 100 caractères, sur une ligne |
| `message` | 10 à 1 000 caractères |

Les espaces autour de chaque champ ne comptent pas, et sont retirés : un nom fait d'espaces est
refusé. Le DTO (`ContactFormInput`) répond tôt, avec tous les champs en défaut ; le Domain revérifie
chaque valeur (`SenderName`, `SenderEmail`, `Subject`, `MessageBody`). Le nom et l'objet refusent un retour à la ligne : ils iront dans les
en-têtes de l'e-mail, où il permettrait d'en ajouter un autre (`Bcc: …`). La route Kong porte un
quota par IP, comme tout ce qui s'écrit sans compte.

## Le chemin d'un message

```text
POST /api/community/send-mail
  └─ ContactFormSubmitProcessor ── SubmitContactFormCommand ──> SubmitContactFormCommandHandler
       └─ ContactFormMessage::submit()  →  ContactFormSubmittedEvent, dans l'outbox (domain_events)
                                                   │ worker
                                                   ▼
                       ContactFormSubmittedHandler
                         └─ aujourd'hui : une ligne de log, rien n'est transmis
```

- **Le message n'est pas conservé.** `ContactFormMessage` est un agrégat sans table : il n'existe
  que le temps de produire son événement. Son identifiant vient d'un Port
  (`ContactFormMessageIdGeneratorInterface`), qui tient lieu du `nextIdentity()` d'un repository.
- **L'outbox fait foi.** La réponse 204 veut dire « reçu et mis en file », pas « envoyé ». Une
  fois la transmission branchée, un échec lèvera une exception : Messenger la retentera, puis
  rangera le message dans `failed_domain_events`.
- **Aucun cache à purger** : rien ne lit ces messages (`DomainEventCacheTags` renvoie `[]`).

## Données personnelles

L'événement porte l'adresse e-mail, le nom et le texte du visiteur : la future réaction en a
besoin pour écrire à l'administrateur (règle du Domain : une donnée personnelle voyage si un
consommateur la lit). **Aucune ne sort dans un journal** : `ContactFormSubmittedHandler`
n'écrit que `event`, `event_id` et `aggregate_id`, et son test le vérifie à la clé près.

L'événement ne porte **aucune langue**. C'est le service Notification qui choisira celle de
l'e-mail envoyé à l'administrateur.

## À traiter plus tard : brancher le service Notification

`TODO(Notification)` dans `ContactFormSubmittedHandler`. Quand le service existera :

1. un contrat d'intégration versionné (`community.contact_form.submitted`, `version`, `eventId`
   repris de l'événement, jamais régénéré) ;
2. un publieur SNS appelé par le handler à la place du log, borné dans le temps comme toute
   publication sur le bus, et qui lève quand la publication échoue ;
3. le topic et la file du consommateur dans `aws_local`, et le rattachement du worker au topic.

Rien d'autre ne change ici : le cas d'usage, l'événement et le handler sont déjà en place.
