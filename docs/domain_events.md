# Domain Events

> **En bref.** Quand un agrégat change, il enregistre un **fait** : « une signature a été postée ».
> Ce fait est écrit en base dans la **même transaction** que l'agrégat, puis un worker le lit et
> exécute les réactions. Rien ne se perd si une réaction échoue : le fait attend, et on réessaie.
>
> Dans ce service, les faits servent surtout à deux choses : **journaliser** et **purger le cache de
> lecture**. Un seul a une réaction dédiée, le formulaire de contact. **Ce service ne publie rien sur
> le bus** entre services, il ne fait qu'y écouter `service_identity` :
> [`integration_events.md`](integration_events.md).

Pour les bus et les middlewares, voir [`CQRS_messenger.md`](CQRS_messenger.md) ; pour chaque option du
fichier de configuration, [`config/packages/messenger.md`](config/packages/messenger.md).

## Le problème résolu

Sans outbox, un handler enregistrerait son agrégat, **puis** exécuterait les réactions :

```php
$this->transactional->transactional(fn () => ...);     // COMMIT
$this->dispatcher->dispatchAll($message->releaseEvents()); // hors transaction
```

Deux défauts :

1. **Perte silencieuse.** Si la réaction échoue, la réponse « message reçu » est déjà acquise, mais
   personne ne le transmettra jamais. Aucune trace, aucune reprise possible.
2. **Latence.** L'appelant HTTP attend la fin de toutes les réactions.

L'**outbox** règle les deux : l'événement est une ligne écrite dans la transaction de l'agrégat, et
les réactions s'exécutent plus tard, avec des essais répétés.

## Vue d'ensemble

```text
┌─ Command handler (Application) ──────────────────────────────┐
│  $this->transactional->transactional(function () {           │
│      $this->repository->add($signature);          ──┐ même   │
│      $this->eventBus->publishAll(                   │ trans- │
│          $signature->releaseEvents()                │ action │
│      );                                           ──┘        │
│  });                                                         │
└──────────────────────────┬───────────────────────────────────┘
                           │ COMMIT atomique
                           ▼
              ┌────────────────────────────────────────────────┐
              │  CacheInvalidationMiddleware  (command.bus)    │
              │  purge les tags de cache, avant la réponse     │
              └────────────┬───────────────────────────────────┘
                           ▼
              ┌────────────────────────────┐
              │  messenger_messages        │  outbox Doctrine
              │  queue_name=domain_events  │
              └────────────┬───────────────┘
                           │  messenger:consume domain_events
                           ▼
┌─ Worker (Infrastructure) ────────────────────────────────────┐
│  LogDomainEventHandler         tous les événements           │
│  ContactFormSubmittedHandler   community.contact_form.       │
│                                submitted                     │
└──────────────────────────┬───────────────────────────────────┘
                           │ échec définitif après 6 retries (~10 min)
                           ▼
              ┌───────────────────────────────────┐
              │  queue_name=failed_domain_events  │
              └───────────────────────────────────┘
```

## 1. Enregistrer un fait métier

Les événements vivent dans `src/Domain/<Module>/Event/`. Ils sont `final readonly`, ne dépendent
d'aucun framework, et implémentent `DomainEventInterface` :

```php
interface DomainEventInterface
{
    public function eventId(): string;      // identité stable, clé de déduplication
    public function aggregateId(): string;  // sujet de l'événement, pour corréler les journaux
    public function occurredOn(): DateTimeImmutable;
    public function eventName(): string;    // 'community.guestbook.signature.posted'
}
```

`DomainEventIdentityTrait` (SharedKernel) fournit `eventId()` et le générateur. L'événement l'assigne
**dans son constructeur** :

```php
final readonly class SignaturePostedEvent implements GuestbookDomainEventInterface
{
    use DomainEventIdentityTrait;

    public function __construct(
        private SignatureId $signatureId,
        private DateTimeImmutable $occurredOn,
    ) {
        $this->eventId = self::generateEventId();
    }
    // ...
}
```

- **`eventId()`** est tiré une seule fois, à la construction (`bin2hex(random_bytes(16))`, du PHP
  pur), et voyage avec l'événement. Il reste donc identique à chaque redélivrance : c'est ce qui
  permet de reconnaître un doublon.
- **`aggregateId()`** rend l'identifiant du sujet (`$this->signatureId->toString()`). Il sert à
  retrouver dans les journaux tout ce qui concerne une signature, **jamais** par une donnée
  personnelle.
- **Le marqueur du module** (`GuestbookDomainEventInterface`) étend `DomainEventInterface`. Un
  consommateur qui réagit à *tout* fait du module se type dessus, au lieu d'énumérer les classes :
  c'est ce que fait la purge du cache (§6).

L'agrégat enregistre ses événements via `DomainEventTrait` :

```php
$signature->recordEvent(new SignaturePostedEvent($id, $now));
// ...
$events = $signature->releaseEvents(); // récupère ET vide la liste
```

### Les compteurs anonymes sont des faits

Un clic sur un partenaire (`PartnerClickedEvent`) ou sur un site du portfolio (`SiteClickedEvent`),
une vue d'image (`ImageViewedEvent`) ou de sujet (`TopicViewedEvent`), une écoute du jukebox
(`SongListenedEvent`) sont enregistrés par leur agrégat comme tout autre fait : publiés dans la
transaction de l'incrément, ils sont journalisés par le worker et purgent le cache de leur module.
Pour une vue ou une écoute, seulement celui des images, des sujets ou des morceaux : les catégories
n'en dépendent pas.

Le compteur lui-même reste écrit par un `UPDATE … + 1` atomique, pour que deux clics simultanés en
comptent bien deux. L'événement ne porte rien sur le visiteur. Une ligne d'outbox par clic, vue ou
écoute est le prix accepté ; le quota Kong par IP de chaque route en borne le nombre.

**Exception : un vote de sondage n'est pas un événement.** `RecordSurveyVoteCommandHandler` est le
seul handler de commande qui ne publie rien. Les lectures de Survey ne sont pas en cache, il n'y a
donc rien à purger ([`redis_query_cache.md`](redis_query_cache.md)).

### Ce qu'un événement ne doit pas transporter

**Aucun secret.** Un événement est écrit en clair dans `messenger_messages`, et y reste tant qu'il
n'est pas consommé, voire indéfiniment dans `failed_domain_events`.

**Aucune donnée personnelle non nécessaire.** Un événement peut en porter une si une réaction en a
besoin. La question à se poser : **quel consommateur la lit ?**

- `ContactFormSubmittedEvent` porte le nom, l'adresse, l'objet et le texte du visiteur : l'e-mail à
  l'administrateur se composera avec. Le message n'est conservé nulle part ailleurs
  ([`contact_form.md`](contact_form.md)).
- `SignaturePostedEvent` ne porte que l'identifiant de la signature : aucune réaction ne lit son
  auteur ni son texte.

Même justifiée, une donnée personnelle ne sort **jamais** dans un journal : les journaux sont
agrégés, conservés, souvent exportés. `ContactFormSubmittedHandler` n'écrit que `event`, `event_id` et
`aggregate_id`.

### Événements existants

La liste à jour est dans le code (`src/Domain/*/Event/`). Les noms suivent
`community.<module>.<sujet>.<fait>`, ou `community.<module>.<fait>` quand le module n'a qu'un sujet.

| Module | Sujets | Réaction dédiée |
|---|---|---|
| Contact | demande de contact | — |
| ContactForm | message du formulaire | `ContactFormSubmittedHandler` : journalise qu'un message attend |
| Forum | catégorie, sujet, message | — |
| Gallery | catégorie, image | — |
| Guestbook | signature | — |
| Jukebox | catégorie, morceau | — |
| Mailbox | message envoyé, copie reçue | — |
| Member | membre | — |
| News | article, commentaire | — |
| Partner | partenaire | — |
| Portfolio | site | — |
| Survey | question | — |

**Tous** déclenchent en plus la journalisation (`LogDomainEventHandler`), dans le worker, et passent
par `DomainEventCacheTags`, dans la requête, pour la purge du cache.

## 2. Publier dans la transaction

L'Application publie via un Port, `DomainEventBusInterface` :

```php
interface DomainEventBusInterface
{
    /** @param DomainEventInterface[] $events */
    public function publishAll(array $events): void;
}
```

**La règle** : `publishAll()` est appelé **à l'intérieur** du callback
`TransactionalInterface::transactional()`, juste après l'écriture de l'agrégat.

```php
// PostSignatureCommandHandler
$this->transactional->transactional(function () use ($signature): void {
    $this->repository->add($signature);
    $this->eventBus->publishAll($signature->releaseEvents());
});

return SignatureItem::fromSignature($signature);
```

`MessengerDomainEventBus` dispatche sur `event.bus`, routé vers le transport `domain_events`. Ce
transport Doctrine fait son `INSERT` sur **la connexion courante**, donc dans la transaction ouverte
par le handler : l'agrégat et ses événements sont commités ensemble, ou pas du tout.

Le dispatch s'arrête au `SendMessageMiddleware` de Messenger : aucune réaction ne s'exécute pendant la
requête HTTP. C'est pourquoi `MessengerDomainEventBus` ne lit aucun `HandledStamp`, contrairement à
`MessengerCommandBus`.

**Corollaire** : publier ne doit jamais déclencher d'appel externe (HTTP, e-mail). Il rallongerait la
transaction, et le commit dépendrait d'un service tiers.

### Pourquoi pas `DispatchAfterCurrentBusStamp` ?

Ce stamp fait attendre un second message jusqu'à la réussite du premier. Il **ordonne** deux envois
dans le même processus, mais ne rend pas **atomiques** le `COMMIT` et l'envoi : un arrêt du processus
entre les deux perd le message. Avec l'outbox, un rollback supprime l'agrégat et l'événement
ensemble, et le worker ne peut lire l'événement qu'après le commit.

## 3. L'outbox Doctrine

```yaml
# config/packages/messenger.yaml
domain_events:
  dsn: "doctrine://default?queue_name=domain_events&auto_setup=false"
  options:
    check_delayed_interval: 1000
    redeliver_timeout: 300
  failure_transport: failed_domain_events
  retry_strategy:
    max_retries: 6
    delay: 10000
    multiplier: 2
    max_delay: 300000
    jitter: 0.1
```

Trois réglages comptent :

- **`auto_setup=false`, dans tous les environnements.** En PostgreSQL, créer une table fait partie de
  la transaction : si Messenger créait `messenger_messages` pendant une transaction métier, un
  rollback la ferait disparaître. La table vient donc d'une migration (`Version20261213120000`).
- **`check_delayed_interval: 1000`.** Un événement neuf réveille le worker aussitôt (`LISTEN`/`NOTIFY`
  de PostgreSQL). Un retry différé, lui, ne prévient personne à son échéance : seul un contrôle
  périodique le voit, toutes les 60 s par défaut, chaque seconde ici.
- **`redeliver_timeout: 300`.** Un message pris par un worker mort est repris au bout de cinq minutes,
  au lieu d'une heure.

Le détail et les mesures : [`config/packages/messenger.md`](config/packages/messenger.md).

Le bus :

```yaml
event.bus:
  default_middleware:
    allow_no_handlers: true
  middleware:
    - doctrine_ping_connection
    - doctrine_close_connection
```

- **`allow_no_handlers: true`** : un événement sans réaction ne doit pas faire échouer le worker.
- **Pas de `UnwrapHandlerFailedExceptionMiddleware`**, contrairement à `command.bus` et `query.bus` :
  Messenger s'appuie sur `HandlerFailedException` pour choisir entre un retry et un échec définitif.

Le routage cible l'**interface** : tout nouvel événement est couvert sans configuration.

```yaml
routing:
  App\Domain\SharedKernel\Event\DomainEventInterface: domain_events
```

### Tables

| Table | Rôle |
|---|---|
| `messenger_messages` | outbox (`queue_name = 'domain_events'`) et files d'échec (`failed_domain_events`, `failed_user_events`, `failed_async`) |
| `processed_event` | inbox : couples (`event_id`, `handler`) déjà traités, clé primaire composite |

`processed_event` n'est pas une entité ORM. `config/packages/doctrine.yaml` l'exclut de
l'introspection (`schema_filter`), sans quoi `doctrine:migrations:diff` proposerait de la supprimer.
`messenger_messages`, elle, est ajoutée au schéma par `symfony/doctrine-messenger`.

## 4. Le worker et ses handlers

Le conteneur `worker` lance les consommateurs par Supervisor
(`docker/app/supervisor/conf.d/worker/messenger-worker.conf`) : deux processus pour `domain_events`.
Chacun s'arrête après une heure, 256 Mo, 100 messages ou 5 échecs, et Supervisor le relance : un
processus qui vit trop longtemps accumule mémoire et connexions. À la main :

```bash
make messenger-consume-events
# bin/console messenger:consume domain_events -vv --time-limit=3600 --memory-limit=256M --limit=100 --failure-limit=5
```

**Au déploiement**, demander d'abord l'arrêt propre avec `make messenger-stop-workers` : Messenger
termine le message en cours, puis Supervisor redémarre le processus. Si `messenger-worker.conf`
change, reconstruire l'image et recréer le conteneur `worker` : le fichier est copié dans l'image, pas
monté.

**Une panne de PostgreSQL fait attendre le worker, elle ne l'arrête pas.** Le transport est décoré par
`DatabaseOutageTolerantTransport` : une perte de connexion est journalisée (`Outbox database
unreachable`), le consommateur attend de 1 à 30 s, réessaie, et reprend seul (`Outbox database
reachable again`). Sans lui, Supervisor abandonnait le processus (`FATAL`) après environ quatre
minutes, et plus aucun fait ne partait de l'outbox. Toute autre erreur de base tue toujours le
processus, et c'est voulu.

Les handlers des Domain Events vivent dans
`src/Infrastructure/Symfony/Messenger/Event/Domain/Handler/`, un par réaction, annotés
`#[AsMessageHandler(bus: 'event.bus', sign: true)]`.

`LogDomainEventHandler` est typé sur `DomainEventInterface` : il journalise **tout** événement, sans
qu'aucune déclaration soit nécessaire pour un nouveau.

```php
$this->logger->info('Domain event handled', [
    'event' => $event->eventName(),
    'event_id' => $event->eventId(),
    'aggregate_id' => $event->aggregateId(),
    'occurred_on' => $event->occurredOn()->format('Y-m-d H:i:s'),
]);
```

Un handler de réaction n'a donc **pas** à re-journaliser le fait. Il ne trace que ce qui lui est
propre : `ContactFormSubmittedHandler` signale que le message n'a été transmis à personne, faute de
service Notification.

Un handler reste de l'**adaptation**. Si la réaction est un cas d'usage de ce service, il passe par
`CommandBusInterface` ; si elle sort du service, par un contrat d'infrastructure. Jamais l'agrégat en
direct.

## 5. Idempotence

Messenger garantit **au moins une fois**, jamais exactement une fois : un worker tué juste avant
d'acquitter fait revenir le message. Il faut donc pouvoir reconnaître un doublon.

La table `processed_event` retient les réactions déjà exécutées, via `ProcessedEventLedgerInterface`.
C'est un contrat interne à l'Infrastructure, pas un Port : aucun cas d'usage ne le consomme.

```php
public function once(string $eventId, string $handler, callable $effect): void;
public function hasProcessed(string $eventId, string $handler): bool;
public function markProcessed(string $eventId, string $handler): void;
```

`once()` n'exécute pas l'effet si le couple est déjà traité, et ne marque **qu'après** son succès.
L'ordre inverse perdrait l'effet sans la moindre erreur en cas de panne entre les deux.
`markProcessed()` insère en `ON CONFLICT DO NOTHING` : si deux workers traitent le même doublon en
même temps, la clé primaire les départage.

Trois régimes, selon la nature de l'effet :

| Régime | Qui, aujourd'hui | Mécanique | Garantie |
|---|---|---|---|
| **Journalisation** | `LogDomainEventHandler`, `ContactFormSubmittedHandler` | aucun ledger | un doublon n'est qu'une ligne de log en plus |
| **Commande dispatchée ou effet externe** | les handlers `…OnUser…Handler` des faits d'identity | `once()` | au-moins-une-fois, dédupliqué ; le cas d'usage idempotent absorbe le reste |
| **Effet en base dans la transaction du handler** | *personne* | `hasProcessed()`, l'effet, puis `markProcessed()`, dans **une même transaction** | exactement une fois : si l'effet est annulé, la trace l'est aussi |

**Aucun Domain Event de ce service n'utilise donc le ledger** : leurs deux handlers ne font que
journaliser. Il sert aux faits reçus d'identity ([`integration_events.md`](integration_events.md)).
`ContactFormSubmittedHandler` en aura besoin le jour où il publiera vraiment vers le service
Notification : un effet externe, donc `once()`.

**Limite assumée** : une panne entre l'effet et son marquage rejoue l'effet. Pour une commande, sa
convergence rend le rejeu inoffensif. Pour une publication sur le bus, c'est au consommateur de
reconnaître le doublon à l'`eventId`, qu'il ne faudra **jamais régénérer** à la publication.

### Pourquoi une table plutôt que `DeduplicateStamp`

Symfony fournit un `DeduplicateStamp`, et son middleware est déjà présent dans les bus. Il ne répond
pas au même problème : il empêche d'**émettre** un second message tant qu'un premier de même clé est
en vol. À la consommation, il ne vérifie rien, il relâche son verrou. Un message **redélivré** passe
donc sans être arrêté.

| | `DeduplicateStamp` | ledger `processed_event` |
|---|---|---|
| Durée | celle du verrou (300 s par défaut) | permanente |
| Granularité | l'enveloppe | le couple (`event_id`, `handler`) |
| Atomicité avec l'effet | impossible : relâcher un verrou n'est pas transactionnel | possible : `markProcessed()` dans la transaction de l'effet |
| Doublon | écarté sans bruit | reconnu, sans effet |

La granularité est décisive ici : `identity.user.deleted` a sept handlers, un par module qui garde un
`userAccountId`. Si celui du forum échoue, lui seul doit recommencer.

S'ajoute une incompatibilité : `publishAll()` est appelé dans la transaction métier. Y prendre un
verrou Redis violerait la règle « aucun appel externe pendant la publication » (§2), et un rollback
laisserait le verrou pris.

### À traiter plus tard : purger l'inbox

**Décidé le 2026-12-15, pas encore fait.** `processed_event` n'est jamais purgée. Elle reçoit une
ligne par fait de `service_identity` et par handler, et grossit sans fin, alors qu'une redélivrance
n'arrive plus après quelques semaines. Même chantier dans service_identity (son
`docs/domain_events.md`, même section).

**La cible**, celle du shop transposée à PostgreSQL :

| Pièce | Travail |
|---|---|
| colonne `source` | l'enum `ProcessedEventSource` du shop (`Event/Inbox/`), écrit par `markProcessed()` : `outbox` (7 jours) ou `bus.identity` (30 jours) |
| commande `inbox:purge` | `DELETE` des lignes plus anciennes que la rétention de leur source, par lots |
| déclencheur | **pas de cron dans l'image** (le worker est répliqué, chaque tâche tournerait une fois par instance) : Symfony Scheduler sous verrou `LOCK_DSN`, ou CronJob en production |

**Rétentions**, reprises du shop : SQS ne garde pas un message plus de 14 jours, 30 laissent une
marge franche ; la redélivrance de l'outbox est de l'ordre de l'heure, 7 jours couvrent un rejeu
manuel depuis la file d'échec. Se souvenir plus longtemps ne protège d'aucun doublon.

**Par où commencer** : la colonne et l'enum d'abord (toutes les lignes existantes viennent d'identity,
donc `bus.identity`), la commande ensuite, le déclencheur en dernier. **Quand ça devient nécessaire** :
avant la mise en production ; d'ici là, le volume de développement est négligeable.

**Piège déjà payé** : ne pas ajouter l'enum seul « pour plus tard » — une colonne que rien ne lit.
C'est ce qui a été écarté le 2026-12-15.

## 6. Le cache de lecture n'attend pas le worker

Un client qui relit juste après son écriture — le front qui recharge le livre d'or après une
signature — arrive avant le réveil du worker. Si la purge du cache passait par l'outbox, il recevrait
la version d'avant.

Elle a donc lieu dans la requête, dans le `CacheInvalidationMiddleware` du `command.bus` :

```text
command.bus ─→ CacheInvalidationMiddleware ─→ … ─→ handler
                            │                        │ transactional() { … } → COMMIT
                            └────────────────────────┘ purge des tags, au retour
```

- `MessengerDomainEventBus` remet chaque événement publié au `PublishedDomainEventCollector`, en plus
  de l'écrire dans l'outbox.
- Le middleware **entoure** le handler : il purge après le commit. Purger avant serait pire que tard,
  un autre lecteur remettrait en cache l'état d'avant l'écriture.
- `DomainEventCacheTags` fait la correspondance événement → tags, module par module.
- Le collecteur est vidé même quand la commande lève : un worker traite les messages en série, aucun
  événement ne doit fuir vers le suivant.

Rien n'y échappe : `publishAll()` n'est appelé que par des handlers de commande, qui traversent tous
ce middleware. Les faits d'identity aussi, puisque leurs handlers dispatchent une commande.

Corollaire : un module qui met une lecture en cache déclare ses tags dans `DomainEventCacheTags`,
**dans le même commit**. Sans quoi la lecture reste périmée jusqu'à son TTL, sans que rien ne le
signale. Qui purge quoi : [`redis_query_cache.md`](redis_query_cache.md).

## 7. Échecs

### Retries

`domain_events` réessaie 6 fois, après 10 s, 20 s, 40 s, 80 s, 160 s puis 300 s (± 10 %), soit environ
10 minutes. Ensuite, le message part dans `failed_domain_events` (même table) :

```bash
bin/console messenger:failed:show --transport=failed_domain_events
bin/console messenger:failed:show --transport=failed_domain_events <id> -vv
bin/console messenger:failed:retry --transport=failed_domain_events
```

Au rejeu, Messenger saute les handlers qui ont déjà réussi sur ce message (`HandledStamp`) : seul
celui qui a échoué recommence.

**Un rejeu qui échoue encore reste dans la file d'échec**, grâce à
`KeepFailedReplayInFailureTransportListener`. Sans lui, Messenger le supprimait : la file globale est
sa propre file d'échec, et il renonce à y renvoyer un message qui en vient. Mesuré dans
service_identity le 2026-10-24, d'où vient l'écouteur : au quatrième rejeu raté, le message n'existait
plus nulle part.

### Quelle exception lever

| Situation | Que faire |
|---|---|
| Échec quelconque | laisser l'exception remonter : retries, puis file d'échec |
| **État métier attendu** (agrégat disparu, fait déjà dépassé) | retourner normalement, après une ligne de journal : ce n'est pas un échec |
| **Message invalide**, qu'aucun retry ne réparera | `UnrecoverableMessageHandlingException` : file d'échec directement |
| **Dépendance momentanément injoignable**, reconnue par son adaptateur | `RecoverableMessageHandlingException` : rejoué sans limite de nombre, toutes les 5 minutes une fois le plafond atteint |

Aucun handler de Domain Event ne lève les deux dernières aujourd'hui. `Unrecoverable…` sert à
`RejectUndecodableIntegrationEventHandler`, pour un corps reçu du bus qui viole le contrat.
`Recoverable…` n'a pas d'usage ici : le modèle est `PublishUserIntegrationEventHandler` de
service_identity, et ce sera le cas de `ContactFormSubmittedHandler` quand il publiera sur le bus. Ne
jamais l'appliquer à un échec quelconque : rejoué sans fin, personne ne le verrait.

## 8. Sérialisation

Les événements passent par le `PhpSerializer` de Messenger. Il gère les Value Objects qu'ils
transportent (`SignatureId`, `SenderEmail`, `MessageBody`), sans normalizer à écrire.

`sign: true` sur les handlers ajoute au corps une signature HMAC SHA-256 calculée avec `APP_SECRET`,
vérifiée avant le décodage. Elle empêche une altération dans l'outbox, mais **ne chiffre pas** : la
règle « aucun secret dans un événement » reste entière. Garder `APP_SECRET` stable tant que des
messages signés sont en file ; le changer impose de vider d'abord `domain_events` et
`failed_domain_events`.

> **Règle** : vider aussi ces deux files avant de renommer ou de déplacer une classe d'événement, ou
> un Value Object qu'elle transporte. Les messages déjà en file deviendraient illisibles. En
> pratique : arrêter les émissions, laisser le worker finir, puis refactorer.

## 9. Environnement de test

En test, `domain_events` est remplacé par `sync://` : les réactions s'exécutent en ligne, au dispatch,
sans worker à lancer.

L'écart avec la production est connu : les handlers tournent alors **dans** la transaction, donc un
échec de réaction annule l'écriture métier, ce que la production ne fait pas. `DomainEventOutboxTest`
couvre le comportement réel, en reconstruisant un vrai transport Doctrine : l'événement est commité
avec la transaction, il disparaît au rollback, son identité et ses Value Objects survivent au
stockage, et un corps altéré est refusé.

| Suite | Périmètre |
|---|---|
| `infra.symfony.messenger.event` | bus et handlers avec des doubles, et `DomainEventOutboxTest` |
| `infra.adapter.cache` | les tags que chaque fait purge (`DomainEventCacheTagsTest`) |
| `infra.persist` | le ledger contre un vrai PostgreSQL (`DoctrineProcessedEventLedgerTest`) |
| `domain.shared` | l'`eventId`, et les conventions des événements (`DomainConventionTest`) |
| `appli.<module>` | la publication faite **dans** le callback transactionnel |

## 10. Recettes

### Ajouter un événement

1. Créer la classe dans `src/Domain/<Module>/Event/`, `final readonly`, avec
   `DomainEventIdentityTrait` et `$this->eventId = self::generateEventId();` au constructeur.
   Implémenter le **marqueur du module** (`<Module>DomainEventInterface`), pas `DomainEventInterface`
   directement : sinon le cache ne sera pas purgé.
2. L'enregistrer depuis l'agrégat par `recordEvent()`, dans la méthode métier concernée.
3. Vérifier que le cas d'usage appelle `publishAll($aggregate->releaseEvents())` **dans** son callback
   transactionnel.
4. Rien à configurer : le routage et `LogDomainEventHandler` ciblent l'interface.
5. Tester l'enregistrement côté Domain (`domain.<module>`) et la publication côté Application
   (`appli.<module>`).

Pour un **nouveau module** : créer aussi son marqueur, et son bras dans `DomainEventCacheTags`.

### Ajouter une réaction

1. Créer le handler dans `src/Infrastructure/Symfony/Messenger/Event/Domain/Handler/<Module>/`,
   `final readonly`, annoté `#[AsMessageHandler(bus: 'event.bus', sign: true)]`.
2. Choisir le régime d'idempotence (§5). Si ce n'est pas de la journalisation : `once()` avec
   `self::class` comme clé, sauf si le handler détient lui-même la transaction de son effet.
3. Passer par `CommandBusInterface` si la réaction est un cas d'usage.
4. Choisir ce qu'il lève en cas d'échec (§7).
5. Écrire son test dans `tests/Infrastructure/Unit/Symfony/Messenger/Event/Domain/Handler/<Module>/` :
   chemin nominal, événement déjà traité, état métier attendu.

Pour réagir à un fait de **`service_identity`**, ce n'est pas ici :
[`integration_events.md`](integration_events.md).

## 11. Diagnostic

```bash
bin/console debug:messenger event.bus     # handlers enregistrés, par événement
bin/console messenger:stats               # profondeur des files, à lancer depuis `worker` : `app` ne joint pas SQS
bin/console messenger:failed:show --transport=failed_domain_events
```

```sql
-- Outbox en attente
SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'domain_events';

-- Domain Events en échec
SELECT id, created_at FROM messenger_messages WHERE queue_name = 'failed_domain_events' ORDER BY id DESC;

-- Faits d'identity refusés (contrat non respecté, ou relances épuisées)
SELECT id, created_at FROM messenger_messages WHERE queue_name = 'failed_user_events' ORDER BY id DESC;

-- Réactions déjà exécutées pour un fait
SELECT handler, processed_at FROM processed_event WHERE event_id = '…';
```

Un outbox qui grossit sans se vider signifie que le worker est arrêté : c'est la première chose à
vérifier.

## Limites connues

- **L'ordre n'est pas garanti** entre deux messages, même d'une même transaction. Aucune réaction n'en
  dépend aujourd'hui.
- **Un doublon reste possible** en cas de panne entre l'effet et son marquage (§5).
- **Le message d'un visiteur n'est transmis à personne** tant que le service Notification n'existe
  pas ([`contact_form.md`](contact_form.md)).
