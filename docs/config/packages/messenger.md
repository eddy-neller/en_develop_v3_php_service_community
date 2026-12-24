# `config/packages/messenger.yaml` — service_community

> Chaque option du fichier, et **pourquoi** elle a cette valeur ici. Le fichier de config reste la
> source de vérité ; ce document explique ce qu'un `git diff` ne dira jamais.
>
> Configuration reprise de service_identity. Le transport `async` (RabbitMQ) et sa file d'échec
> `failed_async` existent, mais **rien n'y est routé** : chaque service a son `async` sur son propre
> broker, prêt pour un traitement lourd (décision du 2026-12-22, `back_php/ARCHITECTURE.md`). Les
> mesures datées citées ci-dessous ont été faites sur service_identity.
>
> Vue d'ensemble des bus et du découpage CQRS : [`../../CQRS_messenger.md`](../../CQRS_messenger.md).
> Cycle de vie des Domain Events et outbox : [`../../domain_events.md`](../../domain_events.md).

---

## `default_bus: command.bus`

Le bus utilisé quand un service type-hinte `MessageBusInterface` sans préciser lequel. Les trois
autres bus sont visés explicitement (`#[AsMessageHandler(bus: '…')]`, `#[Autowire(service: '…')]`).
Sans ce réglage, Symfony refuse de démarrer dès qu'il y a plus d'un bus.

## `buses`

Quatre bus, parce qu'ils n'ont ni la même responsabilité ni les mêmes middlewares.

### `command.bus` — écritures

| Middleware | Rôle |
|---|---|
| `CommandLoggingMiddleware` | journalise chaque commande (nom, durée, issue) |
| `UnwrapHandlerFailedExceptionMiddleware` | Messenger emballe toute exception du handler dans `HandlerFailedException`. La couche Presentation attend l'exception métier d'origine (pour la mapper en statut HTTP) : ce middleware la déballe |
| `CacheInvalidationMiddleware` | purge les tags de cache après le commit du handler |

**L'ordre est significatif** : un middleware entoure tous ceux qui le suivent. `CacheInvalidation`
est donc en dernier, au plus près du handler, pour ne purger qu'une fois la transaction acquise.

### `query.bus` — lectures

Même schéma, avec `QueryCacheMiddleware` en dernier : il sert une lecture depuis le cache, ou la
calcule puis la stocke.

### `event.bus` — réactions aux Domain Events

```yaml
default_middleware:
  allow_no_handlers: true
middleware:
  - doctrine_ping_connection
  - doctrine_close_connection
```

- **`allow_no_handlers: true`** : par défaut, dispatcher un message sans handler lève une exception.
  Ici, un fait métier sans réaction dédiée est normal — la moitié des événements ne sert qu'aux
  journaux. Sans cette option, publier un événement avant d'écrire ce qui l'exploitera ferait
  échouer le worker.
- **`doctrine_ping_connection`** : un worker vit des heures. Sa connexion PostgreSQL peut être
  fermée entre deux messages (timeout serveur), et le message suivant échouerait sur une connexion
  morte. Ce middleware la teste et la rouvre.
- **`doctrine_close_connection`** : ferme la connexion après le message, pour ne pas garder une
  transaction ou une connexion ouverte pendant l'attente.
- **Pas de `UnwrapHandlerFailedExceptionMiddleware`, contrairement aux deux autres bus** : Messenger
  s'appuie sur `HandlerFailedException` pour arbitrer retry et échec définitif. La déballer
  priverait la stratégie de retry de ce sur quoi elle décide.

### `async.bus` — messages techniques

`~` : aucun middleware ajouté, donc la pile par défaut de Messenger. Il ne porte encore aucun
message. Il n'aura **pas** `UnwrapHandlerFailedException` pour la même raison que `event.bus` : ses
messages sont retentés, pas rendus à un client HTTP.

---

## `failure_transport: failed_domain_events`

Réglage **global** : cible par défaut de `messenger:failed:show` et `messenger:failed:retry` quand on
ne passe pas `--transport`. Chaque transport déclare pourtant la sienne, donc ce réglage ne
rattraperait qu'un transport ajouté sans `failure_transport` explicite.

**Ce réglage est facultatif.** Sans lui *et* sans `failure_transport` par transport, un message qui a
épuisé ses tentatives est simplement supprimé, avec une ligne de log : rien ne le conserve, rien
n'est rejouable.

---

## `transports`

### `domain_events` — outbox transactionnel

```yaml
dsn: "doctrine://default?queue_name=domain_events&auto_setup=false"
```

- **`doctrine://`** et non `amqp://` : l'`INSERT` du message est émis sur la connexion Doctrine
  courante, donc **dans la même transaction** que la persistance de l'agrégat. Publier dans RabbitMQ
  serait une double écriture : l'événement pourrait partir alors que la transaction a échoué,
  ou l'inverse.
- **`queue_name`** : plusieurs transports partagent la table `messenger_messages` et ne se
  distinguent que par cette colonne.
- **`auto_setup=false`** : la table est créée par une migration Doctrine, pas par le transport.
  Laissé à `true`, le transport tenterait un `CREATE TABLE` au premier message — un `DDL` inattendu
  en production, et un besoin de droits que l'utilisateur applicatif ne devrait pas avoir.
- **LISTEN/NOTIFY (défaut, non désactivé ici)** : sur PostgreSQL, le producteur émet de toute façon
  un `SELECT pg_notify(...)` à chaque insert — c'est inconditionnel dans `Connection::executeInsert()`.
  L'option `use_notify` n'agit que sur le **consommateur**. À `false`, on paierait le `notify` sans
  que personne n'écoute, et les workers retomberaient en polling. À `true`, le coût producteur est
  identique et le réveil est immédiat.

### `options.check_delayed_interval: 1000`

Le réveil par `NOTIFY` ne vaut que pour un message **disponible tout de suite**. Un retry réinsère
le message avec un `available_at` futur : le `NOTIFY` part à l'insertion, le consommateur relit, ne
trouve rien d'échu, et se remet à écouter. Plus aucune notification ne viendra pour ce message. Seul
un contrôle périodique le rattrape, toutes les `check_delayed_interval` millisecondes
(`PostgreSqlConnection::get()`), et ce contrôle est réglé à **60 000 ms par défaut**.

Avec le défaut, aucun retry ne partait donc avant une minute, quel que soit son délai : 10 s, 20 s
et 40 s devenaient chacun « environ 60 s ». Mesuré le 2026-10-24, bus éteint : essais n° 1 à 4 relus
à 60 s d'intervalle chacun (délais de 10, 18 et 38 s), et la publication est partie 61 s après le
retour du bus.

À 1 000 ms, le retard ajouté reste sous le jitter du premier délai (10 s ± 1 s). Le prix est un
`SELECT … FOR UPDATE SKIP LOCKED` par seconde et par consommateur quand la file est vide, sur une
table de quelques lignes. Un message neuf, lui, reste réveillé immédiatement par `NOTIFY`.

Elle ne joue qu'avec `use_notify` actif : sans `LISTEN`, le consommateur sonde la table à chaque
tour et voit les messages différés à l'échéance. Elle est rangée sous `options:` plutôt que dans la
DSN, où elle serait pourtant acceptée, pour qu'un entier reste un entier — la DSN la rendrait en
chaîne.

### `options.redeliver_timeout: 300`

Un message réservé depuis plus de cinq minutes est repris par un autre worker : c'est ce qui
rattrape un worker tué en plein traitement (`docker kill`, mémoire épuisée). Le défaut de Doctrine,
3600 s, retardait d'une heure chaque fait laissé en route.

La valeur doit seulement dépasser le plus long traitement. La publication est bornée à 10 s, et une
panne du bus ne garde pas le message réservé : il est remis en file avec un délai. Le doublon
possible est absorbé par l'inbox du consommateur. Un arrêt ordinaire, lui, ne laisse rien en route :
le worker finit son message ([`docs/docker_compose_architecture.md`](../../docker_compose_architecture.md)).

### `retry_strategy`

```yaml
max_retries: 6 · delay: 10000 · multiplier: 2 · max_delay: 300000 · jitter: 0.1
```

Attente doublée à chaque échec, plafonnée : 10 s, 20 s, 40 s, 80 s, 160 s, 300 s — **environ 10
minutes** au total (calibrage hérité de service_identity, à revoir si une réaction de ce service a
une contrainte de délai). `jitter: 0.1` fait varier chaque délai de ±10 %, pour que plusieurs
workers ne réessaient pas à la même seconde après une panne commune.

Au-delà de `max_retries`, le message part dans le `failure_transport` du transport.

**Sauf pour une exception récupérable.** Messenger rejoue `RecoverableMessageHandlingException` sans
limite de nombre, au même rythme (le plafond de 5 min devient la cadence). C'est ce que lève, dans
service_identity, `PublishUserIntegrationEventHandler` quand le bus est injoignable : la publication
attend le retour du bus au lieu de finir dans la file d'échec. `max_retries` ne borne donc que les
vrais échecs, ceux qu'un humain doit voir.

### `async` — messages techniques

```yaml
dsn: "%env(MESSENGER_TRANSPORT_DSN)%"   # amqp://…@rabbitmq:5672/en_develop_v3_community/messages
```

RabbitMQ, **interne à ce service**, sur son propre vhost (`en_develop_v3_community`) : des messages qui
n'ont pas besoin d'être transactionnels, pour lesquels une file de tâches est l'outil adapté.
**Aucun n'y est routé aujourd'hui** ; son consommateur (`messenger-consume-async`) tourne à vide.
En environnement `test`, `.env.test` fixe cette variable à `in-memory://` : ni la suite ni la CI ne
démarrent de broker.

Retry de 30 s à 15 min, **environ 31 minutes**, repris de service_identity : à revoir avec le premier
message qui y sera routé.

#### Un broker injoignable fait attendre le consommateur

Le transport est décoré par `BrokerOutageTolerantTransport`, copié de service_identity (les services
ne partagent aucun code). Quand RabbitMQ ne répond pas, le consommateur journalise `Message broker
unreachable`, attend de 1 à 30 s, rend « aucun message » et réessaie ; il reprend seul au retour du
broker. Seule une `AMQPConnectionException` dans la chaîne des causes compte comme une panne : une
file absente, une erreur de canal ou un corps illisible tuent toujours le processus, et c'est voulu.
Sans lui, Supervisor passait le consommateur `FATAL` après environ quatre minutes de panne (mesuré
dans service_identity le 2026-12-11). Câblage gardé par `BrokerOutageTolerantTransportWiringTest`.

Limite connue : RabbitMQ refuse des identifiants faux par une `AMQPConnectionException`
(`ACCESS_REFUSED`). Une configuration fausse fait donc attendre le consommateur au lieu de le tuer ;
elle reste visible par l'avertissement journalisé à chaque essai.

### `failed_domain_events` et `failed_async`

Deux files d'échec **distinctes**, dans la même table, ce qui permet des alertes, une rétention et
des reprises adaptées à chaque flux.

**`use_notify: false`** ici, et seulement ici : ces files sont consommées **à la main**
(`messenger:failed:show`, `messenger:failed:retry`), jamais par un worker en attente. Le `LISTEN`
n'aurait personne à réveiller.

**Un rejeu raté retourne dans sa file, et c'est `KeepFailedReplayInFailureTransportListener` qui le
garantit.** Laissé à lui-même, Messenger envoie un message rejoué depuis une file d'échec, s'il échoue
sans être réessayé, dans la file d'échec **de cette file** : la globale, `failed_domain_events`, faute
de réglage propre. Pour `failed_async`, le message changeait donc de file. Et pour `failed_domain_events` elle-même, qui est sa propre file d'échec, Messenger renonce, puis le worker
supprime la ligne : le message est **perdu**. Déclarer une file comme sa propre `failure_transport`
ne corrige rien : c'est précisément le cas où Messenger renonce.

### `user_events` — les faits de `service_identity`

```yaml
user_events:
  dsn: "%env(USER_EVENTS_TRANSPORT_DSN)%"
  serializer: App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\UserIntegrationEventSerializer
  failure_transport: failed_user_events
  options: { buffer_size: 1 }
  retry_strategy: { max_retries: 6, delay: 10000, multiplier: 2, max_delay: 300000, jitter: 0.1 }
```

Le seul transport dont le contenu vienne d'un autre service, d'où les quatre réglages qui le
distinguent :

- **`serializer`** : le corps est le contrat JSON d'identity, pas une enveloppe Messenger. Le
  sérialiseur dédié le traduit, et conserve ce qui le viole au lieu de lever
  ([`../../integration_events.md`](../../integration_events.md)).
- **`auto_setup=false`**, dans le DSN : la file et son abonnement appartiennent à la brique
  `aws_local` en développement, à l'IaC en production. Les créer ici demanderait des droits IAM de
  création de file pour une ressource que ce service ne possède pas.
- **`options.buffer_size: 1`** : un message par réception, au lieu du lot de 9 du bridge. Le
  worker réinitialise ses services après chaque message traité (`ResetServicesListener`), transport
  compris, et ce `reset()` rend visibles tous les messages reçus d'avance. Avec un lot, chaque
  message traité faisait recevoir de nouveau les autres ; au-delà du `maxReceiveCount` de la file
  (5), SQS les envoyait en DLQ **sans qu'aucun handler les ait vus**. Invisible en trafic normal,
  où la file ne porte qu'un message à la fois ; relevé le 2026-12-17 par `R4-burst-delivered` du
  check d'autonomie, 12 faits perdus sur 30. Le coût, une requête par message, est négligeable
  devant le long polling. Gardé par `UserEventsTransportBufferTest`, qui lit ce fichier : en
  `test`, le transport est `in-memory://` et ignore l'option.
- **`max_delay: 300000`** : le retry renvoie le message dans SQS avec un `DelaySeconds`, plafonné à
  900 s par SQS — **silencieusement**, une valeur plus grande serait ignorée.

En test, `USER_EVENTS_TRANSPORT_DSN=in-memory://` (`.env.test`) : aucune suite ne dépend de
LocalStack. Le transport est décoré par `BusOutageTolerantTransport`, et sa fabrique remplacée par
`BoundedSqsTransportFactory` (`SqsTransportFactoryWiringTest`).

### `failed_user_events`

Locale, sur Doctrine comme `failed_domain_events` : un message épuisé appartient à ce service, pas à
l'émetteur. Le renvoyer dans SQS le ferait reconsommer en boucle. Séparée de la globale pour qu'un
corps refusé par le contrat se lise et se rejoue à part :
`messenger:failed:show --transport=failed_user_events -vv`.

---

## `routing`

```yaml
App\Domain\SharedKernel\Event\DomainEventInterface: domain_events
```

Le routage cible une **interface** : tout nouveau Domain Event part dans l'outbox sans qu'une ligne
soit à ajouter ici. Rien n'est routé vers `async`. Un message non listé n'est pas routé du tout — il est traité en ligne, dans le
processus qui l'a dispatché.

---

## `when@test`

```yaml
domain_events: "sync://"
```

En test, les réactions s'exécutent **en ligne** : les tests API conservent le comportement
synchrone d'avant l'outbox, sans worker à lancer.

Ce réglage est propre à ce service : **ne pas le recopier dans `service_shop`**, dont les tests
d'intégration exercent le transport d'outbox lui-même (réservation, ack, redélivrance) — un
transport `sync` ne sait pas recevoir, et la suite tombe en erreur.
